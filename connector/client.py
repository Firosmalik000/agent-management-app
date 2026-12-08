"""Outbound-only Phase 2 connector. Deliberately contains no task execution engine."""
import json
import os
import sqlite3
import time
import uuid
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener


class DeliveryError(Exception):
    def __init__(self, status=None):
        self.status = status
        super().__init__('Hub request failed')  # Never expose response bodies or credentials.


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Transport:
    def __init__(self, base_url, token):
        url = urlsplit(base_url)
        if url.scheme != 'https' or not url.hostname or url.username or url.password or url.query or url.fragment:
            raise ValueError('A credential-free HTTPS hub URL is required')
        if token != '' and (len(token) != 64 or any(c not in '0123456789abcdef' for c in token)):
            raise ValueError('Invalid device token')
        self.base = base_url.rstrip('/')
        self.token = token
        self.opener = build_opener(NoRedirect())

    def request(self, method, path, payload=None):
        if not path.startswith('/api/v1/device/') or '..' in path or '?' in path or '#' in path:
            raise ValueError('Invalid device API path')
        data = None if payload is None else json.dumps(payload).encode()
        if data is not None and len(data) > 2048:
            raise ValueError('Payload exceeds hub limit')
        if not self.token and path != '/api/v1/device/exchange':
            raise ValueError('Enrollment transport cannot access authenticated endpoints')
        req = Request(self.base + path, data=data, method=method, headers={
            **({'Authorization': 'Bearer ' + self.token} if self.token else {}), 'Accept': 'application/json',
            'Content-Type': 'application/json',
        })
        try:
            with self.opener.open(req, timeout=15) as response:
                raw = response.read(65537)
                if len(raw) > 65536:
                    raise DeliveryError()
                return json.loads(raw) if raw else None
        except HTTPError as error:
            raise DeliveryError(error.code) from None
        except (URLError, TimeoutError, OSError, ValueError):
            raise DeliveryError() from None


class Connector:
    def __init__(self, state_path, transport, clock=time.time):
        path = Path(state_path)
        if path.is_symlink():
            raise ValueError('State path must not be a symlink')
        path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        fd = os.open(path, os.O_CREAT | os.O_RDWR, 0o600)
        os.close(fd)
        os.chmod(path, 0o600)
        self.db = sqlite3.connect(path)
        self.transport = transport
        self.clock = clock
        self.db.executescript('''
            CREATE TABLE IF NOT EXISTS claims (key TEXT PRIMARY KEY, snapshot TEXT, state TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS executions (
                attempt TEXT PRIMARY KEY, task TEXT NOT NULL, completion_key TEXT NOT NULL, result TEXT);
            CREATE TABLE IF NOT EXISTS outbox (
                id INTEGER PRIMARY KEY, path TEXT NOT NULL, payload TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0, next_at REAL NOT NULL DEFAULT 0,
                blocked INTEGER NOT NULL DEFAULT 0);
        ''')

    def close(self):
        self.db.close()

    def heartbeat(self):
        return self.transport.request('POST', '/api/v1/device/heartbeat', {})

    def poll(self):
        # Never admit a second claim while any earlier claim has an unresolved outcome.
        if self.db.execute("SELECT 1 FROM claims WHERE state != 'empty' LIMIT 1").fetchone():
            return None
        key = str(uuid.uuid4())
        with self.db:
            self.db.execute("DELETE FROM claims WHERE state = 'empty'")
            self.db.execute('INSERT INTO claims VALUES (?,NULL,?)', (key, 'unknown'))
        result = self.transport.request('POST', '/api/v1/device/tasks/claim', {'key': key})
        snapshot = result['claim']
        with self.db:
            self.db.execute('UPDATE claims SET snapshot=?,state=? WHERE key=?',
                            (json.dumps(snapshot), 'held' if snapshot else 'empty', key))
        return snapshot

    def reconcile(self, key):
        uuid.UUID(key)
        if not self.db.execute('SELECT 1 FROM claims WHERE key=?', (key,)).fetchone():
            raise ValueError('Unknown local claim')
        result = self.transport.request('GET', '/api/v1/device/tasks/claims/' + key)
        snapshot = result['claim']
        # A null recovery response is not proof that a previous request never executed.
        with self.db:
            self.db.execute('UPDATE claims SET snapshot=?,state=? WHERE key=?',
                            (json.dumps(snapshot), 'held' if snapshot else 'unknown', key))
        return snapshot

    def release_terminal(self, key):
        """Release only a server-acknowledged terminal claim with no queued delivery."""
        snapshot = self.reconcile(key)
        if not snapshot or snapshot.get('status') not in ('succeeded', 'failed', 'interrupted'):
            raise ValueError('Claim outcome requires reconciliation; no automatic release')
        if self.db.execute('SELECT 1 FROM outbox LIMIT 1').fetchone():
            raise ValueError('Pending delivery prevents claim release')
        with self.db:
            self.db.execute('DELETE FROM claims WHERE key=?', (key,))

    def begin_execution(self, task, attempt):
        """Persist a local invocation fence before model admission; never overwrite it."""
        uuid.UUID(task)
        uuid.UUID(attempt)
        if self.db.execute('SELECT 1 FROM outbox LIMIT 1').fetchone():
            raise ValueError('Started event must be acknowledged before model admission')
        if self.db.execute('SELECT COUNT(*) FROM executions').fetchone()[0] >= 1000:
            raise ValueError('Execution journal full; operator review required')
        claims = self.db.execute("SELECT snapshot FROM claims WHERE state='held'").fetchall()
        if not any(json.loads(row[0]).get('task_id') == task and
                   json.loads(row[0]).get('attempt_id') == attempt for row in claims):
            raise ValueError('Execution requires a matching held claim')
        with self.db:
            self.db.execute('INSERT INTO executions VALUES (?,?,?,NULL)',
                            (attempt, task, str(uuid.uuid4())))

    def save_execution_result(self, attempt, text):
        """A crash before this commit remains unknown, never safe to rerun."""
        if not isinstance(text, str) or len(text.encode()) > 1000:
            raise ValueError('Invalid bounded execution result')
        row = self.db.execute('SELECT result FROM executions WHERE attempt=?', (attempt,)).fetchone()
        if not row or (row[0] is not None and row[0] != text):
            raise ValueError('Missing invocation or conflicting result')
        with self.db:
            self.db.execute('UPDATE executions SET result=? WHERE attempt=?', (text, attempt))

    def recover_execution_result(self, attempt):
        """Requeue only a locally confirmed result, with its original completion UUID."""
        uuid.UUID(attempt)
        row = self.db.execute('SELECT task,completion_key,result FROM executions WHERE attempt=?', (attempt,)).fetchone()
        if not row or row[2] is None:
            raise ValueError('Execution outcome unknown; inspect original Hermes session, do not rerun')
        self.enqueue(row[0], 'completion', {'attempt_id': attempt, 'key': row[1],
                                         'status': 'succeeded', 'text': row[2]})

    def enqueue(self, task, operation, payload):
        uuid.UUID(task)
        if operation not in ('event', 'checkpoint', 'completion'):
            raise ValueError('Unsupported delivery')
        fields = {
            'event': {'attempt_id', 'event_id', 'kind'},
            'checkpoint': {'attempt_id', 'revision', 'text'},
            'completion': {'attempt_id', 'key', 'status', 'text'},
        }[operation]
        if set(payload) != fields:
            raise ValueError('Invalid payload fields')
        raw = json.dumps(payload)
        if len(raw.encode()) > 2048:
            raise ValueError('Payload exceeds hub limit')
        path = '/api/v1/device/tasks/' + task + '/' + operation
        with self.db:
            if self.db.execute('SELECT 1 FROM outbox WHERE path=? AND payload=?', (path, raw)).fetchone():
                return
            if self.db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0] >= 1000:
                raise ValueError('Outbox full')
            self.db.execute('INSERT INTO outbox(path,payload) VALUES (?,?)',
                            (path, raw))

    def flush_one(self):
        # FIFO ordering prevents completion overtaking checkpoint/event delivery.
        row = self.db.execute('SELECT id,path,payload,attempts,next_at,blocked FROM outbox ORDER BY id LIMIT 1').fetchone()
        if not row or row[5] or row[4] > self.clock():
            return False
        identity, path, raw, attempts, _, _ = row
        try:
            self.transport.request('POST', path, json.loads(raw))
        except DeliveryError as error:
            attempts += 1
            blocked = error.status in (400, 401, 403, 404, 409, 413, 422) or attempts >= 5
            with self.db:
                self.db.execute('UPDATE outbox SET attempts=?,next_at=?,blocked=? WHERE id=?',
                                (attempts, self.clock() + min(60 * 2 ** attempts, 900), blocked, identity))
            return False
        with self.db:
            self.db.execute('DELETE FROM outbox WHERE id=?', (identity,))
        return True
