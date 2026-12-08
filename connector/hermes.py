"""Opt-in Linux text-only Hermes proof of concept. No shell or paid provider fallback."""
import json
import os
import selectors
import time
import subprocess
import tempfile
from pathlib import Path

from connector.client import DeliveryError, RECOVERY_RESPONSE_BYTES


class UnknownExecution(Exception):
    """Client interruption does not prove the gateway stopped; reconcile manually."""


class Hermes:
    def __init__(self, root, workspace, enabled=False):
        if not enabled or os.name != 'posix':
            raise PermissionError('Explicit Linux Hermes opt-in required')
        self.root = Path(root).resolve(strict=True)
        self.workspace = Path(workspace).resolve(strict=True)
        if not self.workspace.is_dir():
            raise ValueError('Existing workspace required')
        self.launcher = self.root / 'source/.hermes/bin/hermes'
        if not self.launcher.is_file():
            raise ValueError('Hermes launcher missing')
        self.env = {'HOME': str(self.root / 'home'), 'PATH': '/usr/local/bin:/usr/bin:/bin',
                    'HERMES_HOME': str(self.root / 'data'), 'HERMES_RUNTIME_DIR': str(self.root / 'tools'),
                    'XDG_CACHE_HOME': str(self.root / 'cache'), 'XDG_DATA_HOME': str(self.root / 'share')}

    def execute(self, objective):
        if not isinstance(objective, str) or not objective.strip() or len(objective.encode()) > 8000:
            raise ValueError('Invalid bounded objective')
        configured = self._run_bounded(['config', 'get', 'platform_toolsets.cli'], timeout=15)
        if configured.strip() != b'[]':
            raise PermissionError('PoC requires explicitly empty Hermes CLI toolsets')
        output = self._run_bounded(['chat', '--provider', 'openai-codex',
            '--model', 'gpt-6-sol', '--ignore-rules', '--oneshot', '--max-turns', '1',
            '--format', 'stream-json', '--query-file', '-'], objective.encode(), timeout=35)
        try:
            rows = [json.loads(line) for line in output.splitlines()]
        except (ValueError, UnicodeError):
            raise UnknownExecution('Invalid Hermes output; inspect original session, do not rerun') from None
        if any(not isinstance(row, dict) for row in rows):
            raise UnknownExecution('Invalid Hermes event; inspect original session')
        terminal = [row for row in rows if row.get('type') == 'result']
        if not terminal or any(not isinstance(row.get('type'), str) or 'tool' in row['type'] for row in rows):
            raise UnknownExecution('Hermes outcome requires review; no automatic rerun')
        result = terminal[-1]
        if result.get('exit_code') != 0 or not isinstance(result.get('text'), str) or len(result['text'].encode()) > 1000:
            raise UnknownExecution('Result outside PoC contract; review local session')
        return result

    def admit(self, client, attempt, objective):
        if not isinstance(objective, str) or not objective.strip() or len(objective.encode()) > 8000:
            raise ValueError('Invalid bounded objective')
        run = client.prepare_hermes(attempt)
        snapshot = self.rpc('create', request_id=run['create_id'])
        client.record_hermes_session(attempt, snapshot['stored_session_id'])
        client.begin_stream(attempt, snapshot)
        task = client.db.execute('SELECT task FROM executions WHERE attempt=?', (attempt,)).fetchone()[0]
        client.enqueue(task, 'session', {'attempt_id': attempt, 'session_id': snapshot['stored_session_id']})
        if not client.flush_one():
            raise UnknownExecution('Session mapping not acknowledged; preserve original identity')
        client.mark_hermes_submission(attempt)  # Commit BEFORE the only prompt.submit call.
        receipt = self.rpc('submit', session_id=snapshot['stored_session_id'],
                           input_id=run['input_id'], text=objective)
        client.record_hermes_admission(attempt, receipt['admission_id'], receipt['execution_generation'])
        return client.hermes_run(attempt)

    def recover(self, client, attempt):
        run = client.hermes_run(attempt)
        if not run['session_id']:
            raise UnknownExecution('No confirmed session identity; manual review, no resubmission')
        cursor = client.stream_cursor(attempt)
        state = self.rpc('inspect', session_id=run['session_id'], admission_id=run['admission_id'], **(cursor if isinstance(cursor, dict) else {}))
        client.sync_stream(attempt, state.get('replay'))
        snapshot = state['snapshot']
        if snapshot.get('stored_session_id') != run['session_id']:
            raise UnknownExecution('Original session identity mismatch')
        if not run['admission_id']:
            matching = [item for item in snapshot.get('pending', []) if item.get('input_id') == run['input_id']]
            if len(matching) != 1:
                raise UnknownExecution('Admission receipt unavailable; manual review, never resubmit')
            item = matching[0]
            client.record_hermes_admission(attempt, item['admission_id'], item.get('execution_generation'))
            return {'status': item['status'], 'outcome': item.get('outcome')}
        receipt = state.get('receipt')
        if not isinstance(receipt, dict) or receipt.get('admission_id') != run['admission_id']:
            raise UnknownExecution('Original admission identity mismatch')
        return receipt

    def cancel(self, client, attempt):
        run = client.hermes_run(attempt)
        if not run['session_id'] or not run['admission_id']:
            raise UnknownExecution('Cancellation requires original session and admission identity')
        acknowledgment = self.rpc('cancel', session_id=run['session_id'], admission_id=run['admission_id'])
        receipt = self.recover(client, attempt)
        return {'requested_acknowledged': acknowledgment.get('acknowledged') is True,
                'cancelled': receipt.get('status') == 'terminal' and receipt.get('outcome') == 'interrupted',
                'receipt': receipt}

    def rpc(self, operation, **payload):
        if operation not in ('create', 'submit', 'inspect', 'cancel'):
            raise ValueError('Unsupported Hermes operation')
        runtime = json.loads(self._run_bounded(['--print-runtime-command']))
        if not isinstance(runtime, list) or not runtime or not Path(runtime[0]).resolve().is_relative_to(self.root):
            raise PermissionError('Hermes runtime must belong to the trusted installation')
        helper = str(Path(__file__).with_name('hermes_rpc.py').resolve())
        output = self._run_bounded([str(self.root / 'source'), str(self.workspace)],
            json.dumps({'operation': operation, **payload}, ensure_ascii=False).encode(), timeout=20,
            command=[runtime[0], '-I', helper], output_limit=RECOVERY_RESPONSE_BYTES)
        value = json.loads(output)
        if not isinstance(value, dict) or 'error' in value:
            raise UnknownExecution('Hermes RPC unknown; no resubmission')
        return value

    def _run_bounded(self, arguments, prompt=b'', timeout=35, command=None, output_limit=131072):
        # Pipes cap capture without inheritable RLIMIT_FSIZE (which broke gateway SQLite).
        # Stopping this CLI is only detachment, never acknowledged gateway cancellation.
        with tempfile.TemporaryFile() as input_file, selectors.DefaultSelector() as selector:
            input_file.write(prompt)
            input_file.seek(0)
            process = subprocess.Popen([*(command or [str(self.launcher)]), *arguments], stdin=input_file,
                stdout=subprocess.PIPE, stderr=subprocess.PIPE, env=self.env,
                cwd=self.workspace, start_new_session=True)
            output = bytearray()
            total = 0
            deadline = time.monotonic() + timeout
            selector.register(process.stdout, selectors.EVENT_READ)
            selector.register(process.stderr, selectors.EVENT_READ)
            try:
                while selector.get_map():
                    remaining = deadline - time.monotonic()
                    if remaining <= 0:
                        raise UnknownExecution('CLI timeout; gateway outcome unknown, do not rerun')
                    for key, _ in selector.select(min(remaining, 0.2)):
                        chunk = os.read(key.fileobj.fileno(), 8192)
                        if not chunk:
                            selector.unregister(key.fileobj)
                            continue
                        total += len(chunk)
                        if total > output_limit:
                            raise UnknownExecution('CLI output limit; inspect original session, do not rerun')
                        if key.fileobj is process.stdout:
                            output.extend(chunk)
                remaining = deadline - time.monotonic()
                if remaining <= 0:
                    raise UnknownExecution('CLI timeout; gateway outcome unknown, do not rerun')
                process.wait(timeout=remaining)
                if process.returncode != 0:
                    raise UnknownExecution('CLI failed; inspect original session, do not rerun')
                return bytes(output)
            except (subprocess.TimeoutExpired, KeyboardInterrupt):
                raise UnknownExecution('Client interrupted; gateway outcome unknown, do not rerun') from None
            finally:
                if process.poll() is None:
                    process.terminate()
                    try:
                        process.wait(timeout=1)
                    except subprocess.TimeoutExpired:
                        process.kill()
                        process.wait()
                process.stdout.close()
                process.stderr.close()



def execute_one(client, adapter, gateway=False, target=None, stopped=lambda: False):
    """One task maximum. Persist admission marker before invoking any model."""
    claim = client.poll(target) if target else client.poll()
    if not claim:
        return False
    task, attempt = claim['task_id'], claim['attempt_id']
    if stopped():
        raise UnknownExecution('Emergency stop before admission; claim remains fenced')
    import uuid
    client.enqueue(task, 'event', {'attempt_id': attempt, 'event_id': str(uuid.uuid4()), 'kind': 'started'})
    if not client.flush_one():
        raise DeliveryError()  # No model run until started event acknowledged.
    client.begin_execution(task, attempt)
    # Any held claim blocks poll after restart; unknown execution is never resubmitted.
    try:
        if stopped():
            raise UnknownExecution('Emergency stop before prompt admission; no inference started')
        if gateway:
            adapter.admit(client, attempt, claim['objective'])
            deadline, heartbeat = time.monotonic() + 120, time.monotonic()
            while time.monotonic() < deadline:
                if stopped():
                    cancelled = adapter.cancel(client, attempt)
                    if cancelled['receipt'].get('status') == 'terminal':
                        client.settle_hermes(attempt, cancelled['receipt'])
                        return True
                    raise UnknownExecution('Emergency stop requested; cancellation not yet settled')
                if time.monotonic() - heartbeat >= 10:
                    claim_key = client.db.execute("SELECT key FROM claims WHERE state='held' LIMIT 1").fetchone()[0]
                    snapshot = client.reconcile(claim_key)
                    if snapshot and snapshot.get('task_id') == task and snapshot.get('attempt_id') == attempt and snapshot.get('cancel_requested'):
                        cancelled = adapter.cancel(client, attempt)
                        if cancelled['requested_acknowledged']:
                            client.enqueue(task, 'event', {'attempt_id': attempt, 'event_id': str(uuid.uuid5(uuid.UUID(attempt), 'cancel_ack')), 'kind': 'cancel_acknowledged'})
                        if cancelled['receipt'].get('status') == 'terminal':
                            client.settle_hermes(attempt, cancelled['receipt'])
                            return True
                    run = client.hermes_run(attempt)
                    client.transport.request('POST', '/api/v1/device/tasks/' + task + '/lease',
                        {'attempt_id': attempt, 'session_id': run['session_id']})
                    heartbeat = time.monotonic()
                receipt = adapter.recover(client, attempt)
                if receipt.get('status') == 'terminal':
                    client.settle_hermes(attempt, receipt)
                    return True
                client.recover_stream(attempt)
                client.flush_one()
                time.sleep(3)
            raise UnknownExecution('Original gateway admission still unresolved; no resubmission')
        result = adapter.execute(claim['objective'])
    except UnknownExecution:
        client.enqueue(task, 'checkpoint', {'attempt_id': attempt, 'revision': 1,
            'text': 'Execution outcome unknown after client interruption. Do not rerun; inspect Hermes session.'})
        client.flush_one()
        raise
    client.save_execution_result(attempt, result['text'])
    client.recover_execution_result(attempt)
    client.flush_one()
    return True
