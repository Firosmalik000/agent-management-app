"""Explicit, single-task Linux runner. No daemon, shell, discovery or unknown prompt retry."""
import json
import os
import signal
import stat
import time
import uuid
from pathlib import Path

from connector.client import DeliveryError
from connector.hermes import UnknownExecution, execute_one


def trusted_config(path):
    path = Path(path)
    if os.name != 'posix' or not path.is_absolute():
        raise PermissionError('Absolute trusted Linux configuration required')
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(fd) as source:
        info = os.fstat(source.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_uid != os.getuid() or stat.S_IMODE(info.st_mode) & 0o077:
            raise PermissionError('Runner configuration must be current-user owned mode 0600')
        raw = source.read(4097)
    if len(raw.encode()) > 4096:
        raise ValueError('Runner configuration exceeds budget')
    value = json.loads(raw)
    if set(value) != {'enabled', 'hermes_root', 'workspace'} or value['enabled'] is not True:
        raise PermissionError('Explicit trusted execution enablement required')
    for field in ('hermes_root', 'workspace'):
        if not isinstance(value[field], str) or not Path(value[field]).is_absolute():
            raise ValueError('Absolute approved installation and workspace required')
        value[field] = str(Path(value[field]).resolve(strict=True))
    return value


def recover_original(client, adapter, target, stopped=lambda: False):
    """Recover only original execution/session or committed result. Never invokes admit."""
    claim = client.db.execute("SELECT key FROM claims WHERE state != 'empty' LIMIT 1").fetchone()
    if not claim:
        return False
    snapshot = client.reconcile(claim[0])
    if not snapshot or snapshot['task_id'] != target:
        raise UnknownExecution('Missing or different original claim; manual review required')
    attempt = snapshot['attempt_id']
    if snapshot['status'] in ('succeeded', 'failed', 'interrupted'):
        # Drain exact original receipt retries, then release only after fresh server confirmation.
        for _ in range(4):
            if not client.flush_one():
                break
        if client.db.execute('SELECT 1 FROM outbox LIMIT 1').fetchone():
            raise DeliveryError()
        client.release_terminal(claim[0])
        return True
    row = client.db.execute('SELECT result FROM executions WHERE attempt=? AND task=?', (attempt, target)).fetchone()
    if not row:
        raise UnknownExecution('Admission not journaled; manual review, never resubmit')
    run = client.hermes_run(attempt)
    receipt = adapter.recover(client, attempt)
    if (stopped() or snapshot.get('cancel_requested')) and receipt.get('status') != 'terminal':
        cancellation = adapter.cancel(client, attempt)
        if cancellation['requested_acknowledged']:
            client.enqueue(target, 'event', {'attempt_id': attempt, 'event_id': str(uuid.uuid5(uuid.UUID(attempt), 'cancel_ack')), 'kind': 'cancel_acknowledged'})
        receipt = cancellation['receipt']
    # Read-only original-session reconciliation precedes expired-lease renewal.
    client.transport.request('POST', '/api/v1/device/tasks/' + target + '/lease',
                             {'attempt_id': attempt, 'session_id': run['session_id']})
    if receipt.get('status') != 'terminal':
        client.recover_stream(attempt)
        client.flush_one()  # Publish any acknowledged cancellation without claiming settlement.
        raise UnknownExecution('Original admission still running; no new inference')
    client.recover_stream(attempt)
    for _ in range(516):
        if not client.flush_one():
            break
    if client.db.execute('SELECT 1 FROM outbox LIMIT 1').fetchone():
        raise DeliveryError()  # Respect durable FIFO/backoff before adding usage/checkpoints.
    client.settle_hermes(attempt, receipt)
    client.recover_stream(attempt)
    for _ in range(516):
        if not client.flush_one():
            break
    if client.db.execute('SELECT 1 FROM outbox LIMIT 1').fetchone():
        raise DeliveryError()
    client.release_terminal(claim[0])
    return True


def work(client, adapter, target, stop_file, sleep=time.sleep):
    uuid.UUID(target)
    stopped = False

    def stop(*_):
        nonlocal stopped
        stopped = True

    def should_stop():
        return stopped or Path(stop_file).exists() or Path(stop_file).is_symlink()

    if should_stop():
        raise PermissionError('Local emergency stop is active; no task claimed')
    previous = {sig: signal.signal(sig, stop) for sig in (signal.SIGINT, signal.SIGTERM)}
    try:
        # Fixed retry budget applies to recovery/delivery, NEVER prompt admission.
        for retry in range(5):
            try:
                client.heartbeat()
                if recover_original(client, adapter, target, should_stop):
                    return True
                if should_stop():
                    raise UnknownExecution('Runner stopped; no new admission')
                execute_one(client, adapter, gateway=True, target=target, stopped=should_stop)
                if recover_original(client, adapter, target, should_stop):
                    return True
                return False
            except DeliveryError as error:
                if error.status in (400, 401, 403, 404, 409, 413, 422):
                    raise
            except UnknownExecution:
                if should_stop():
                    raise
            if retry == 4:
                raise UnknownExecution('Recovery budget exhausted; original work remains fenced')
            for _ in range(min(30 * 2 ** retry, 120)):
                if should_stop():
                    raise UnknownExecution('Runner stopped during offline recovery; no new admission')
                sleep(1)
    finally:
        for sig, handler in previous.items():
            signal.signal(sig, handler)
