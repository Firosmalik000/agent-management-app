"""Read-only local status. No provider, gateway, credential scan or task admission."""
import json
import os
import sqlite3
from pathlib import Path


def local_status(directory, runner_config=None):
    path = Path(directory)
    report = {'credential_present': False, 'enrollment_validity': 'not_checked', 'connector': 'stopped', 'execution_permission': 'disabled',
              'hermes': 'not_checked', 'provider': 'unknown', 'emergency_stop': (path / 'STOP').exists(),
              'unresolved_claims': None, 'pending_deliveries': None}
    from connector.runtime import Credentials
    if path.exists():
        report['credential_present'] = Credentials(path).exists()
    lock = path / 'execution.lock'
    if os.name == 'posix' and lock.exists():
        import fcntl
        fd = os.open(lock, os.O_RDONLY | os.O_NOFOLLOW)
        try:
            try:
                fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                report['connector'] = 'process_active'
        finally:
            os.close(fd)
    if runner_config:
        from connector.runner import trusted_config
        try:
            config = trusted_config(runner_config)
            report['execution_permission'] = 'locally_enabled' if not report['emergency_stop'] else 'stopped'
            report['hermes'] = 'launcher_present_not_probed' if (Path(config['hermes_root']) / 'source/.hermes/bin/hermes').is_file() else 'launcher_missing'
        except (ValueError, OSError, PermissionError):
            report['execution_permission'] = 'disabled_or_invalid_config'
    journal = path / 'state.sqlite'
    if journal.exists() and not journal.is_symlink():
        with sqlite3.connect(journal.resolve().as_uri() + '?mode=ro', uri=True) as db:
            report['unresolved_claims'] = db.execute("SELECT COUNT(*) FROM claims WHERE state != 'empty'").fetchone()[0]
            if db.execute("SELECT 1 FROM sqlite_master WHERE type='table' AND name='execution_diagnostics'").fetchone():
                diagnostic = db.execute('SELECT details FROM execution_diagnostics ORDER BY rowid DESC LIMIT 1').fetchone()
                if diagnostic:
                    report['provider'] = json.loads(diagnostic[0])['classification']
            report['pending_deliveries'] = db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0]
    return report
