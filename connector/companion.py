"""Lightweight native companion service, loopback bridge, and custom URI handler."""
import argparse
import errno
import json
import os
import shutil
import signal
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

from connector.adapters import build_workflow_plan, discover_adapters
from connector.client import Connector, DeliveryError, Transport
from connector.codex_agent import CodexAgentAdapter
from connector.codex_pool import CodexPoolManager
from connector.discovery import discover_local_resources
from connector.runtime import Credentials, capabilities, onboard, private_directory
from connector.skills_registry import discover_skills, match_skills
from connector.workflow_executor import execute_workflow_step
from connector.status import local_status
from connector.workspace import (
    WorkspaceRegistry,
    inspect_workspace,
    list_tree,
    pick_directory_native,
    read_workspace_file,
    validate_workspace_root,
    workspace_diff,
)

DEFAULT_STATE_DIR = str(Path.home() / '.local/share/personal-ai-os-connector')
DEFAULT_HOST = '127.0.0.1'
DEFAULT_PORT = 47321
COMPANION_VERSION = '1.0.0'
FORBIDDEN_URI_PARAMS = frozenset({'token', 'secret', 'password', 'credential', 'auth', 'command', 'cmd', 'exec', 'shell'})


def normalize_origin(url):
    parsed = urllib.parse.urlsplit(url)
    if parsed.scheme != 'https' or not parsed.netloc or parsed.username or parsed.password:
        raise ValueError('Trusted HTTPS hub origin required')
    return f'{parsed.scheme}://{parsed.netloc}'


def parse_companion_uri(uri):
    """Validate personal-ai-os://pair?hub=...&code=... without accepting credentials or commands."""
    parsed = urllib.parse.urlsplit(uri)
    if parsed.scheme != 'personal-ai-os':
        raise ValueError('Unsupported URI scheme')
    action = (parsed.netloc or parsed.path.lstrip('/')).lower()
    if action not in ('pair', 'connect'):
        raise ValueError('Unsupported companion URI action')
    params = urllib.parse.parse_qs(parsed.query, keep_blank_values=False, strict_parsing=True)
    keys = {k.lower() for k in params}
    if keys & FORBIDDEN_URI_PARAMS:
        raise ValueError('URI must not carry credentials or shell commands')
    if not keys <= {'hub', 'code'}:
        raise ValueError('Unexpected URI parameters')
    hub = params.get('hub', [None])[0]
    code = params.get('code', [None])[0]
    if not hub or not code:
        raise ValueError('Pairing URI requires hub and code')
    origin = normalize_origin(hub)
    if len(code) != 32 or any(c not in '0123456789abcdef' for c in code):
        raise ValueError('Invalid pairing code')
    return {'action': action, 'hub': origin, 'code': code}


def default_confirm_pairing(hub, code):
    """Ask for explicit local user confirmation before consuming a pairing code."""
    summary = f'Connect this computer to {hub}?\nPairing code: {code[:6]}...{code[-4:]}'
    if os.name == 'posix' and (os.environ.get('DISPLAY') or os.environ.get('WAYLAND_DISPLAY')):
        if shutil.which('zenity'):
            res = subprocess.run(
                [
                    'zenity',
                    '--question',
                    '--modal',
                    '--timeout=90',
                    '--title=Personal AI OS Companion',
                    '--ok-label=Connect',
                    '--cancel-label=Cancel',
                    '--text=' + summary,
                ],
                check=False,
            )
            return res.returncode == 0
        if shutil.which('kdialog'):
            res = subprocess.run(['kdialog', '--title', 'Personal AI OS Companion', '--yesno', summary], check=False)
            return res.returncode == 0
    if sys.stdin and sys.stdin.isatty():
        reply = input(f'{summary} [y/N]: ').strip().lower()
        return reply in ('y', 'yes')
    return False


class MonitorWorker:
    """Managed background heartbeat and durable outbox/reconciliation worker with backoff."""

    def __init__(self, state_dir, runner_config=None, transport_factory=Transport, sleep=time.sleep, codex_pool=None):
        self.state_dir = Path(state_dir)
        self.runner_config = runner_config
        self.transport_factory = transport_factory
        self.sleep = sleep
        self.codex_pool = codex_pool
        self._lock = threading.Lock()
        self._stop_event = threading.Event()
        self._thread = None
        self.active = False
        self.last_heartbeat_at = None
        self.last_error = None
        self.reconnect_attempts = 0
        self._ticks = 0

    def start(self):
        with self._lock:
            if self._thread and self._thread.is_alive():
                return True
            if (self.state_dir / 'STOP').exists():
                return False
            if not Credentials(self.state_dir).exists():
                return False
            self._stop_event.clear()
            self.active = True
            self._thread = threading.Thread(target=self._loop, name='companion-monitor', daemon=True)
            self._thread.start()
            return True

    def stop(self):
        with self._lock:
            self._stop_event.set()
            thread = self._thread
            self.active = False
        if thread and thread.is_alive():
            thread.join(timeout=2)

    def send_initial_heartbeat(self):
        """Send an immediate heartbeat + capability report without blocking on slow discovery."""
        creds = Credentials(self.state_dir).load()
        client = Connector(self.state_dir / 'state.sqlite', self.transport_factory(creds['hub'], creds['token']))
        try:
            client.heartbeat()
            observed = local_status(self.state_dir, self.runner_config)
            runtime = {
                'mode': 'monitoring',
                'execution_permission': 'disabled',
                'hermes': observed['hermes'],
                'provider': observed['provider'],
            }
            client.transport.request('POST', '/api/v1/device/capabilities', {'report': capabilities(runtime)})
            self.last_heartbeat_at = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())
            self.last_error = None
            self.reconnect_attempts = 0
            return True
        except Exception as err:
            self.last_error = str(err)
            return False
        finally:
            client.close()

    def _run_once(self):
        creds = Credentials(self.state_dir).load()
        client = Connector(self.state_dir / 'state.sqlite', self.transport_factory(creds['hub'], creds['token']))
        try:
            client.heartbeat()
            observed = local_status(self.state_dir, self.runner_config)
            runtime = {
                'mode': 'monitoring',
                'execution_permission': 'disabled',
                'hermes': observed['hermes'],
                'provider': observed['provider'],
            }
            client.transport.request('POST', '/api/v1/device/capabilities', {'report': capabilities(runtime)})
            client.flush_one()
            for (key,) in client.db.execute("SELECT key FROM claims WHERE state != 'empty' LIMIT 1").fetchall():
                client.reconcile(key)
            self.last_heartbeat_at = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())
            self.last_error = None
            self.reconnect_attempts = 0
            self._ticks += 1
            if self.codex_pool and self._ticks % 5 == 1:
                try:
                    self.codex_pool.refresh_pool()
                except Exception:
                    pass
        finally:
            client.close()

    def _loop(self):
        delay = 60
        try:
            while not self._stop_event.is_set() and not (self.state_dir / 'STOP').exists():
                try:
                    self._run_once()
                    delay = 60
                except DeliveryError as error:
                    self.last_error = f'hub_status_{error.status}' if error.status else 'network_error'
                    if error.status in (401, 403):
                        break
                    self.reconnect_attempts += 1
                    delay = min(delay * 2, 900)
                except (OSError, ValueError, urllib.error.URLError):
                    self.last_error = 'connectivity_error'
                    self.reconnect_attempts += 1
                    delay = min(delay * 2, 900)
                self._stop_event.wait(delay)
        finally:
            self.active = False


class CompanionService:
    """Coordinates companion health, origin-verified loopback actions, and pairing."""

    def __init__(self, state_dir, allowed_origin=None, runner_config=None, confirm_fn=default_confirm_pairing, transport_factory=Transport, pick_fn=pick_directory_native):
        self.state_dir = private_directory(state_dir) if os.name == 'posix' else Path(state_dir)
        self.state_dir.mkdir(parents=True, exist_ok=True)
        self.allowed_origin = normalize_origin(allowed_origin) if allowed_origin else None
        self.runner_config = runner_config
        self.confirm_fn = confirm_fn
        self.transport_factory = transport_factory
        self.pick_fn = pick_fn
        self.workspaces = WorkspaceRegistry(self.state_dir)
        self.codex_pool = CodexPoolManager(self.state_dir)
        self.worker = MonitorWorker(self.state_dir, runner_config=runner_config, transport_factory=transport_factory, codex_pool=self.codex_pool)

    def trusted_origin(self):
        if self.allowed_origin:
            return self.allowed_origin
        if Credentials(self.state_dir).exists():
            try:
                return normalize_origin(Credentials(self.state_dir).load()['hub'])
            except (OSError, ValueError, KeyError):
                return None
        return None

    def is_origin_allowed(self, origin):
        if not origin:
            return False
        try:
            normalized = normalize_origin(origin)
        except ValueError:
            return False
        trusted = self.trusted_origin()
        return trusted == normalized if trusted else True

    def health(self):
        status = local_status(self.state_dir, self.runner_config)
        hub = None
        device_id = None
        if status['credential_present']:
            try:
                creds = Credentials(self.state_dir).load()
                hub = creds.get('hub')
                device_id = creds.get('device_id')
            except (OSError, ValueError, KeyError):
                hub = None
        return {
            'companion': 'running',
            'version': COMPANION_VERSION,
            'enrolled': status['credential_present'],
            'device_id': device_id,
            'hub': hub,
            'monitor_active': self.worker.active,
            'emergency_stop': status['emergency_stop'],
            'execution_permission': status['execution_permission'],
            'hermes': status['hermes'],
            'codex_agent': CodexAgentAdapter.surface_info(),
            'provider': status['provider'],
            'last_heartbeat_at': self.worker.last_heartbeat_at,
            'reconnect_attempts': self.worker.reconnect_attempts,
            'last_error': self.worker.last_error,
        }

    def pair(self, hub, code):
        origin = normalize_origin(hub)
        if not self.is_origin_allowed(origin):
            raise PermissionError('Origin mismatch')
        if not self.confirm_fn(origin, code):
            raise PermissionError('Local pairing confirmation declined')
        creds = Credentials(self.state_dir)
        if creds.exists():
            # Allow seamless re-pairing from the UI only if the prior hub credential is revoked (401/403).
            try:
                existing = creds.load()
                Connector(self.state_dir / 'state.sqlite', self.transport_factory(existing['hub'], existing['token'])).heartbeat()
                raise ValueError('Already enrolled with an active device; revoke it first before re-pairing')
            except DeliveryError as err:
                if err.status in (401, 403):
                    creds.path.unlink(missing_ok=True)
                else:
                    raise ValueError('Already enrolled; revoke existing device or stop before replacing') from err
        device_id = onboard(self.state_dir, origin, code, transport_factory=self.transport_factory)
        self.allowed_origin = origin
        self.worker.send_initial_heartbeat()
        self.worker.start()
        return {
            'device_id': device_id,
            'hub': origin,
            'monitor_active': self.worker.active,
            'last_heartbeat_at': self.worker.last_heartbeat_at,
        }

    def start_monitor(self):
        if (self.state_dir / 'STOP').exists():
            raise PermissionError('Emergency stop is active; clear STOP locally before starting')
        if not Credentials(self.state_dir).exists():
            raise ValueError('Device is not enrolled')
        self.worker.send_initial_heartbeat()
        started = self.worker.start()
        return {'monitor_active': started, 'last_heartbeat_at': self.worker.last_heartbeat_at}

    def stop_monitor(self):
        self.worker.stop()
        return {'monitor_active': False}

    def emergency_stop(self):
        fd = os.open(self.state_dir / 'STOP', os.O_CREAT | os.O_WRONLY | os.O_NOFOLLOW, 0o600)
        os.close(fd)
        self.worker.stop()
        return {'emergency_stop': True, 'monitor_active': False}

    def pick_workspace(self, project_id=None, initial_dir=None):
        selected = self.pick_fn(initial_dir)
        if not selected:
            return {'cancelled': True, 'path': None}
        root = validate_workspace_root(selected)
        if project_id:
            root = self.workspaces.authorize(project_id, str(root))
        return {'cancelled': False, 'path': str(root), 'summary': inspect_workspace(root)}

    def authorize_workspace(self, project_id, raw_path):
        root = validate_workspace_root(raw_path)
        if not self.confirm_fn(f'workspace:{root}', f'authorize:{project_id}'.ljust(32, '0')[:32]):
            raise PermissionError('Local workspace authorization declined')
        authorized = self.workspaces.authorize(project_id, str(root))
        return {'path': str(authorized), 'summary': inspect_workspace(authorized)}

    def inspect_project_workspace(self, project_id):
        root = self.workspaces.get(project_id)
        return inspect_workspace(root)

    def project_tree(self, project_id, relative_path=''):
        root = self.workspaces.get(project_id)
        return list_tree(root, relative_path)

    def project_read(self, project_id, relative_path):
        root = self.workspaces.get(project_id)
        return read_workspace_file(root, relative_path)

    def project_diff(self, project_id, relative_path=None):
        root = self.workspaces.get(project_id)
        return workspace_diff(root, relative_path)

    def discover_resources(self):
        return discover_local_resources(self.state_dir, self.runner_config)

    def discover_skills(self):
        skills = discover_skills()
        return {'skills': skills, 'count': len(skills)}

    def adapter_catalog(self):
        resources = discover_local_resources(self.state_dir, self.runner_config)
        paths = resources.get('execution_paths', {})
        codex_info = paths.get('codex_coding_agent', {})
        agy_info = paths.get('antigravity_cli', {})
        mcp_servers = agy_info.get('mcp_servers', [])
        hermes_status = local_status(self.state_dir, self.runner_config).get('hermes')
        adapters = discover_adapters(
            hermes_available=(hermes_status == 'launcher_present_not_probed') or bool(paths.get('hermes_text', {}).get('baseline')),
            codex_available=bool(codex_info.get('installed')),
            agy_available=bool(agy_info.get('installed')),
            mcp_servers=mcp_servers,
        )
        return {'adapters': adapters, 'mcp_present': bool(mcp_servers)}

    def plan_workflow(self, objective, project_id=None):
        if not isinstance(objective, str) or not objective.strip():
            raise ValueError('Objective is required')
        skills = discover_skills()
        matched = match_skills(skills, objective, limit=3)
        adapters = self.adapter_catalog()['adapters']
        has_workspace = bool(project_id and self.workspaces.exists(project_id)) if hasattr(self.workspaces, 'exists') else bool(project_id)
        plan = build_workflow_plan(objective, adapters=adapters, matched_skills=matched, has_workspace=has_workspace)
        return {'plan': plan, 'matched_skills': matched, 'adapters': adapters}

    def execute_step(self, step_payload, project_id=None):
        workspace_root = str(self.workspaces.get(project_id)) if project_id else None
        return execute_workflow_step(step_payload, workspace_root=workspace_root)


def make_handler(service):
    class CompanionHandler(BaseHTTPRequestHandler):
        def log_message(self, format, *args):
            return

        def _cors_headers(self, origin):
            if origin and service.is_origin_allowed(origin):
                self.send_header('Access-Control-Allow-Origin', origin)
                self.send_header('Vary', 'Origin')
                self.send_header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
                self.send_header('Access-Control-Allow-Headers', 'Content-Type')
                self.send_header('Access-Control-Allow-Private-Network', 'true')

        def _send_json(self, code, payload, origin=None):
            body = json.dumps(payload).encode('utf-8')
            self.send_response(code)
            self.send_header('Content-Type', 'application/json')
            self.send_header('Cache-Control', 'no-store')
            self._cors_headers(origin)
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def _check_origin(self):
            origin = self.headers.get('Origin')
            if not origin or not service.is_origin_allowed(origin):
                self._send_json(403, {'error': 'Untrusted origin'})
                return None
            return origin

        def do_OPTIONS(self):
            origin = self.headers.get('Origin')
            if not origin or not service.is_origin_allowed(origin):
                self.send_response(403)
                self.end_headers()
                return
            self.send_response(204)
            self._cors_headers(origin)
            self.end_headers()

        def do_GET(self):
            origin = self._check_origin()
            if not origin:
                return
            route = self.path.split('?')[0]
            if route == '/v1/health':
                self._send_json(200, service.health(), origin)
                return
            if route == '/v1/codex/pool':
                self._send_json(200, service.codex_pool.get_pool(), origin)
                return
            if route == '/v1/skills/discover':
                self._send_json(200, service.discover_skills(), origin)
                return
            if route == '/v1/adapters/catalog':
                self._send_json(200, service.adapter_catalog(), origin)
                return
            self._send_json(404, {'error': 'Not found'}, origin)

        def do_POST(self):
            origin = self._check_origin()
            if not origin:
                return
            route = self.path.split('?')[0]
            length = int(self.headers.get('Content-Length', '0') or '0')
            limit = 16384 if route.startswith('/v1/workflows/') else 4096
            if length > limit:
                self._send_json(413, {'error': 'Payload too large'}, origin)
                return
            raw = self.rfile.read(length) if length else b'{}'
            try:
                data = json.loads(raw.decode('utf-8'))
            except (UnicodeDecodeError, json.JSONDecodeError):
                self._send_json(400, {'error': 'Invalid JSON'}, origin)
                return
            try:
                if route == '/v1/pair':
                    hub = data.get('hub', '')
                    code = data.get('code', '')
                    if normalize_origin(hub) != normalize_origin(origin):
                        self._send_json(403, {'error': 'Pairing hub must match request origin'}, origin)
                        return
                    self._send_json(201, service.pair(hub, code), origin)
                    return
                if route == '/v1/monitor/start':
                    self._send_json(200, service.start_monitor(), origin)
                    return
                if route == '/v1/monitor/stop':
                    self._send_json(200, service.stop_monitor(), origin)
                    return
                if route == '/v1/emergency-stop':
                    self._send_json(200, service.emergency_stop(), origin)
                    return
                if route == '/v1/workspace/pick':
                    self._send_json(200, service.pick_workspace(data.get('project_id'), data.get('initial_dir')), origin)
                    return
                if route == '/v1/workspace/authorize':
                    self._send_json(200, service.authorize_workspace(data.get('project_id', ''), data.get('path', '')), origin)
                    return
                if route == '/v1/workspace/inspect':
                    self._send_json(200, service.inspect_project_workspace(data.get('project_id', '')), origin)
                    return
                if route == '/v1/workspace/tree':
                    self._send_json(200, service.project_tree(data.get('project_id', ''), data.get('path', '')), origin)
                    return
                if route == '/v1/workspace/read':
                    self._send_json(200, service.project_read(data.get('project_id', ''), data.get('path', '')), origin)
                    return
                if route == '/v1/workspace/diff':
                    self._send_json(200, service.project_diff(data.get('project_id', ''), data.get('path')), origin)
                    return
                if route == '/v1/resources/discover':
                    self._send_json(200, service.discover_resources(), origin)
                    return
                if route == '/v1/workflows/plan':
                    self._send_json(200, service.plan_workflow(data.get('objective', ''), data.get('project_id')), origin)
                    return
                if route == '/v1/workflows/execute-step':
                    self._send_json(200, service.execute_step(data.get('step', data), data.get('project_id')), origin)
                    return
                if route == '/v1/codex/refresh':
                    self._send_json(200, service.codex_pool.refresh_pool(), origin)
                    return
                if route == '/v1/codex/login/start':
                    self._send_json(200, service.codex_pool.start_login(data.get('label')), origin)
                    return
                if route == '/v1/codex/login/status':
                    self._send_json(200, service.codex_pool.login_status(data.get('profile_id', '')), origin)
                    return
                if route == '/v1/codex/default':
                    self._send_json(200, service.codex_pool.set_default(data.get('profile_id', '')), origin)
                    return
                if route == '/v1/codex/account/remove':
                    self._send_json(200, service.codex_pool.remove_account(data.get('profile_id', '')), origin)
                    return
                self._send_json(404, {'error': 'Not found'}, origin)
            except KeyError as err:
                self._send_json(404, {'error': str(err)}, origin)
            except PermissionError as err:
                self._send_json(403, {'error': str(err)}, origin)
            except (ValueError, RuntimeError, DeliveryError) as err:
                self._send_json(422, {'error': str(err)}, origin)

    return CompanionHandler


def create_server(service, host=DEFAULT_HOST, port=DEFAULT_PORT):
    if host != '127.0.0.1':
        raise ValueError('Companion bridge must bind strictly to loopback 127.0.0.1')
    return ThreadingHTTPServer((host, port), make_handler(service))


def write_runtime_metadata(state_dir, pid, port):
    path = Path(state_dir) / 'companion.json'
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w') as handle:
        json.dump({'pid': pid, 'port': port}, handle)


def read_runtime_metadata(state_dir):
    path = Path(state_dir) / 'companion.json'
    if not path.exists() or path.is_symlink():
        return None
    try:
        return json.loads(path.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return None


def is_pid_running(pid):
    if not isinstance(pid, int) or pid <= 0:
        return False
    try:
        os.kill(pid, 0)
        return True
    except OSError as err:
        return err.errno == errno.EPERM


def handle_uri(uri, state_dir=DEFAULT_STATE_DIR, port=DEFAULT_PORT, confirm_fn=default_confirm_pairing, transport_factory=Transport):
    parsed = parse_companion_uri(uri)
    if not confirm_fn(parsed['hub'], parsed['code']):
        raise PermissionError('Local pairing confirmation declined')
    device_id = onboard(state_dir, parsed['hub'], parsed['code'], transport_factory=transport_factory)
    launched = start_background(state_dir, port=port, hub_origin=parsed['hub'])
    if launched.get('already_running'):
        try:
            req = urllib.request.Request(
                f"http://127.0.0.1:{launched.get('port', port)}/v1/monitor/start",
                data=b'{}',
                method='POST',
                headers={'Origin': parsed['hub'], 'Content-Type': 'application/json'},
            )
            with urllib.request.urlopen(req, timeout=5):
                pass
        except (OSError, ValueError, urllib.error.URLError):
            pass
    return {'device_id': device_id, 'hub': parsed['hub']}


def start_background(state_dir=DEFAULT_STATE_DIR, port=DEFAULT_PORT, hub_origin=None):
    directory = private_directory(state_dir) if os.name == 'posix' else Path(state_dir)
    directory.mkdir(parents=True, exist_ok=True)
    meta = read_runtime_metadata(directory)
    if meta and is_pid_running(meta.get('pid')):
        return {'already_running': True, 'pid': meta['pid'], 'port': meta.get('port', port)}
    cmd = [sys.executable, '-m', 'connector.companion', 'serve', '--state-dir', str(directory), '--port', str(port)]
    if hub_origin:
        cmd.extend(['--hub-origin', hub_origin])
    kwargs = {'stdin': subprocess.DEVNULL, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
    if os.name == 'posix':
        kwargs['start_new_session'] = True
    else:
        kwargs['creationflags'] = getattr(subprocess, 'DETACHED_PROCESS', 0)
    proc = subprocess.Popen(cmd, **kwargs)
    return {'already_running': False, 'pid': proc.pid, 'port': port}


def stop_background(state_dir=DEFAULT_STATE_DIR):
    meta = read_runtime_metadata(state_dir)
    if not meta or not is_pid_running(meta.get('pid')):
        return {'stopped': False, 'reason': 'not_running'}
    os.kill(meta['pid'], signal.SIGTERM)
    return {'stopped': True, 'pid': meta['pid']}


def main():
    parser = argparse.ArgumentParser(description='Personal AI OS lightweight native companion.')
    parser.add_argument('command', choices=['serve', 'start', 'stop', 'status', 'uri', 'emergency-stop'])
    parser.add_argument('uri_arg', nargs='?')
    parser.add_argument('--state-dir', default=DEFAULT_STATE_DIR)
    parser.add_argument('--port', type=int, default=DEFAULT_PORT)
    parser.add_argument('--hub-origin')
    parser.add_argument('--runner-config')
    args = parser.parse_args()

    if args.command == 'status':
        report = local_status(args.state_dir, args.runner_config)
        meta = read_runtime_metadata(args.state_dir)
        report['companion_running'] = bool(meta and is_pid_running(meta.get('pid')))
        report['companion_port'] = meta.get('port') if report['companion_running'] else None
        print(json.dumps(report))
        return
    if args.command == 'start':
        print(json.dumps(start_background(args.state_dir, port=args.port, hub_origin=args.hub_origin)))
        return
    if args.command == 'stop':
        print(json.dumps(stop_background(args.state_dir)))
        return
    if args.command == 'emergency-stop':
        directory = private_directory(args.state_dir) if os.name == 'posix' else Path(args.state_dir)
        fd = os.open(directory / 'STOP', os.O_CREAT | os.O_WRONLY | os.O_NOFOLLOW, 0o600)
        os.close(fd)
        stop_background(args.state_dir)
        print(json.dumps({'emergency_stop': True}))
        return
    if args.command == 'uri':
        if not args.uri_arg:
            parser.error('uri requires a personal-ai-os:// URI argument')
        print(json.dumps(handle_uri(args.uri_arg, state_dir=args.state_dir, port=args.port)))
        return

    service = CompanionService(args.state_dir, allowed_origin=args.hub_origin, runner_config=args.runner_config)
    if Credentials(service.state_dir).exists() and not (service.state_dir / 'STOP').exists():
        service.worker.start()
    server = create_server(service, DEFAULT_HOST, args.port)
    write_runtime_metadata(service.state_dir, os.getpid(), server.server_address[1])

    def handle_sig(*_):
        service.worker.stop()
        threading.Thread(target=server.shutdown, daemon=True).start()

    signal.signal(signal.SIGINT, handle_sig)
    signal.signal(signal.SIGTERM, handle_sig)
    try:
        server.serve_forever()
    finally:
        service.worker.stop()
        server.server_close()


if __name__ == '__main__':
    main()
