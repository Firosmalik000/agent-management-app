"""Monitoring by default; explicit single-task execution requires trusted local opt-in."""
import argparse
import getpass
import json
import os
import platform
import signal
import stat
import time
from pathlib import Path

from connector.client import Connector, DeliveryError, Transport


def private_directory(path):
    path = Path(path)
    if os.name != 'posix':
        raise ValueError('Protected file storage requires POSIX; Windows credential backend pending')
    if path.is_symlink():
        raise ValueError('Symlink state directory refused')
    path.mkdir(mode=0o700, parents=True, exist_ok=True)
    info = path.stat()
    if info.st_uid != os.getuid() or stat.S_IMODE(info.st_mode) & 0o077:
        raise ValueError('State directory must be owned by current user with mode 0700')
    return path


class PosixCredentials:
    def __init__(self, directory):
        self.directory = private_directory(directory)
        self.path = self.directory / 'device.json'

    def exists(self):
        return self.path.exists() or self.path.is_symlink()

    def save(self, value):
        # Exclusive creation refuses credential replacement/symlinks; never overwrite a login.
        fd = os.open(self.path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
        with os.fdopen(fd, 'w') as target:
            json.dump(value, target)
            target.flush()
            os.fsync(target.fileno())

    def load(self):
        fd = os.open(self.path, os.O_RDONLY | os.O_NOFOLLOW)
        with os.fdopen(fd) as source:
            info = os.fstat(source.fileno())
            if not stat.S_ISREG(info.st_mode) or info.st_uid != os.getuid() or stat.S_IMODE(info.st_mode) & 0o077:
                raise ValueError('Unsafe credential permissions')
            value = json.loads(source.read(4097))
        Transport(value['hub'], value['token'])  # Validate URL/token without a network request.
        return value


def Credentials(directory):
    if os.name == 'nt':
        from connector.windows_credentials import WindowsCredentials
        return WindowsCredentials(directory)
    return PosixCredentials(directory)


def onboard(directory, hub, code, transport_factory=Transport):
    store = Credentials(directory)
    if store.exists():
        raise ValueError('Already enrolled; credential replacement requires explicit recovery')
    if len(code) != 32 or any(c not in '0123456789abcdef' for c in code):
        raise ValueError('Invalid pairing code')
    # Public exchange accepts no bearer auth; Transport omits header for its empty token.
    transport = transport_factory(hub, '')
    result = transport.request('POST', '/api/v1/device/exchange', {'code': code})
    Transport(hub, result['token'])
    store.save({'hub': hub, 'token': result['token'], 'device_id': result['id']})
    return result['id']


def capabilities(runtime=None):
    # Observations only; no account files, home scans or external executable invocations.
    report = {'protocol': 1, 'os': platform.system(), 'architecture': platform.machine(),
            'python': platform.python_version(), 'execution_enabled': False,
            'capabilities': ['heartbeat', 'durable_outbox', 'reconciliation'],
            'credential_backend': 'posix-private-file' if os.name == 'posix' else 'windows-credential-manager'}
    report['runtime'] = runtime or {'mode': 'monitoring', 'execution_permission': 'disabled', 'hermes': 'not_checked', 'provider': 'unknown'}
    return report


def tick(client, runtime=None):
    client.heartbeat()
    observation = dict(runtime or {'mode': 'monitoring', 'execution_permission': 'disabled', 'hermes': 'not_checked', 'provider': 'unknown'})
    provider = client.provider_observation()
    observation['provider'] = provider if isinstance(provider, str) else 'unknown'
    client.transport.request('POST', '/api/v1/device/capabilities', {'report': capabilities(observation)})
    client.flush_one()
    for (key,) in client.db.execute("SELECT key FROM claims WHERE state != 'empty' LIMIT 1").fetchall():
        client.reconcile(key)
    # No poll(): an execution-disabled runtime must not consume pending hub tasks.


def run(client, once=False, sleep=time.sleep, stop_file=None, runtime=None):
    stopped = False

    def stop(*_):
        nonlocal stopped
        stopped = True

    previous = {sig: signal.signal(sig, stop) for sig in (signal.SIGINT, signal.SIGTERM)}
    delay = 60
    try:
        while not stopped and not (stop_file and Path(stop_file).exists()):
            try:
                tick(client, runtime)
                delay = 60
            except DeliveryError as error:
                if error.status in (401, 403):
                    raise
                delay = min(delay * 2, 900)
            if once:
                return
            # Short interruptible intervals; no busy loop or unbounded immediate retries.
            for _ in range(delay):
                if stopped or (stop_file and Path(stop_file).exists()):
                    break
                sleep(1)
    finally:
        for sig, handler in previous.items():
            signal.signal(sig, handler)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=['onboard', 'capabilities', 'run', 'execute', 'recover', 'cancel', 'release', 'work', 'status', 'stop'])
    parser.add_argument('--state-dir', default=str(Path.home() / '.local/share/personal-ai-os-connector'))
    parser.add_argument('--hub')
    parser.add_argument('--runner-config')
    parser.add_argument('--once', action='store_true')
    parser.add_argument('--enable-hermes', action='store_true')
    parser.add_argument('--hermes-root')
    parser.add_argument('--workspace')
    parser.add_argument('--attempt')
    parser.add_argument('--task-id')
    parser.add_argument('--claim-key')
    args = parser.parse_args()
    if args.command in ('execute', 'recover', 'cancel') and (not args.enable_hermes or not args.hermes_root or not args.workspace):
        parser.error('Explicit --enable-hermes, --hermes-root and --workspace required')
    if args.command == 'work' and (not args.enable_hermes or not args.runner_config or not args.task_id):
        parser.error('work requires --enable-hermes, --runner-config and explicit --task-id')
    if args.command == 'release' and not args.claim_key:
        parser.error('--claim-key required for explicit terminal release')
    if args.command == 'execute' and not args.task_id:
        parser.error('--task-id required; never execute unrelated pending work')
    if args.command in ('recover', 'cancel') and not args.attempt:
        parser.error('--attempt required; never discover latest or resubmit')
    try:
        if args.command == 'status':
            from connector.status import local_status
            print(json.dumps(local_status(args.state_dir, args.runner_config)))
            return
        if args.command == 'stop':
            directory = private_directory(args.state_dir)
            fd = os.open(directory / 'STOP', os.O_CREAT | os.O_WRONLY | os.O_NOFOLLOW, 0o600)
            os.close(fd)
            print('Local STOP set. Monitor exits; active inference still requires acknowledged cancellation and reconciliation.')
            return
        if args.command == 'capabilities':
            print(json.dumps(capabilities()))
            return
        if args.command == 'onboard':
            if not args.hub:
                parser.error('--hub is required')
            onboard(args.state_dir, args.hub, getpass.getpass('Single-use pairing code: '))
            print('Device enrolled; credential saved locally.')
            return
        value = Credentials(args.state_dir).load()
        client = Connector(Path(args.state_dir) / 'state.sqlite', Transport(value['hub'], value['token']))
        try:
            if args.command == 'run' and os.name != 'posix':
                run(client, args.once, stop_file=Path(args.state_dir) / 'STOP')
                return
            from connector.hermes import Hermes, UnknownExecution, execute_one
            if os.name != 'posix':
                raise PermissionError('Linux execution validation only')
            import fcntl
            private_directory(args.state_dir)
            lock_fd = os.open(Path(args.state_dir) / 'execution.lock', os.O_WRONLY | os.O_CREAT | os.O_NOFOLLOW, 0o600)
            with os.fdopen(lock_fd, 'a') as lock:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
                if args.command == 'run':
                    from connector.status import local_status
                    observed = local_status(args.state_dir, args.runner_config)
                    runtime = {'mode': 'monitoring', 'execution_permission': 'disabled', 'hermes': observed['hermes'], 'provider': observed['provider']}
                    run(client, args.once, stop_file=Path(args.state_dir) / 'STOP', runtime=runtime)
                    return
                if args.command == 'release':
                    client.release_terminal(args.claim_key)
                    print('Server-confirmed terminal claim released locally.')
                    return
                if args.command == 'work':
                    from connector.runner import trusted_config, work
                    config = trusted_config(args.runner_config)
                    adapter = Hermes(config['hermes_root'], config['workspace'], enabled=True)
                    from connector.status import local_status
                    def report_work():
                        observed = local_status(args.state_dir, args.runner_config)
                        runtime = {'mode': 'explicit_task', 'execution_permission': 'explicit_task_only', 'hermes': observed['hermes'], 'provider': observed['provider']}
                        client.transport.request('POST', '/api/v1/device/capabilities', {'report': capabilities(runtime)})
                    try:
                        report_work()
                        completed = work(client, adapter, args.task_id, Path(args.state_dir) / 'STOP')
                        report_work()
                        print('Original task synchronized and released.' if completed else 'Target task unavailable; no inference started.')
                    except UnknownExecution:
                        parser.exit(1, 'Original execution unresolved; never resubmit. Inspect original session or use recover/cancel.\n')
                    return
                adapter = Hermes(args.hermes_root, args.workspace, enabled=args.enable_hermes)
                try:
                    if args.command == 'execute':
                        execute_one(client, adapter, gateway=True, target=args.task_id)
                    elif args.command == 'recover':
                        receipt = adapter.recover(client, args.attempt)
                        if receipt.get('status') != 'terminal':
                            raise UnknownExecution('Original admission unresolved')
                        client.settle_hermes(args.attempt, receipt)
                    else:
                        result = adapter.cancel(client, args.attempt)
                        print(json.dumps({'requested_acknowledged': result['requested_acknowledged'], 'cancelled': result['cancelled']}))
                except UnknownExecution:
                    parser.exit(1, 'Original execution unresolved; use read-only recover, never resubmit.\n')
        finally:
            client.close()
    except (DeliveryError, ValueError, OSError, KeyError):
        parser.exit(1, 'Connector stopped safely; check connectivity, enrollment and local permissions. No automatic re-enrollment.\n')


if __name__ == '__main__':
    main()
