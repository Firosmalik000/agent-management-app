import tempfile
import unittest
from unittest.mock import Mock
from connector.hermes import Hermes, UnknownExecution, execute_one
from connector.client import DeliveryError


class HermesTest(unittest.TestCase):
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
        self.assertEqual('completion', client.enqueue.call_args.args[1])

    def test_unknown_execution_preserves_checkpoint_without_completion(self):
        client, adapter = Mock(), Mock()
        client.poll.return_value = {'task_id': 'task', 'attempt_id': 'attempt', 'objective': 'Test'}
        adapter.execute.side_effect = UnknownExecution()
        with self.assertRaises(UnknownExecution):
            execute_one(client, adapter)
        self.assertEqual('checkpoint', client.enqueue.call_args.args[1])
        self.assertEqual(1, client.poll.call_count)
