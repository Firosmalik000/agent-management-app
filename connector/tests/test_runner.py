import json
import os
import tempfile
import unittest
import uuid
from pathlib import Path
from unittest.mock import Mock, patch

from connector.client import Connector, DeliveryError
from connector.hermes import UnknownExecution
from connector.runner import recover_original, trusted_config, work


@unittest.skipUnless(os.name == 'posix', 'Linux runner')
class RunnerTest(unittest.TestCase):
    def test_trusted_configuration_is_private_explicit_and_bounded(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'runner.json'
            data = {'enabled': True, 'hermes_root': directory, 'workspace': directory}
            path.write_text(json.dumps(data))
            path.chmod(0o600)
            self.assertEqual(trusted_config(path), data)
            path.chmod(0o644)
            with self.assertRaises(PermissionError):
                trusted_config(path)
            path.chmod(0o600)
            path.write_text(json.dumps({**data, 'enabled': False}))
            with self.assertRaises(PermissionError):
                trusted_config(path)
            path.unlink()
            path.symlink_to('/dev/null')
            with self.assertRaises(OSError):
                trusted_config(path)

    def test_stop_file_never_claims_or_invokes_adapter(self):
        with tempfile.TemporaryDirectory() as directory:
            stop = Path(directory) / 'STOP'
            stop.touch()
            client, adapter = Mock(), Mock()
            with self.assertRaises(PermissionError):
                work(client, adapter, str(uuid.uuid4()), stop)
            client.poll.assert_not_called()
            adapter.admit.assert_not_called()

    def test_lost_claim_or_missing_journal_never_admits_again(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        hub, adapter = Mock(), Mock()
        hub.request.return_value = {'claim': {'task_id': task, 'attempt_id': attempt, 'status': 'running'}}
        with tempfile.TemporaryDirectory() as directory:
            client = Connector(Path(directory) / 'state.sqlite', hub)
            client.poll(task)
            with patch('connector.runner.execute_one') as execute:
                with self.assertRaises(UnknownExecution):
                    work(client, adapter, task, Path(directory) / 'STOP', sleep=lambda _: None)
                execute.assert_not_called()
            adapter.admit.assert_not_called()
            self.assertEqual(1, client.db.execute('SELECT COUNT(*) FROM claims').fetchone()[0])
            client.close()

    def test_expired_original_reconciles_renews_and_settles_without_admission(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        terminal = False
        calls = []
        def request(method, path, payload=None):
            nonlocal terminal
            calls.append(path)
            if path.endswith('/claim') or '/claims/' in path:
                return {'claim': {'task_id': task, 'attempt_id': attempt,
                                  'status': 'succeeded' if terminal else 'running', 'lease_valid': False, 'checkpoint': None}}
            if path.endswith('/completion'):
                terminal = True
        hub = Mock()
        hub.request.side_effect = request
        adapter = Mock()
        adapter.recover.return_value = {'status': 'terminal', 'outcome': 'completed', 'result': {'final_response': 'Original answer'}}
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'state.sqlite'
            client = Connector(path, hub)
            client.poll(task)
            client.begin_execution(task, attempt)
            client.prepare_hermes(attempt)
            client.record_hermes_session(attempt, 'local-original')
            client.mark_hermes_submission(attempt)
            client.record_hermes_admission(attempt, 'admission', 1)
            client.close()
            client = Connector(path, hub)
            self.assertTrue(recover_original(client, adapter, task))
            adapter.recover.assert_called_once_with(client, attempt)
            adapter.admit.assert_not_called()
            self.assertIn('/api/v1/device/tasks/' + task + '/lease', calls)
            self.assertEqual(0, client.db.execute('SELECT COUNT(*) FROM claims').fetchone()[0])
            self.assertEqual('Original answer', client.db.execute('SELECT result FROM executions').fetchone()[0])
            client.close()

    def test_offline_retry_budget_does_not_start_inference(self):
        client, adapter = Mock(), Mock()
        client.heartbeat.side_effect = DeliveryError()
        with tempfile.TemporaryDirectory() as directory, patch('connector.runner.execute_one') as execute:
            with self.assertRaises(UnknownExecution):
                work(client, adapter, str(uuid.uuid4()), Path(directory) / 'STOP', sleep=lambda _: None)
            self.assertEqual(5, client.heartbeat.call_count)
            execute.assert_not_called()

    def test_stop_during_active_execution_requests_cancel_but_requires_terminal_receipt(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        client, adapter = Mock(), Mock()
        client.db.execute.return_value.fetchone.side_effect = [('claim',), ('saved-or-null',)]
        client.reconcile.return_value = {'task_id': task, 'attempt_id': attempt, 'status': 'running'}
        client.hermes_run.return_value = {'session_id': 'local-original'}
        adapter.recover.return_value = {'status': 'started'}
        adapter.cancel.return_value = {'requested_acknowledged': True, 'receipt': {'status': 'started'}}
        with self.assertRaises(UnknownExecution):
            recover_original(client, adapter, task, stopped=lambda: True)
        adapter.cancel.assert_called_once_with(client, attempt)
        client.settle_hermes.assert_not_called()
        client.release_terminal.assert_not_called()

    def test_revoked_device_is_not_retried(self):
        client, adapter = Mock(), Mock()
        client.heartbeat.side_effect = DeliveryError(401)
        with tempfile.TemporaryDirectory() as directory:
            with self.assertRaises(DeliveryError):
                work(client, adapter, str(uuid.uuid4()), Path(directory) / 'STOP', sleep=lambda _: None)
            self.assertEqual(1, client.heartbeat.call_count)
