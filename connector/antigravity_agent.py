"""Controlled native Antigravity (`agy`) integration and read-only catalog discovery."""
import json
import os
import re
import shutil
import subprocess
from pathlib import Path

from connector.diagnostics import failure_details
from connector.workspace import validate_workspace_root

ALLOWED_MODES = frozenset({'plan', 'accept-edits'})
ALLOWED_EFFORTS = frozenset({'low', 'medium', 'high', 'xhigh', 'max'})
MODEL_LINE_RE = re.compile(r'^([a-zA-Z0-9_.:-]+)\s+(.+)$')
MCP_LINE_RE = re.compile(r'^([a-zA-Z0-9_.-]+)\s+(\S+)\s+(\S+)\s+(.+)$')


class AntigravityAgentError(RuntimeError):
    """Raised when Antigravity execution cannot proceed safely."""


def _clean_lines(text):
    # Strip ANSI control/spinner sequences before parsing CLI table output.
    cleaned = re.sub(r'\x1b\[[0-9;]*[A-Za-z]|\r', '\n', text or '')
    return [line.strip() for line in cleaned.splitlines() if line.strip()]


def parse_agy_models(output):
    models = []
    for line in _clean_lines(output):
        if line.startswith(('⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏')) or 'Fetching available models' in line:
            continue
        match = MODEL_LINE_RE.match(line)
        if not match:
            continue
        key, display = match.group(1).strip(), match.group(2).strip()
        if not key.startswith(('gemini', 'claude', 'gpt', 'agy')) and '-' not in key:
            continue
        effort = None
        for level in ('xhigh', 'high', 'medium', 'low', 'max'):
            if key.endswith(f'-{level}'):
                effort = level
                break
        models.append({
            'model_key': key[:120],
            'name': display[:100],
            'default_reasoning_effort': effort,
            'reasoning_efforts': [effort] if effort else ['low', 'medium', 'high'],
        })
    return models


def parse_agy_mcp(output):
    servers = []
    for line in _clean_lines(output):
        if line.upper().startswith('NAME ') or line.startswith('---'):
            continue
        match = MCP_LINE_RE.match(line)
        if not match:
            continue
        servers.append({
            'name': match.group(1),
            'type': match.group(2),
            'status': match.group(3),
        })
    return servers


def discover_antigravity(agy_bin=None, runner=subprocess.run):
    """Inspect installed `agy` CLI version, models, and MCP metadata without scraping tokens."""
    binary = agy_bin or shutil.which('agy') or shutil.which('antigravity')
    agy_dir = Path.home() / '.gemini/antigravity'
    cli_dir = Path.home() / '.gemini/antigravity-cli'
    version = None
    models = []
    mcp_servers = []
    if binary:
        try:
            ver = runner([binary, '--version'], capture_output=True, text=True, timeout=5, check=False)
            if ver.returncode == 0:
                version = ver.stdout.strip().splitlines()[0][:40] if ver.stdout.strip() else None
        except (OSError, subprocess.SubprocessError):
            version = None
        try:
            mod = runner([binary, 'models'], capture_output=True, text=True, timeout=10, check=False)
            if mod.returncode == 0:
                models = parse_agy_models(mod.stdout)
        except (OSError, subprocess.SubprocessError):
            models = []
        try:
            mcp = runner([binary, 'mcp', 'list'], capture_output=True, text=True, timeout=5, check=False)
            if mcp.returncode == 0:
                mcp_servers = parse_agy_mcp(mcp.stdout)
        except (OSError, subprocess.SubprocessError):
            mcp_servers = []

    return {
        'surface': 'antigravity_cli',
        'installed': bool(binary),
        'version': version,
        'workspace_present': agy_dir.is_dir(),
        'cli_auth_dir_present': cli_dir.is_dir(),
        'preserves_existing_auth': True,
        'models': models,
        'mcp_servers': mcp_servers,
        'quota_status': 'unavailable',
    }


class AntigravityAgentAdapter:
    """Runs official `agy --print` inside an authorized workspace with sandboxing."""

    def __init__(self, workspace, enabled=False, mode='plan', effort='medium', agy_bin=None, runner=subprocess.run):
        if mode not in ALLOWED_MODES:
            raise ValueError(f'Unsupported Antigravity mode: {mode}')
        if effort and effort not in ALLOWED_EFFORTS:
            raise ValueError(f'Unsupported reasoning effort: {effort}')
        self.workspace = validate_workspace_root(str(workspace))
        self.enabled = bool(enabled)
        self.mode = mode
        self.effort = effort
        self.agy_bin = agy_bin or shutil.which('agy')
        self.runner = runner

    def build_command(self, model=None):
        if not self.enabled:
            raise PermissionError('Antigravity execution requires explicit local authorization')
        if not self.agy_bin:
            raise AntigravityAgentError('Antigravity CLI (`agy`) is not installed on this device')
        cmd = [
            self.agy_bin,
            '--print',
            '--output-format',
            'stream-json',
            '--sandbox',
            '--mode',
            self.mode,
            '--add-dir',
            str(self.workspace),
        ]
        if self.effort:
            cmd.extend(['--effort', self.effort])
        if model:
            cmd.extend(['--model', str(model)])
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
            cwd=str(self.workspace),
        )
        stdout = (result.stdout or '')[:262144]
        stderr = (result.stderr or '')[:8192]
        last_text = ''
        events_count = 0
        for line in stdout.splitlines():
            line = line.strip()
            if not line.startswith('{'):
                continue
            try:
                ev = json.loads(line)
                events_count += 1
                if isinstance(ev.get('text'), str):
                    last_text = ev['text']
                elif isinstance(ev.get('result'), str):
                    last_text = ev['result']
            except ValueError:
                continue

        if result.returncode != 0:
            classification = failure_details({'outcome': 'failed', 'result': {'error': stderr or stdout}})['classification']
            return {
                'status': 'failed',
                'failure_reason': classification,
                'content': last_text or None,
                'mode': self.mode,
                'workspace': str(self.workspace),
                'events_count': events_count,
            }

        return {
            'status': 'succeeded',
            'failure_reason': None,
            'content': last_text or stdout.strip(),
            'mode': self.mode,
            'workspace': str(self.workspace),
            'events_count': events_count,
        }
