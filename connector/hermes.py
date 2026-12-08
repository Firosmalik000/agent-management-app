"""Opt-in Linux text-only Hermes proof of concept. No shell or paid provider fallback."""
import json
import os
import selectors
import time
import subprocess
import tempfile
from pathlib import Path

from connector.client import DeliveryError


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

    def _run_bounded(self, arguments, prompt=b'', timeout=35):
        # Pipes cap capture without inheritable RLIMIT_FSIZE (which broke gateway SQLite).
        # Stopping this CLI is only detachment, never acknowledged gateway cancellation.
        with tempfile.TemporaryFile() as input_file, selectors.DefaultSelector() as selector:
            input_file.write(prompt)
            input_file.seek(0)
            process = subprocess.Popen([str(self.launcher), *arguments], stdin=input_file,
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
                        if total > 131072:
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



def execute_one(client, adapter):
    """One task maximum. Persist admission marker before invoking any model."""
    claim = client.poll()
    if not claim:
        return False
    task, attempt = claim['task_id'], claim['attempt_id']
    import uuid
    client.enqueue(task, 'event', {'attempt_id': attempt, 'event_id': str(uuid.uuid4()), 'kind': 'started'})
    if not client.flush_one():
        raise DeliveryError()  # No model run until started event acknowledged.
    client.begin_execution(task, attempt)
    # Any held claim blocks poll after restart; unknown execution is never resubmitted.
    try:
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
