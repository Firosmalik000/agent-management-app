import tempfile
import unittest
import uuid
from pathlib import Path
from connector.client import Connector, DeliveryError, Transport


class FakeTransport:
    def __init__(self):
        self.calls = []
        self.result = {'claim': None}
        self.error = None

    def request(self, method, path, payload=None):
        self.calls.append((method, path, payload))
        if self.error:
            raise self.error
        return self.result


class ConnectorTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.path = Path(self.temp.name) / 'state.sqlite'
        self.transport = FakeTransport()
        self.client = Connector(self.path, self.transport, clock=lambda: 1000)

    def tearDown(self):
        self.client.close()
        self.temp.cleanup()

    def test_claim_is_persisted_before_network_and_not_repeated_after_failure(self):
        self.transport.error = DeliveryError()
        with self.assertRaises(DeliveryError):
            self.client.poll()
        key = self.client.db.execute('SELECT key FROM claims').fetchone()[0]
        self.client.close()
        self.client = Connector(self.path, self.transport)
        self.assertIsNone(self.client.poll())
        self.assertEqual(1, len(self.transport.calls))
        self.transport.error = None
        self.assertIsNone(self.client.reconcile(key))
        self.assertEqual('unknown', self.client.db.execute('SELECT state FROM claims').fetchone()[0])
        self.assertEqual('GET', self.transport.calls[-1][0])

    def test_outbox_survives_restart_and_conflict_blocks_fifo(self):
        task = str(uuid.uuid4())
        payload = {'attempt_id': str(uuid.uuid4()), 'event_id': str(uuid.uuid4()), 'kind': 'started'}
        self.client.enqueue(task, 'event', payload)
        self.client.close()
        self.client = Connector(self.path, self.transport, clock=lambda: 1000)
        self.transport.error = DeliveryError(409)
        self.assertFalse(self.client.flush_one())
        self.transport.error = None
        self.assertFalse(self.client.flush_one())
        self.assertEqual(1, self.client.db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0])
        self.assertEqual(payload, self.transport.calls[0][2])

    def test_successful_delivery_is_acknowledged_once(self):
        self.client.enqueue(str(uuid.uuid4()), 'completion', {
            'attempt_id': str(uuid.uuid4()), 'key': str(uuid.uuid4()), 'status': 'succeeded', 'text': 'Result'})
        self.assertTrue(self.client.flush_one())
        self.assertFalse(self.client.flush_one())

    def test_transport_rejects_insecure_or_credential_urls(self):
        for url in ['http://example.com', 'https://user:password@example.com', 'https://example.com?key=x']:
            with self.assertRaises(ValueError):
                Transport(url, 'a' * 64)
        with self.assertRaises(ValueError):
            Transport('https://example.com', 'bad')

    def test_payload_scope_and_size(self):
        with self.assertRaises(ValueError):
            self.client.enqueue(str(uuid.uuid4()), 'shell', {})
        with self.assertRaises(ValueError):
            self.client.enqueue(str(uuid.uuid4()), 'event', {'token': 'secret'})
        self.assertEqual(0o600, self.path.stat().st_mode & 0o777)


if __name__ == '__main__':
    unittest.main()
