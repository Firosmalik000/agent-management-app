"""Outbound-only Phase 2 connector. Deliberately contains no task execution engine."""
import json
import re
import os
import sqlite3
import time
import uuid
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener


RESULT_BYTES = 262144
RESULT_ENVELOPE_BYTES = 1574912
RECOVERY_RESPONSE_BYTES = 2097152


def payload_limit(path):
    if re.fullmatch(r"/api/v1/device/tasks/[0-9a-f-]{36}/progress", path):
        return 32768
    return RESULT_ENVELOPE_BYTES if re.fullmatch(r"/api/v1/device/tasks/[0-9a-f-]{36}/result", path) else 2048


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
        data = None if payload is None else json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode('utf-8')
        if data is not None and len(data) > payload_limit(path):
            raise ValueError('Payload exceeds hub limit')
        if not self.token and path != '/api/v1/device/exchange':
            raise ValueError('Enrollment transport cannot access authenticated endpoints')
        req = Request(self.base + path, data=data, method=method, headers={
            **({'Authorization': 'Bearer ' + self.token} if self.token else {}), 'Accept': 'application/json',
            'Content-Type': 'application/json',
        })
        try:
            with self.opener.open(req, timeout=15) as response:
                raw = response.read(RECOVERY_RESPONSE_BYTES + 1)
                if len(raw) > RECOVERY_RESPONSE_BYTES:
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
            CREATE TABLE IF NOT EXISTS execution_diagnostics (attempt TEXT PRIMARY KEY, details TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS hermes_outcomes (attempt TEXT PRIMARY KEY, outcome TEXT NOT NULL, usage TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS hermes_runs (
                attempt TEXT PRIMARY KEY, create_id TEXT NOT NULL, input_id TEXT NOT NULL,
                session_id TEXT, admission_id TEXT, generation INTEGER, submitted INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE IF NOT EXISTS stream_cursors (attempt TEXT PRIMARY KEY, epoch TEXT, cursor INTEGER NOT NULL, gap INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE IF NOT EXISTS stream_updates (attempt TEXT NOT NULL, sequence INTEGER NOT NULL, task TEXT NOT NULL, kind TEXT NOT NULL, text TEXT NOT NULL, sent INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(attempt,sequence));
            CREATE TABLE IF NOT EXISTS outbox (
                id INTEGER PRIMARY KEY, path TEXT NOT NULL, payload TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0, next_at REAL NOT NULL DEFAULT 0,
                blocked INTEGER NOT NULL DEFAULT 0);
        ''')

    def close(self):
        self.db.close()

    def provider_observation(self):
        row = self.db.execute('SELECT details FROM execution_diagnostics ORDER BY rowid DESC LIMIT 1').fetchone()
        return json.loads(row[0])['classification'] if row else 'unknown'

    def heartbeat(self):
        return self.transport.request('POST', '/api/v1/device/heartbeat', {})

    def poll(self, target=None):
        # Never admit a second claim while any earlier claim has an unresolved outcome.
        if self.db.execute("SELECT 1 FROM claims WHERE state != 'empty' LIMIT 1").fetchone():
            return None
        if target is not None:
            uuid.UUID(target)
        key = str(uuid.uuid4())
        with self.db:
            self.db.execute("DELETE FROM claims WHERE state = 'empty'")
            self.db.execute('INSERT INTO claims VALUES (?,NULL,?)', (key, 'unknown'))
        result = self.transport.request('POST', '/api/v1/device/tasks/claim', {'key': key, **({'task_id': target} if target else {})})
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

    def prepare_hermes(self, attempt):
        with self.db:
            if not self.db.execute('SELECT 1 FROM executions WHERE attempt=?', (attempt,)).fetchone():
                raise ValueError('Missing local execution fence')
            self.db.execute('INSERT INTO hermes_runs(attempt,create_id,input_id) VALUES (?,?,?)',
                            (attempt, uuid.uuid4().hex, uuid.uuid4().hex))
        return self.hermes_run(attempt)

    def hermes_run(self, attempt):
        row = self.db.execute('SELECT create_id,input_id,session_id,admission_id,generation,submitted FROM hermes_runs WHERE attempt=?',
                              (attempt,)).fetchone()
        if not row:
            raise ValueError('Unknown Hermes run')
        return dict(zip(('create_id', 'input_id', 'session_id', 'admission_id', 'generation', 'submitted'), row))

    def record_hermes_session(self, attempt, session):
        if not isinstance(session, str) or not session.startswith('local-') or len(session) > 128:
            raise ValueError('Invalid Hermes session identity')
        with self.db:
            changed = self.db.execute('UPDATE hermes_runs SET session_id=? WHERE attempt=? AND (session_id IS NULL OR session_id=?)',
                                     (session, attempt, session))
            if changed.rowcount != 1:
                raise ValueError('Session identity conflict')

    def mark_hermes_submission(self, attempt):
        with self.db:
            changed = self.db.execute('UPDATE hermes_runs SET submitted=1 WHERE attempt=? AND session_id IS NOT NULL AND submitted=0', (attempt,))
            if changed.rowcount != 1:
                raise ValueError('Prompt already attempted; read-only recovery required')

    def record_hermes_admission(self, attempt, admission, generation):
        if not isinstance(admission, str) or not admission or len(admission) > 128 or (generation is not None and (type(generation) is not int or generation < 0)):
            raise ValueError('Invalid admission identity')
        with self.db:
            changed = self.db.execute('UPDATE hermes_runs SET admission_id=?,generation=? WHERE attempt=? AND submitted=1 AND (admission_id IS NULL OR admission_id=?)',
                                     (admission, generation, attempt, admission))
            if changed.rowcount != 1:
                raise ValueError('Admission identity conflict')

    def save_hermes_outcome(self, attempt, receipt):
        if receipt.get('status') != 'terminal' or receipt.get('outcome') not in ('completed', 'failed', 'interrupted'):
            raise ValueError('Only confirmed terminal outcomes may be persisted')
        result = receipt.get('result') or {}
        available = receipt.get('usage') or {}
        usage = {key: available.get(key, result.get(key)) for key in (
            'input_tokens', 'output_tokens', 'total_tokens', 'cache_read_tokens', 'cache_write_tokens')}
        usage = {key: value if type(value) is int and value >= 0 else None for key, value in usage.items()}
        usage.update({'source': 'hermes_runtime', 'subscription_quota': None, 'charged_cost': None})
        raw = json.dumps(usage, separators=(',', ':'))
        with self.db:
            self.db.execute('INSERT OR IGNORE INTO hermes_outcomes VALUES (?,?,?)', (attempt, receipt['outcome'], raw))
            existing = self.db.execute('SELECT outcome,usage FROM hermes_outcomes WHERE attempt=?', (attempt,)).fetchone()
            if existing != (receipt['outcome'], raw):
                raise ValueError('Terminal Hermes outcome conflict')
        from connector.diagnostics import failure_details
        details = json.dumps(failure_details(receipt), separators=(',', ':'))
        with self.db:
            self.db.execute('INSERT OR IGNORE INTO execution_diagnostics VALUES (?,?)', (attempt, details))
        return usage

    def sync_hermes_usage(self, attempt):
        row = self.db.execute('SELECT task,usage FROM executions JOIN hermes_outcomes USING(attempt) WHERE attempt=?', (attempt,)).fetchone()
        if not row:
            raise ValueError('No confirmed runtime usage record')
        claim = self.db.execute("SELECT key FROM claims WHERE state='held'").fetchone()
        if not claim:
            raise ValueError('No held claim')
        snapshot = self.reconcile(claim[0])
        if not snapshot or snapshot['task_id'] != row[0] or snapshot['attempt_id'] != attempt:
            raise ValueError('Usage claim mismatch')
        text = 'Hermes runtime usage: ' + row[1] + ' (null means unavailable; tokens are not subscription quota)'
        diagnostic = self.db.execute('SELECT details FROM execution_diagnostics WHERE attempt=?', (attempt,)).fetchone()
        if diagnostic:
            text += '\nExecution diagnostics: ' + diagnostic[0]
        checkpoint = snapshot.get('checkpoint')
        if checkpoint and checkpoint['text'] == text:
            return
        revision = 1 if not checkpoint else checkpoint['revision'] + 1
        self.enqueue(row[0], 'checkpoint', {'attempt_id': attempt, 'revision': revision, 'text': text})

    def settle_hermes(self, attempt, receipt):
        self.save_hermes_outcome(attempt, receipt)
        row = self.db.execute('SELECT task FROM executions WHERE attempt=?', (attempt,)).fetchone()
        if not row:
            raise ValueError('No original execution')
        result = receipt.get('result') or {}
        if receipt['outcome'] != 'interrupted':
            text = result.get('final_response') if receipt['outcome'] == 'completed' else 'Hermes confirmed execution failure; inspect original local session.'
            if receipt['outcome'] == 'failed':
                from connector.diagnostics import failure_details
                failure = failure_details(receipt)
                if failure['classification'] == 'rate_limited':
                    text = 'Provider temporarily rate-limited (HTTP 429/quota). No automatic retry or paid fallback. This does not establish invalid authentication.'
                elif failure['classification'] == 'auth_error':
                    text = 'Provider authentication/resolution failed. Credential validity is unconfirmed; inspect original local evidence before changing authentication.'
                # Preserve any previously committed original result and completion identity.
                original = self.db.execute('SELECT result FROM executions WHERE attempt=?', (attempt,)).fetchone()[0]
                if original is not None:
                    text = original
            self.save_execution_result(attempt, text)
        self.recover_stream(attempt)
        for _ in range(512):
            if not self.flush_one():
                break
        if self.db.execute('SELECT 1 FROM outbox LIMIT 1').fetchone():
            raise DeliveryError()
        self.sync_hermes_usage(attempt)
        if receipt['outcome'] == 'interrupted':
            self.enqueue(row[0], 'event', {'attempt_id': attempt, 'event_id': str(uuid.uuid5(uuid.UUID(attempt), 'interrupted')), 'kind': 'interrupted'})
        else:
            self.recover_execution_result(attempt)
        # Bounded immediate FIFO drain. Backoff/blocked deliveries stay durable for monitor.
        for _ in range(3):
            if not self.flush_one():
                break

    def begin_stream(self, attempt, snapshot):
        epoch, cursor = snapshot.get('replay_epoch'), snapshot.get('last_sequence')
        if not isinstance(epoch, str) or type(cursor) is not int or cursor < 0:
            return  # Older adapters provide terminal/status fallback only.
        with self.db:
            self.db.execute('INSERT OR IGNORE INTO stream_cursors(attempt,epoch,cursor) VALUES (?,?,?)', (attempt, epoch, cursor))

    def stream_cursor(self, attempt):
        row = self.db.execute('SELECT epoch,cursor,gap FROM stream_cursors WHERE attempt=?', (attempt,)).fetchone()
        return None if not row or row[2] else {'replay_epoch': row[0], 'last_sequence': row[1]}

    def sync_stream(self, attempt, replay):
        cursor = self.stream_cursor(attempt)
        if not cursor or not isinstance(replay, dict):
            return
        run = self.hermes_run(attempt)
        task = self.db.execute('SELECT task FROM executions WHERE attempt=?', (attempt,)).fetchone()[0]
        if replay.get('snapshot_required') or replay.get('replay_epoch') != cursor['replay_epoch']:
            with self.db:
                self.db.execute('UPDATE stream_cursors SET gap=1 WHERE attempt=?', (attempt,))
            return  # Never reconstruct missing deltas; terminal receipt remains authoritative.
        text, latest = '', cursor['last_sequence']
        for event in replay.get('events', []):
            sequence = event.get('seq')
            if type(sequence) is not int or sequence != latest + 1 or event.get('session_id') != run['session_id']:
                raise ValueError('Original stream sequence/session mismatch')
            latest = sequence
            if event.get('admission_id') != run['admission_id'] or event.get('type') != 'message.delta':
                continue
            payload = event.get('payload') or {}
            delta = payload.get('text') or payload.get('delta') or payload.get('content') or ''
            if not isinstance(delta, str):
                raise ValueError('Invalid Hermes delta')
            text += delta
            if len(text.encode()) > RESULT_BYTES:
                raise ValueError('Stream budget exceeded')
        chunks, part = [], ''
        for char in text:
            if len((part + char).encode()) > 4096:
                chunks.append(part)
                part = ''
            part += char
        if part:
            chunks.append(part)
        with self.db:
            count, size = self.db.execute('SELECT COUNT(*),COALESCE(SUM(length(CAST(text AS BLOB))),0) FROM stream_updates WHERE attempt=?', (attempt,)).fetchone()
            if count + len(chunks) > 512 or size + len(text.encode()) > RESULT_BYTES:
                self.db.execute('UPDATE stream_cursors SET gap=1 WHERE attempt=?', (attempt,))
                return
            for chunk in chunks:
                count += 1
                self.db.execute('INSERT INTO stream_updates(attempt,sequence,task,kind,text) VALUES (?,?,?,?,?)',
                                (attempt, count, task, 'response_delta', chunk))
            self.db.execute('UPDATE stream_cursors SET cursor=? WHERE attempt=?', (latest, attempt))
        self.recover_stream(attempt)

    def recover_stream(self, attempt):
        for sequence, task, kind, text in self.db.execute('SELECT sequence,task,kind,text FROM stream_updates WHERE attempt=? AND sent=0 ORDER BY sequence', (attempt,)).fetchall():
            self.enqueue(task, 'progress', {'attempt_id': attempt, 'sequence': sequence, 'kind': kind, 'text': text})

    def save_execution_result(self, attempt, text):
        """A crash before this commit remains unknown, never safe to rerun."""
        if not isinstance(text, str) or len(text.encode()) > RESULT_BYTES:
            raise ValueError('Invalid bounded execution result')
        with self.db:
            updated = self.db.execute(
                'UPDATE executions SET result=? WHERE attempt=? AND (result IS NULL OR result=?)',
                (text, attempt, text))
            if updated.rowcount != 1:
                raise ValueError('Missing invocation or conflicting result')

    def recover_execution_result(self, attempt):
        """Requeue only a locally confirmed result, with its original completion UUID."""
        uuid.UUID(attempt)
        row = self.db.execute('SELECT task,completion_key,result FROM executions WHERE attempt=?', (attempt,)).fetchone()
        if not row or row[2] is None:
            raise ValueError('Execution outcome unknown; inspect original Hermes session, do not rerun')
        outcome = self.db.execute('SELECT outcome FROM hermes_outcomes WHERE attempt=?', (attempt,)).fetchone()
        if outcome and outcome[0] == 'interrupted':
            raise ValueError('Interrupted execution cannot become a successful completion')
        payload = {'attempt_id': attempt, 'key': row[1],
                   'status': 'failed' if outcome and outcome[0] == 'failed' else 'succeeded', 'text': row[2]}
        raw = json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode()
        operation = 'completion' if len(row[2].encode()) <= 1000 and len(raw) <= 2048 else 'result'
        self.enqueue(row[0], operation, payload)

    def enqueue(self, task, operation, payload):
        uuid.UUID(task)
        if operation not in ('event', 'checkpoint', 'completion', 'result', 'session', 'progress'):
            raise ValueError('Unsupported delivery')
        fields = {
            'event': {'attempt_id', 'event_id', 'kind'},
            'checkpoint': {'attempt_id', 'revision', 'text'},
            'completion': {'attempt_id', 'key', 'status', 'text'},
            'result': {'attempt_id', 'key', 'status', 'text'},
            'session': {'attempt_id', 'session_id'},
            'progress': {'attempt_id', 'sequence', 'kind', 'text'},
        }[operation]
        if set(payload) != fields:
            raise ValueError('Invalid payload fields')
        raw = json.dumps(payload, ensure_ascii=False, separators=(',', ':'))
        path = '/api/v1/device/tasks/' + task + '/' + operation
        if len(raw.encode()) > payload_limit(path):
            raise ValueError('Payload exceeds hub limit')
        if operation == 'result' and (not isinstance(payload['text'], str) or len(payload['text'].encode()) > RESULT_BYTES):
            raise ValueError('Result exceeds byte budget')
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
            if path.endswith('/progress'):
                payload = json.loads(raw)
                self.db.execute('UPDATE stream_updates SET sent=1 WHERE attempt=? AND sequence=?', (payload['attempt_id'], payload['sequence']))
            self.db.execute('DELETE FROM outbox WHERE id=?', (identity,))
        return True
