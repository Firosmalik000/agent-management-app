import tempfile
import unittest
import uuid
from pathlib import Path
from connector.policy import ExecutionPolicy
from connector.client import Connector
from test_client import FakeTransport


class PolicyTest(unittest.TestCase):
    def test_no_remote_payload_can_enable_execution(self):
        with tempfile.TemporaryDirectory() as directory:
            policy = ExecutionPolicy(directory)
            self.assertTrue(policy.authorize('capabilities'))
            for operation in ['shell', 'hermes', 'write', 'execute']:
                with self.assertRaises(PermissionError):
                    policy.authorize(operation)
            with self.assertRaises(PermissionError):
                policy.authorize('reconcile', Path(directory).parent)

    def test_terminal_release_requires_ack_and_empty_outbox(self):
        with tempfile.TemporaryDirectory() as directory:
            transport = FakeTransport()
            client = Connector(Path(directory) / 'state.sqlite', transport)
            try:
                key = str(uuid.uuid4())
                client.db.execute('INSERT INTO claims VALUES (?,NULL,?)', (key, 'unknown'))
                client.db.commit()
                with self.assertRaises(ValueError):
                    client.release_terminal(key)
                transport.result = {'claim': {'status': 'running'}}
                with self.assertRaises(ValueError):
                    client.release_terminal(key)
                transport.result = {'claim': {'status': 'succeeded'}}
                client.release_terminal(key)
                self.assertEqual(0, client.db.execute('SELECT COUNT(*) FROM claims').fetchone()[0])
            finally:
                client.close()
