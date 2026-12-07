"""Opt-in Linux text-only Hermes proof of concept. No shell or paid provider fallback."""
import json
import os
import signal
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
        configured = subprocess.run([str(self.launcher), 'config', 'get', 'platform_toolsets.cli'],
            env=self.env, cwd=self.workspace, capture_output=True, timeout=15, check=True)
        if configured.stdout.strip() != b'[]':
            raise PermissionError('PoC requires explicitly empty Hermes CLI toolsets')
        with tempfile.TemporaryFile() as output, tempfile.TemporaryFile() as errors:
            process = subprocess.Popen([str(self.launcher), 'chat', '--provider', 'openai-codex',
                '--model', 'gpt-6-sol', '--ignore-rules', '--oneshot', '--max-turns', '1',
                '--format', 'stream-json', '--query-file', '-'], stdin=subprocess.PIPE,
                stdout=output, stderr=errors, env=self.env, cwd=self.workspace,
                start_new_session=True)
            try:
                process.communicate(objective.encode(), timeout=35)
            except (subprocess.TimeoutExpired, KeyboardInterrupt):
                os.killpg(process.pid, signal.SIGTERM)
                process.wait(timeout=5)
                raise UnknownExecution('Gateway outcome unknown; do not rerun') from None
            output.seek(0)
            rows = [json.loads(line) for line in output.read(131072).splitlines()]
            terminal = [row for row in rows if row.get('type') == 'result']
            if process.returncode != 0 or not terminal or any('tool' in row.get('type', '') for row in rows):
                raise UnknownExecution('Hermes outcome requires review; no automatic rerun')
            result = terminal[-1]
            if result.get('exit_code') != 0 or not isinstance(result.get('text'), str) or len(result['text'].encode()) > 1000:
                raise UnknownExecution('Result outside PoC contract; review local session')
            return result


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
    # Any held claim blocks poll after restart; unknown execution is never resubmitted.
    try:
        result = adapter.execute(claim['objective'])
    except UnknownExecution:
        client.enqueue(task, 'checkpoint', {'attempt_id': attempt, 'revision': 1,
            'text': 'Execution outcome unknown after client interruption. Do not rerun; inspect Hermes session.'})
        client.flush_one()
        raise
    client.enqueue(task, 'completion', {'attempt_id': attempt, 'key': str(uuid.uuid4()),
                                      'status': 'succeeded', 'text': result['text']})
    client.flush_one()
    return True
