"""Local monitoring runtime; no execution, task admission, provider discovery or shell."""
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


def capabilities():
    # Observations only; no account files, home scans or external executable invocations.
    return {'protocol': 1, 'os': platform.system(), 'architecture': platform.machine(),
            'python': platform.python_version(), 'execution_enabled': False,
            'capabilities': ['heartbeat', 'durable_outbox', 'reconciliation'],
            'credential_backend': 'posix-private-file' if os.name == 'posix' else 'windows-credential-manager'}


def tick(client):
    client.heartbeat()
    client.transport.request('POST', '/api/v1/device/capabilities', {'report': capabilities()})
    client.flush_one()
    for (key,) in client.db.execute("SELECT key FROM claims WHERE state != 'empty' LIMIT 1").fetchall():
        client.reconcile(key)
    # No poll(): an execution-disabled runtime must not consume pending hub tasks.


def run(client, once=False, sleep=time.sleep):
    stopped = False

    def stop(*_):
        nonlocal stopped
        stopped = True

    previous = {sig: signal.signal(sig, stop) for sig in (signal.SIGINT, signal.SIGTERM)}
    delay = 60
    try:
        while not stopped:
            try:
                tick(client)
                delay = 60
            except DeliveryError as error:
                if error.status in (401, 403):
                    raise
                delay = min(delay * 2, 900)
            if once:
                return
            # Short interruptible intervals; no busy loop or unbounded immediate retries.
            for _ in range(delay):
                if stopped:
                    break
                sleep(1)
    finally:
        for sig, handler in previous.items():
            signal.signal(sig, handler)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=['onboard', 'capabilities', 'run'])
    parser.add_argument('--state-dir', default=str(Path.home() / '.local/share/personal-ai-os-connector'))
    parser.add_argument('--hub')
    parser.add_argument('--once', action='store_true')
    args = parser.parse_args()
    try:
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
            run(client, args.once)
        finally:
            client.close()
    except (DeliveryError, ValueError, OSError, KeyError):
        parser.exit(1, 'Connector stopped safely; check connectivity, enrollment and local permissions. No automatic re-enrollment.\n')


if __name__ == '__main__':
    main()
