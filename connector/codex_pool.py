"""Operational Codex account pool, rate-limit monitor, and model catalog via official codex app-server."""
import json
import os
import re
import shutil
import stat
import subprocess
import threading
import time
import uuid
from pathlib import Path

from connector.runtime import private_directory

SAFE_ID_RE = re.compile(r'^[a-zA-Z0-9_-]{4,64}$')
SWITCHER_LINE_RE = re.compile(r'^\s*\d+\.\s*(★\s*\[AKTIF\]|\[\s*\])\s+([^\s]+)\s+\(([^)]+)\)')


def _now_iso():
    return time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())


def _safe_read_json(path, default):
    path = Path(path)
    if not path.exists():
        return default
    if path.is_symlink():
        raise PermissionError('Refusing symlink pool metadata')
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(fd, 'r', encoding='utf-8') as handle:
        info = os.fstat(handle.fileno())
        if os.name == 'posix' and (not stat.S_ISREG(info.st_mode) or info.st_uid != os.getuid() or stat.S_IMODE(info.st_mode) & 0o077):
            raise PermissionError('Unsafe pool metadata permissions')
        raw = handle.read(524288)
    data = json.loads(raw or '{}')
    return data if isinstance(data, type(default)) else default


def _safe_write_json(path, data):
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w', encoding='utf-8') as handle:
        json.dump(data, handle, indent=2)
        handle.flush()
        os.fsync(handle.fileno())


def _normalize_bucket(bucket):
    if not isinstance(bucket, dict):
        return None
    used = bucket.get('usedPercent')
    remaining = max(0, 100 - int(used)) if isinstance(used, (int, float)) else None
    resets_at = bucket.get('resetsAt')
    return {
        'used_percent': int(used) if isinstance(used, (int, float)) else None,
        'remaining_percent': remaining,
        'window_mins': bucket.get('windowDurationMins'),
        'resets_at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(int(resets_at))) if isinstance(resets_at, (int, float)) else None,
        'resets_epoch': int(resets_at) if isinstance(resets_at, (int, float)) else None,
    }


def _normalize_rate_limits(result):
    if not isinstance(result, dict):
        return None
    rl = result.get('rateLimits')
    if not isinstance(rl, dict):
        return None
    primary = _normalize_bucket(rl.get('primary'))
    secondary = _normalize_bucket(rl.get('secondary'))
    reached = rl.get('rateLimitReachedType')
    allowed = result.get('ordinaryUsageAllowed')
    availability = 'available'
    if reached or allowed is False or (primary and primary['remaining_percent'] == 0) or (secondary and secondary['remaining_percent'] == 0):
        availability = 'rate_limited'
    return {
        'status': 'ok',
        'limit_id': rl.get('limitId'),
        'plan_type': rl.get('planType'),
        'ordinary_usage_allowed': allowed,
        'rate_limit_reached_type': reached,
        'availability': availability,
        'primary': primary,
        'secondary': secondary,
        'credits': rl.get('credits') if isinstance(rl.get('credits'), dict) else None,
    }


def _normalize_models(result):
    items = result.get('data') if isinstance(result, dict) else None
    if not isinstance(items, list):
        return []
    models = []
    for item in items[:100]:
        if not isinstance(item, dict) or item.get('hidden'):
            continue
        model_key = item.get('model') or item.get('id')
        if not isinstance(model_key, str) or not model_key:
            continue
        efforts = []
        for eff in item.get('supportedReasoningEfforts') or []:
            if isinstance(eff, dict) and isinstance(eff.get('reasoningEffort'), str):
                efforts.append(eff['reasoningEffort'])
        models.append({
            'model_key': model_key[:120],
            'name': str(item.get('displayName') or model_key)[:100],
            'description': str(item.get('description') or '')[:300],
            'reasoning_efforts': efforts,
            'default_reasoning_effort': item.get('defaultReasoningEffort'),
            'is_default': bool(item.get('isDefault')),
        })
    return models


class CodexAppServerClient:
    """Thin stdio JSON-RPC client for official `codex app-server --listen stdio://`."""

    def __init__(self, codex_home=None, codex_bin=None):
        self.codex_home = str(codex_home) if codex_home else None
        self.codex_bin = codex_bin or shutil.which('codex')
        self.proc = None
        self._seq = 0
        self._notifications = []

    def __enter__(self):
        self.start()
        return self

    def __exit__(self, *_):
        self.close()

    def start(self):
        if not self.codex_bin:
            raise RuntimeError('Codex CLI is not installed on this device')
        env = os.environ.copy()
        if self.codex_home:
            env['CODEX_HOME'] = self.codex_home
        self.proc = subprocess.Popen(
            [self.codex_bin, 'app-server', '--listen', 'stdio://'],
            stdin=subprocess.PIPE,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            text=True,
            env=env,
        )
        self.call('initialize', {
            'clientInfo': {'name': 'personal-ai-os', 'version': '1.0.0'},
            'capabilities': {},
        }, timeout=10)
        self.notify('initialized', {})

    def notify(self, method, params=None):
        if not self.proc or not self.proc.stdin:
            raise RuntimeError('App server not started')
        self.proc.stdin.write(json.dumps({'jsonrpc': '2.0', 'method': method, 'params': params or {}}) + '\n')
        self.proc.stdin.flush()

    def call(self, method, params=None, timeout=12):
        if not self.proc or not self.proc.stdin or not self.proc.stdout:
            raise RuntimeError('App server not started')
        self._seq += 1
        req_id = self._seq
        self.proc.stdin.write(json.dumps({'jsonrpc': '2.0', 'id': req_id, 'method': method, 'params': params or {}}) + '\n')
        self.proc.stdin.flush()
        deadline = time.time() + timeout
        while time.time() < deadline:
            line = self.proc.stdout.readline()
            if not line:
                break
            try:
                msg = json.loads(line)
            except ValueError:
                continue
            if msg.get('id') == req_id:
                if 'error' in msg:
                    raise RuntimeError(msg['error'].get('message') or 'Codex RPC error')
                return msg.get('result')
            if 'method' in msg:
                self._notifications.append(msg)
        raise TimeoutError(f'Codex RPC {method} timed out')

    def drain_notifications(self):
        items = list(self._notifications)
        self._notifications.clear()
        return items

    def close(self):
        if self.proc:
            for stream in (self.proc.stdin, self.proc.stdout, self.proc.stderr):
                if stream:
                    try:
                        stream.close()
                    except Exception:
                        pass
            try:
                self.proc.terminate()
                self.proc.wait(timeout=2)
            except Exception:
                try:
                    self.proc.kill()
                except Exception:
                    pass
            self.proc = None


def read_switcher_accounts_readonly():
    """Invoke `codex-switch list` read-only without reading credential files."""
    switcher = shutil.which('codex-switch')
    if not switcher:
        return []
    try:
        res = subprocess.run([switcher, 'list'], capture_output=True, text=True, check=False, timeout=5)
    except (OSError, subprocess.SubprocessError):
        return []
    if res.returncode != 0:
        return []
    accounts = []
    for line in res.stdout.splitlines():
        match = SWITCHER_LINE_RE.match(line)
        if not match:
            continue
        is_active = 'AKTIF' in match.group(1)
        email = match.group(2).strip()
        plan = match.group(3).strip()
        accounts.append({
            'email': email,
            'plan_type': plan,
            'active_in_switcher': is_active,
        })
    return accounts


class CodexPoolManager:
    """Manages active Codex session, isolated per-account OAuth sessions, and usage/model sync."""

    def __init__(self, state_dir, client_factory=CodexAppServerClient, switcher_reader=read_switcher_accounts_readonly):
        self.state_dir = private_directory(state_dir) if os.name == 'posix' else Path(state_dir)
        self.accounts_dir = self.state_dir / 'codex-accounts'
        if os.name == 'posix':
            private_directory(self.accounts_dir)
        else:
            self.accounts_dir.mkdir(parents=True, exist_ok=True)
        self.pool_file = self.state_dir / 'codex_pool.json'
        self.client_factory = client_factory
        self.switcher_reader = switcher_reader
        self._lock = threading.Lock()
        self._pending_logins = {}

    def _load_pool(self):
        data = _safe_read_json(self.pool_file, {'accounts': {}, 'models': [], 'default_account_id': None, 'last_synced_at': None})
        data.setdefault('accounts', {})
        data.setdefault('models', [])
        data.setdefault('default_account_id', None)
        data.setdefault('last_synced_at', None)
        return data

    def _save_pool(self, data):
        _safe_write_json(self.pool_file, data)

    def _query_home(self, codex_home=None):
        with self.client_factory(codex_home=codex_home) as rpc:
            account_res = None
            rate_res = None
            usage_res = None
            models_res = None
            rate_error = None

            try:
                account_res = rpc.call('account/read', {'refreshToken': False}, timeout=12)
            except Exception as err:
                account_res = {'error': str(err)}
            try:
                rate_res = rpc.call('account/rateLimits/read', {}, timeout=10)
            except Exception as err:
                rate_error = str(err)
            try:
                usage_res = rpc.call('account/usage/read', {}, timeout=8)
            except Exception:
                usage_res = None
            try:
                models_res = rpc.call('model/list', {'limit': 100}, timeout=10)
            except Exception:
                models_res = None

            return {
                'account': account_res,
                'rate_limits': _normalize_rate_limits(rate_res),
                'rate_error': rate_error,
                'usage_summary': usage_res.get('summary') if isinstance(usage_res, dict) else None,
                'models': _normalize_models(models_res),
            }

    def get_pool(self):
        with self._lock:
            return self._load_pool()

    def refresh_pool(self):
        with self._lock:
            pool = self._load_pool()
            accounts = pool['accounts']
            now = _now_iso()
            all_models = {}

            # 1. Refresh primary active Codex session (~/.codex, read-only)
            try:
                active_obs = self._query_home(codex_home=None)
                acct = (active_obs['account'] or {}).get('account') if isinstance(active_obs['account'], dict) else None
                routing = (active_obs['account'] or {}).get('workspaceRouting') if isinstance(active_obs['account'], dict) else None
                email = acct.get('email') if isinstance(acct, dict) else None
                active_id = 'codex-active'
                prev = accounts.get(active_id, {})
                rate = active_obs['rate_limits'] or prev.get('rate_limits')
                availability = rate['availability'] if isinstance(rate, dict) and 'availability' in rate else ('available' if acct else 'unavailable')
                accounts[active_id] = {
                    'id': active_id,
                    'label': email or 'Active Codex CLI session',
                    'source': 'active_codex',
                    'codex_home': None,
                    'email': email,
                    'plan_type': acct.get('planType') if isinstance(acct, dict) else prev.get('plan_type'),
                    'workspace_name': acct.get('workspaceName') if isinstance(acct, dict) else prev.get('workspace_name'),
                    'chatgpt_account_id': routing.get('chatgptAccountId') if isinstance(routing, dict) else prev.get('chatgpt_account_id'),
                    'auth_status': 'authenticated' if acct else 'logged_out',
                    'availability': availability,
                    'rate_limits': rate,
                    'rate_error': active_obs['rate_error'],
                    'usage_summary': active_obs['usage_summary'] or prev.get('usage_summary'),
                    'last_synced_at': now,
                }
                for m in active_obs['models']:
                    all_models[m['model_key']] = m
                if not pool['default_account_id'] and acct:
                    pool['default_account_id'] = active_id
            except Exception as err:
                prev = accounts.get('codex-active', {})
                accounts['codex-active'] = {
                    **prev,
                    'id': 'codex-active',
                    'label': prev.get('label') or 'Active Codex CLI session',
                    'source': 'active_codex',
                    'codex_home': None,
                    'auth_status': prev.get('auth_status') or 'error',
                    'availability': 'unavailable',
                    'rate_error': str(err),
                    'last_synced_at': now,
                }

            # 2. Refresh isolated Personal AI OS Codex accounts (never touching ~/.codex)
            for acc_id, entry in list(accounts.items()):
                if entry.get('source') != 'isolated_app_server' or not entry.get('codex_home'):
                    continue
                if entry.get('auth_status') == 'login_pending':
                    continue
                try:
                    obs = self._query_home(codex_home=entry['codex_home'])
                    acct = (obs['account'] or {}).get('account') if isinstance(obs['account'], dict) else None
                    routing = (obs['account'] or {}).get('workspaceRouting') if isinstance(obs['account'], dict) else None
                    rate = obs['rate_limits'] or entry.get('rate_limits')
                    availability = rate['availability'] if isinstance(rate, dict) and 'availability' in rate else ('available' if acct else 'logged_out')
                    accounts[acc_id] = {
                        **entry,
                        'label': (acct.get('email') if isinstance(acct, dict) and acct.get('email') else entry.get('label')),
                        'email': acct.get('email') if isinstance(acct, dict) else entry.get('email'),
                        'plan_type': acct.get('planType') if isinstance(acct, dict) else entry.get('plan_type'),
                        'workspace_name': acct.get('workspaceName') if isinstance(acct, dict) else entry.get('workspace_name'),
                        'chatgpt_account_id': routing.get('chatgptAccountId') if isinstance(routing, dict) else entry.get('chatgpt_account_id'),
                        'auth_status': 'authenticated' if acct else 'logged_out',
                        'availability': availability,
                        'rate_limits': rate,
                        'rate_error': obs['rate_error'],
                        'usage_summary': obs['usage_summary'] or entry.get('usage_summary'),
                        'last_synced_at': now,
                    }
                    for m in obs['models']:
                        all_models.setdefault(m['model_key'], m)
                except Exception as err:
                    accounts[acc_id]['rate_error'] = str(err)
                    accounts[acc_id]['last_synced_at'] = now

            # 3. Read-only compatibility listing from existing codex-switch (no secrets read!)
            active_email = (accounts.get('codex-active') or {}).get('email')
            for sw in self.switcher_reader():
                sw_id = 'switcher-' + re.sub(r'[^a-zA-Z0-9_-]+', '-', sw['email']).strip('-').lower()[:48]
                if sw['email'] == active_email:
                    continue
                prev = accounts.get(sw_id, {})
                accounts[sw_id] = {
                    'id': sw_id,
                    'label': sw['email'],
                    'source': 'codex_switcher',
                    'codex_home': None,
                    'email': sw['email'],
                    'plan_type': sw['plan_type'],
                    'workspace_name': None,
                    'chatgpt_account_id': None,
                    'auth_status': 'switcher_managed',
                    'availability': 'switcher_standby',
                    'rate_limits': prev.get('rate_limits'),
                    'rate_error': None,
                    'usage_summary': prev.get('usage_summary'),
                    'last_synced_at': now,
                }

            if all_models:
                pool['models'] = sorted(all_models.values(), key=lambda m: m['model_key'])
            pool['last_synced_at'] = now
            self._save_pool(pool)
            return pool

    def start_login(self, label=None):
        """Start official ChatGPT OAuth login inside an isolated CODEX_HOME directory."""
        profile_id = f'acct-{uuid.uuid4().hex[:12]}'
        home_dir = self.accounts_dir / profile_id
        if os.name == 'posix':
            private_directory(home_dir)
        else:
            home_dir.mkdir(parents=True, exist_ok=True)

        rpc = self.client_factory(codex_home=str(home_dir))
        rpc.start()
        try:
            res = rpc.call('account/login/start', {'type': 'chatgpt'}, timeout=15)
        except Exception:
            rpc.close()
            raise

        login_id = res.get('loginId')
        auth_url = res.get('authUrl')
        if not auth_url or not login_id:
            rpc.close()
            raise RuntimeError('Codex app-server did not return an official OAuth URL')

        with self._lock:
            pool = self._load_pool()
            pool['accounts'][profile_id] = {
                'id': profile_id,
                'label': (label or 'New Codex account').strip()[:100],
                'source': 'isolated_app_server',
                'codex_home': str(home_dir),
                'email': None,
                'plan_type': None,
                'workspace_name': None,
                'chatgpt_account_id': None,
                'auth_status': 'login_pending',
                'availability': 'unavailable',
                'rate_limits': None,
                'rate_error': None,
                'usage_summary': None,
                'last_synced_at': _now_iso(),
            }
            self._save_pool(pool)

        state = {'rpc': rpc, 'login_id': login_id, 'completed': False, 'success': False, 'error': None}
        self._pending_logins[profile_id] = state

        def _wait():
            try:
                deadline = time.time() + 300
                while time.time() < deadline and not state['completed']:
                    if not rpc.proc or not rpc.proc.stdout:
                        break
                    line = rpc.proc.stdout.readline()
                    if not line:
                        break
                    try:
                        msg = json.loads(line)
                    except ValueError:
                        continue
                    if msg.get('method') == 'account/login/completed':
                        params = msg.get('params') or {}
                        if params.get('loginId') == login_id:
                            state['completed'] = True
                            state['success'] = bool(params.get('success'))
                            state['error'] = params.get('error')
                            break
            finally:
                rpc.close()
                if state['completed'] and state['success']:
                    self.refresh_pool()
                elif state['completed']:
                    with self._lock:
                        pool = self._load_pool()
                        if profile_id in pool['accounts']:
                            pool['accounts'][profile_id]['auth_status'] = 'error'
                            pool['accounts'][profile_id]['rate_error'] = state['error'] or 'Login failed'
                            self._save_pool(pool)

        threading.Thread(target=_wait, name=f'codex-login-{profile_id}', daemon=True).start()
        return {'profile_id': profile_id, 'login_id': login_id, 'auth_url': auth_url}

    def login_status(self, profile_id):
        if not SAFE_ID_RE.match(profile_id or ''):
            raise ValueError('Invalid profile ID')
        state = self._pending_logins.get(profile_id)
        pool = self.get_pool()
        account = pool['accounts'].get(profile_id)
        if not account:
            raise KeyError('Profile not found')
        return {
            'profile_id': profile_id,
            'completed': bool(state['completed']) if state else account.get('auth_status') != 'login_pending',
            'success': bool(state['success']) if state else account.get('auth_status') == 'authenticated',
            'error': state.get('error') if state else account.get('rate_error'),
            'account': account,
            'pool': pool,
        }

    def set_default(self, profile_id):
        with self._lock:
            pool = self._load_pool()
            if profile_id not in pool['accounts']:
                raise KeyError('Profile not found')
            pool['default_account_id'] = profile_id
            self._save_pool(pool)
            return pool

    def remove_account(self, profile_id):
        with self._lock:
            pool = self._load_pool()
            entry = pool['accounts'].get(profile_id)
            if not entry:
                raise KeyError('Profile not found')
            if entry.get('source') == 'isolated_app_server' and entry.get('codex_home'):
                try:
                    with self.client_factory(codex_home=entry['codex_home']) as rpc:
                        rpc.call('account/logout', {}, timeout=8)
                except Exception:
                    pass
                home = Path(entry['codex_home'])
                if home.exists() and home.is_relative_to(self.accounts_dir):
                    shutil.rmtree(home, ignore_errors=True)
            del pool['accounts'][profile_id]
            if pool.get('default_account_id') == profile_id:
                pool['default_account_id'] = next(iter(pool['accounts']), None)
            self._save_pool(pool)
            return pool
