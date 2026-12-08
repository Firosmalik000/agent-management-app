import os
import sys
import tempfile
import unittest
import uuid
from unittest.mock import Mock, patch
from connector.hermes import Hermes, UnknownExecution, execute_one
from connector.client import Connector, DeliveryError


class HermesTest(unittest.TestCase):
    @unittest.skipUnless(os.name == 'posix', 'POSIX capture contract')
    def test_bounded_capture_roundtrip_and_failure_paths(self):
        adapter = object.__new__(Hermes)
        adapter.launcher = sys.executable
        adapter.env = {'PATH': '/usr/bin:/bin'}
        with tempfile.TemporaryDirectory() as workspace:
            adapter.workspace = workspace
            output = adapter._run_bounded(['-c', 'import sys; sys.stdout.buffer.write(sys.stdin.buffer.read())'], b'hello')
            self.assertEqual(output, b'hello')
            for script in [
                "import sys; sys.stdout.write('x' * 140000)",
                "import sys; sys.stderr.write('x' * 140000)",
                'raise SystemExit(1)',
            ]:
                with self.subTest(script=script), self.assertRaises(UnknownExecution):
                    adapter._run_bounded(['-c', script])
            with self.assertRaises(UnknownExecution):
                adapter._run_bounded(['-c', 'import time; time.sleep(10)'], timeout=0.05)

    def test_malformed_stream_is_unknown_not_completion(self):
        adapter = object.__new__(Hermes)
        for stream in [b'not json', b'[]', b'{"type":42}', b'{"type":"tool_call"}']:
            with self.subTest(stream=stream), patch.object(adapter, '_run_bounded', side_effect=[b'[]', stream]):
                with self.assertRaises(UnknownExecution):
                    adapter.execute('Test')

    def test_real_connector_journals_before_adapter_and_recovers_offline_result(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        transport = Mock()
        transport.request.return_value = {'claim': {'task_id': task, 'attempt_id': attempt, 'objective': 'Test'}}
        with tempfile.TemporaryDirectory() as directory:
            path = os.path.join(directory, 'state.sqlite')
            client = Connector(path, transport)
            adapter = Mock()
            def respond(objective):
                self.assertEqual('Test', objective)
                self.assertEqual((attempt,), client.db.execute('SELECT attempt FROM executions').fetchone())
                # Model finishes while hub goes offline; only completion delivery may retry.
                transport.request.side_effect = DeliveryError()
                return {'text': 'Confirmed response'}
            adapter.execute.side_effect = respond
            try:
                self.assertTrue(execute_one(client, adapter))
            finally:
                client.close()
            client = Connector(path, transport)
            try:
                self.assertFalse(execute_one(client, adapter))
                client.recover_execution_result(attempt)
                self.assertEqual(1, client.db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0])
                self.assertEqual('Confirmed response', client.db.execute('SELECT result FROM executions').fetchone()[0])
                adapter.execute.assert_called_once()
            finally:
                client.close()

    def test_default_denies_execution(self):
        with self.assertRaises(PermissionError):
            Hermes('/missing', '/missing')

    def test_no_model_before_event_acknowledgment(self):
        client, adapter = Mock(), Mock()
        client.poll.return_value = {'task_id': 'task', 'attempt_id': 'attempt', 'objective': 'Test'}
        client.flush_one.return_value = False
        with self.assertRaises(DeliveryError):
            execute_one(client, adapter)
        adapter.execute.assert_not_called()

    def test_single_task_routes_result_to_durable_completion(self):
        client, adapter = Mock(), Mock()
        client.poll.return_value = {'task_id': 'task', 'attempt_id': 'attempt', 'objective': 'Test'}
        adapter.execute.return_value = {'text': 'Real result'}
        self.assertTrue(execute_one(client, adapter))
        adapter.execute.assert_called_once_with('Test')
        client.begin_execution.assert_called_once_with('task', 'attempt')
        client.save_execution_result.assert_called_once_with('attempt', 'Real result')
        client.recover_execution_result.assert_called_once_with('attempt')

    def test_unknown_execution_preserves_checkpoint_without_completion(self):
        client, adapter = Mock(), Mock()
        client.poll.return_value = {'task_id': 'task', 'attempt_id': 'attempt', 'objective': 'Test'}
        adapter.execute.side_effect = UnknownExecution()
        with self.assertRaises(UnknownExecution):
            execute_one(client, adapter)
        self.assertEqual('checkpoint', client.enqueue.call_args.args[1])
        self.assertEqual(1, client.poll.call_count)
