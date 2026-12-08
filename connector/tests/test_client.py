import sqlite3
import threading
from concurrent.futures import ThreadPoolExecutor
import json
from unittest.mock import Mock, MagicMock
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

    def test_runtime_usage_preserves_actual_zero_and_unavailable_values(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        self.transport.result = {'claim': {'task_id': task, 'attempt_id': attempt, 'checkpoint': None}}
        self.client.poll()
        self.client.begin_execution(task, attempt)
        usage = self.client.save_hermes_outcome(attempt, {'status': 'terminal', 'outcome': 'completed',
            'usage': {'input_tokens': 0, 'output_tokens': 11, 'total_tokens': 11}})
        self.assertEqual(0, usage['input_tokens'])
        self.assertEqual(11, usage['output_tokens'])
        self.assertIsNone(usage['cache_read_tokens'])
        self.assertIsNone(usage['subscription_quota'])
        self.client.sync_hermes_usage(attempt)
        payload = json.loads(self.client.db.execute('SELECT payload FROM outbox').fetchone()[0])
        self.assertIn('"input_tokens":0', payload['text'])
        self.assertIn('"subscription_quota":null', payload['text'])
        self.assertLessEqual(len(json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode()), 2048)

    def test_rate_limited_terminal_receipt_preserves_original_identity_and_safe_diagnostics(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        self.transport.result = {'claim': {'task_id': task, 'attempt_id': attempt, 'checkpoint': None}}
        self.client.poll(); self.client.begin_execution(task, attempt)
        original_key = self.client.db.execute('SELECT completion_key FROM executions').fetchone()[0]
        receipt = {'status': 'terminal', 'outcome': 'failed', 'result': {
            'failure_reason': 'auth_permanent', 'error': 'HTTP 429 bearer SECRET', 'api_calls': 0}}
        self.client.settle_hermes(attempt, receipt)
        saved = self.client.db.execute('SELECT result,completion_key FROM executions').fetchone()
        self.assertIn('temporarily rate-limited', saved[0])
        self.assertEqual(saved[1], original_key)
        details = json.loads(self.client.db.execute('SELECT details FROM execution_diagnostics').fetchone()[0])
        self.assertEqual(details['upstream_reason'], 'auth_permanent')
        self.assertEqual(details['api_calls'], 0)
        self.assertEqual(self.client.provider_observation(), 'rate_limited')
        self.assertNotIn('SECRET', json.dumps(self.transport.calls))
        self.client.settle_hermes(attempt, receipt)
        self.assertEqual(saved, self.client.db.execute('SELECT result,completion_key FROM executions').fetchone())

    def test_concurrent_result_writers_cannot_overwrite_first_commit(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        self.transport.result = {'claim': {'task_id': task, 'attempt_id': attempt}}
        self.client.poll()
        self.client.begin_execution(task, attempt)
        barrier = threading.Barrier(2)
        def write(text):
            client = Connector(self.path, self.transport)
            try:
                barrier.wait(timeout=5)
                try:
                    client.save_execution_result(attempt, text)
                    return text
                except ValueError:
                    return None
            finally:
                client.close()
        with ThreadPoolExecutor(max_workers=2) as pool:
            results = list(pool.map(write, ['first', 'second']))
        winners = [value for value in results if value is not None]
        self.assertEqual(1, len(winners))
        self.assertEqual(winners[0], self.client.db.execute('SELECT result FROM executions').fetchone()[0])
        self.client.save_execution_result(attempt, winners[0])
        with self.assertRaises(ValueError):
            self.client.save_execution_result(str(uuid.uuid4()), 'missing')

    def test_unicode_completion_uses_same_utf8_wire_budget(self):
        transport = Transport('https://hub.test', 'a' * 64)
        response = Mock()
        response.read.return_value = b''
        transport.opener = MagicMock()
        transport.opener.open.return_value.__enter__.return_value = response
        for text in ['界' * 333, '🙂' * 250]:
            task = str(uuid.uuid4())
            payload = {'attempt_id': str(uuid.uuid4()), 'key': str(uuid.uuid4()),
                       'status': 'succeeded', 'text': text}
            self.client.enqueue(task, 'completion', payload)
            raw = self.client.db.execute('SELECT payload FROM outbox ORDER BY id DESC LIMIT 1').fetchone()[0]
            transport.request('POST', '/api/v1/device/tasks/' + task + '/completion', payload)
            request = transport.opener.open.call_args.args[0]
            self.assertEqual(raw.encode('utf-8'), request.data)
            self.assertLessEqual(len(request.data), 2048)
            self.assertEqual(payload, json.loads(request.data))
        payload['text'] = '\x01' * 1000
        with self.assertRaises(ValueError):
            self.client.enqueue(task, 'completion', payload)
        with self.assertRaises(ValueError):
            transport.request('POST', '/api/v1/device/tasks/' + task + '/completion', payload)

    def test_saved_result_recovers_after_restart_with_same_completion_identity(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        self.transport.result = {'claim': {'task_id': task, 'attempt_id': attempt, 'objective': 'Test'}}
        self.client.poll()
        self.client.begin_execution(task, attempt)
        self.client.save_execution_result(attempt, 'Confirmed response')
        original_key = self.client.db.execute('SELECT completion_key FROM executions').fetchone()[0]
        # Simulate process loss after result commit but before completion enqueue.
        self.client.close()
        self.client = Connector(self.path, self.transport)
        self.assertIsNone(self.client.poll())
        self.client.recover_execution_result(attempt)
        self.client.recover_execution_result(attempt)
        self.assertEqual(1, self.client.db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0])
        self.assertTrue(self.client.flush_one())
        self.assertEqual(original_key, self.transport.calls[-1][2]['key'])
        self.assertEqual('Confirmed response', self.transport.calls[-1][2]['text'])
        # Lost acknowledgment/recovery resends exactly the original completion, not a model call.
        self.client.recover_execution_result(attempt)
        self.assertTrue(self.client.flush_one())
        self.assertEqual(original_key, self.transport.calls[-1][2]['key'])
        with self.assertRaises(ValueError):
            self.client.save_execution_result(attempt, 'Changed response')

    def test_unacknowledged_started_event_blocks_execution_fence(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        self.transport.result = {'claim': {'task_id': task, 'attempt_id': attempt, 'objective': 'Test'}}
        self.client.poll()
        self.client.enqueue(task, 'event', {'attempt_id': attempt, 'event_id': str(uuid.uuid4()), 'kind': 'started'})
        with self.assertRaises(ValueError):
            self.client.begin_execution(task, attempt)
        self.assertEqual(0, self.client.db.execute('SELECT COUNT(*) FROM executions').fetchone()[0])

    def test_unknown_execution_stays_fenced_after_restart(self):
        task, attempt = str(uuid.uuid4()), str(uuid.uuid4())
        with self.assertRaises(ValueError):
            self.client.begin_execution(task, attempt)
        self.transport.result = {'claim': {'task_id': task, 'attempt_id': attempt, 'objective': 'Test'}}
        self.client.poll()
        self.client.begin_execution(task, attempt)
        self.client.close()
        self.client = Connector(self.path, self.transport)
        with self.assertRaises(ValueError):
            self.client.recover_execution_result(attempt)
        with self.assertRaises(sqlite3.IntegrityError):
            self.client.begin_execution(task, attempt)
        self.assertIsNone(self.client.poll())
        self.assertEqual(0, self.client.db.execute('SELECT COUNT(*) FROM outbox').fetchone()[0])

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
