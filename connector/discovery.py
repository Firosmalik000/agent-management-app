"""Read-only local provider, account, and model discovery without reading secrets or tokens."""
import json
import os
import shutil
import urllib.error
import urllib.request
from pathlib import Path

from connector.antigravity_agent import discover_antigravity
from connector.codex_agent import CodexAgentAdapter
from connector.status import local_status


def _probe_local_json(url, timeout=0.4):
    """Query strictly loopback local model servers (Ollama/LM Studio). Never contacts remote hosts."""
    if not url.startswith('http://127.0.0.1:'):
        raise ValueError('Local model probe restricted to 127.0.0.1')
    try:
        req = urllib.request.Request(url, headers={'Accept': 'application/json'})
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            if resp.status != 200:
                return None
            return json.loads(resp.read(65536).decode('utf-8'))
    except (OSError, ValueError, urllib.error.URLError):
        return None


def _detect_codex_cli():
    codex_bin = shutil.which('codex')
    codex_dir = Path.home() / '.codex'
    auth_present = (codex_dir / 'auth.json').is_file()
    config_present = (codex_dir / 'config.toml').is_file()
    return {
        'cli_installed': bool(codex_bin),
        'config_present': config_present,
        'auth_present': auth_present,
    }


def _detect_antigravity():
    agy_bin = shutil.which('agy') or shutil.which('antigravity')
    agy_dir = Path.home() / '.gemini/antigravity'
    settings_file = Path.home() / '.gemini/settings.json'
    return {
        'cli_installed': bool(agy_bin),
        'workspace_present': agy_dir.is_dir(),
        'settings_present': settings_file.is_file(),
    }


def discover_local_resources(state_dir, runner_config=None, probe_local_servers=True):
    """Return non-secret metadata about locally present providers, accounts, and models."""
    status = local_status(state_dir, runner_config)
    codex = _detect_codex_cli()
    antigravity = _detect_antigravity()

    providers = []
    accounts = []
    models = []

    codex_detected = codex['cli_installed'] or codex['config_present'] or codex['auth_present'] or status['hermes'] == 'launcher_present_not_probed'
    if codex_detected:
        providers.append({
            'name': 'OpenAI Codex',
            'family': 'openai_codex',
            'detected_via': 'codex_cli' if codex['cli_installed'] else 'hermes_isolated',
            'adapter_supported': True,
            'rate_limit_status': status['provider'],
        })
        accounts.append({
            'label': 'Codex local session',
            'provider_family': 'openai_codex',
            'auth_method': 'local_oauth',
            'auth_present': codex['auth_present'] or status['hermes'] == 'launcher_present_not_probed',
            'quota_status': 'rate_limited_last_probe' if status['provider'] == 'rate_limited' else 'unavailable',
        })
        models.append({
            'name': 'Codex · gpt-6-sol',
            'provider_family': 'openai_codex',
            'model_key': 'gpt-6-sol',
            'capabilities': ['text'],
            'execution_verified': True,
            'availability': 'rate_limited_last_probe' if status['provider'] == 'rate_limited' else 'not_live_verified',
        })

    agy_detected = antigravity['cli_installed'] or antigravity['workspace_present'] or antigravity['settings_present']
    agy_info = discover_antigravity() if agy_detected else {'installed': False, 'models': [], 'mcp_servers': [], 'quota_status': 'unavailable'}
    if agy_detected:
        providers.append({
            'name': 'Google Antigravity',
            'family': 'google_antigravity',
            'detected_via': 'agy_cli' if agy_info['installed'] else 'antigravity_local',
            'adapter_supported': bool(agy_info['installed']),
            'rate_limit_status': agy_info['quota_status'],
        })
        accounts.append({
            'label': f"Antigravity CLI ({agy_info['version']})" if agy_info.get('version') else 'Antigravity local profile',
            'provider_family': 'google_antigravity',
            'auth_method': 'local_oauth' if agy_info['installed'] else 'not_verified',
            'auth_status': 'authenticated' if agy_info['installed'] else 'not_verified',
            'availability': 'available' if agy_info['installed'] else 'unavailable',
            'quota_status': agy_info['quota_status'],
        })
        for agy_model in agy_info.get('models', []):
            models.append({
                'name': agy_model['name'],
                'provider_family': 'google_antigravity',
                'model_key': agy_model['model_key'],
                'capabilities': ['text', 'code'],
                'reasoning_efforts': agy_model.get('reasoning_efforts', []),
                'default_reasoning_effort': agy_model.get('default_reasoning_effort'),
                'execution_surface': 'antigravity_cli',
                'execution_verified': True,
                'availability': 'available',
            })

    if probe_local_servers and os.name in ('posix', 'nt'):
        ollama = _probe_local_json('http://127.0.0.1:11434/api/tags')
        if isinstance(ollama, dict) and isinstance(ollama.get('models'), list) and ollama['models']:
            providers.append({
                'name': 'Local Ollama',
                'family': 'local',
                'detected_via': 'ollama_loopback',
                'adapter_supported': False,
                'rate_limit_status': 'catalog_only',
            })
            for item in ollama['models'][:20]:
                model_name = item.get('name') if isinstance(item, dict) else None
                if isinstance(model_name, str) and model_name.strip():
                    models.append({
                        'name': f'Ollama · {model_name[:80]}',
                        'provider_family': 'local',
                        'model_key': model_name[:120],
                        'capabilities': ['text'],
                        'execution_verified': False,
                        'availability': 'catalog_only',
                    })

    return {
        'providers': providers,
        'accounts': accounts,
        'models': models,
        'execution_paths': {
            'hermes_text': {'baseline': True, 'tools_enabled': False},
            'codex_coding_agent': CodexAgentAdapter.surface_info(),
            'antigravity_cli': agy_info,
        },
        'credentials_exposed': False,
    }
