"""Controlled native Codex coding-agent adapter distinct from Hermes text inference."""
import json
import os
import shutil
import subprocess
from pathlib import Path

from connector.diagnostics import failure_details
from connector.workspace import validate_workspace_root

ALLOWED_SANDBOX_MODES = frozenset({'read-only', 'workspace-write'})
MAX_OUTPUT_BYTES = 262144


class CodexAgentError(RuntimeError):
    """Raised when Codex coding-agent execution cannot proceed safely."""


class CodexAgentAdapter:
    """Runs official `codex exec` inside a locally authorized workspace with sandbox isolation."""

    def __init__(self, workspace, enabled=False, sandbox_mode='read-only', codex_bin=None, runner=subprocess.run):
        if sandbox_mode not in ALLOWED_SANDBOX_MODES:
            raise ValueError(f'Unsupported sandbox mode: {sandbox_mode}')
        self.workspace = validate_workspace_root(str(workspace))
        self.enabled = bool(enabled)
        self.sandbox_mode = sandbox_mode
        self.codex_bin = codex_bin or shutil.which('codex')
        self.runner = runner

    @staticmethod
    def surface_info():
        binary = shutil.which('codex')
        codex_home = Path(os.environ.get('CODEX_HOME') or Path.home() / '.codex')
        return {
            'surface': 'codex_exec_cli',
            'installed': bool(binary),
            'preserves_user_home': True,
            'config_present': (codex_home / 'config.toml').is_file(),
            'auth_present': (codex_home / 'auth.json').is_file(),
            'supported_sandboxes': sorted(ALLOWED_SANDBOX_MODES),
        }

    def build_command(self, model=None):
        if not self.enabled:
            raise PermissionError('Codex coding-agent execution requires explicit local authorization')
        if not self.codex_bin:
            raise CodexAgentError('Codex CLI is not installed on this device')
        cmd = [
            self.codex_bin,
            'exec',
            '--sandbox',
            self.sandbox_mode,
            '--cd',
            str(self.workspace),
            '--json',
        ]
        if model:
            cmd.extend(['--model', str(model)])
        cmd.append('-')
        return cmd

    def run_task(self, prompt, model=None, timeout=180):
        if not isinstance(prompt, str) or not prompt.strip():
            raise ValueError('Prompt is required')
        cmd = self.build_command(model=model)
        result = self.runner(
            cmd,
            input=prompt,
            capture_output=True,
            text=True,
            timeout=timeout,
            check=False,
            shell=False,
        )
        stdout = (result.stdout or '')[:MAX_OUTPUT_BYTES]
        stderr = (result.stderr or '')[:8192]
        events = []
        last_message = ''
        for line in stdout.splitlines():
            line = line.strip()
            if not line.startswith('{'):
                continue
            try:
                event = json.loads(line)
                events.append(event)
                if event.get('type') == 'item.completed':
                    item = event.get('item') or {}
                    if item.get('type') == 'agent_message' and isinstance(item.get('text'), str):
                        last_message = item['text']
            except ValueError:
                continue

        if result.returncode != 0:
            classification = failure_details({'outcome': 'failed', 'result': {'error': stderr or stdout}})['classification']
            return {
                'status': 'failed',
                'failure_reason': classification,
                'content': last_message or None,
                'sandbox_mode': self.sandbox_mode,
                'workspace': str(self.workspace),
                'events_count': len(events),
            }

        return {
            'status': 'succeeded',
            'failure_reason': None,
            'content': last_message,
            'sandbox_mode': self.sandbox_mode,
            'workspace': str(self.workspace),
            'events_count': len(events),
        }
