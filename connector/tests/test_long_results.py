import json
import tempfile
import unittest
import uuid
from pathlib import Path

from connector.client import Connector, RESULT_BYTES, RESULT_ENVELOPE_BYTES, payload_limit


class LongResultsTest(unittest.TestCase):
    def test_unicode_result_survives_restart_and_same_identity_redelivery(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        class Hub:
            def __init__(self):
                self.deliveries = []
            def request(self, method, path, payload=None):
                if path.endswith('/claim'):
                    return {'claim': {'task_id': task, 'attempt_id': attempt}}
                self.deliveries.append((path, payload))
        hub = Hub()
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'state.sqlite'
            client = Connector(path, hub)
            client.poll()
            client.begin_execution(task, attempt)
            text = '🙂漢字"\\\n' * 12000
            client.save_execution_result(attempt, text)
            with self.assertRaises(ValueError):
                client.save_execution_result(attempt, 'x' * (RESULT_BYTES + 1))
            client.close()
            client = Connector(path, hub)
            client.recover_execution_result(attempt)
            client.recover_execution_result(attempt)
            self.assertEqual(client.db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0], 1)
            self.assertTrue(client.flush_one())
            client.recover_execution_result(attempt)
            self.assertTrue(client.flush_one())
            self.assertEqual(hub.deliveries[0], hub.deliveries[1])
            self.assertTrue(hub.deliveries[0][0].endswith('/result'))
            self.assertEqual(hub.deliveries[0][1]['text'], text)
            client.close()

    def test_only_result_envelope_is_widened_and_remains_bounded(self):
        task = str(uuid.uuid4())
        self.assertEqual(payload_limit('/api/v1/device/tasks/' + task + '/result'), RESULT_ENVELOPE_BYTES)
        for operation in ('completion', 'event', 'checkpoint', 'session', 'claim'):
            self.assertEqual(payload_limit('/api/v1/device/tasks/' + task + '/' + operation), 2048)
        # The worst JSON escaping case still fits the dedicated envelope.
        raw = json.dumps({'attempt_id': str(uuid.uuid4()), 'key': str(uuid.uuid4()),
                          'status': 'succeeded', 'text': '\x01' * RESULT_BYTES}).encode()
        self.assertLessEqual(len(raw), RESULT_ENVELOPE_BYTES)
