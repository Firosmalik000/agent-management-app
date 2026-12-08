"""Deterministic Hermes event doubles; no inference."""
import tempfile, uuid, unittest
from pathlib import Path
from unittest.mock import Mock
from connector.client import Connector

class StreamTest(unittest.TestCase):
    def test_original_cursor_deltas_are_durable_and_replay_is_idempotent(self):
        with tempfile.TemporaryDirectory() as directory:
            hub=Mock(); task,attempt=str(uuid.uuid4()),str(uuid.uuid4())
            hub.request.return_value={'claim':{'task_id':task,'attempt_id':attempt}}
            client=Connector(Path(directory)/'state.sqlite',hub)
            client.poll(); client.begin_execution(task,attempt); client.prepare_hermes(attempt)
            client.record_hermes_session(attempt,'local-test'); client.mark_hermes_submission(attempt)
            client.record_hermes_admission(attempt,'admission',1)
            client.begin_stream(attempt,{'replay_epoch':'epoch','last_sequence':0})
            replay={'replay_epoch':'epoch','events':[{'seq':1,'session_id':'local-test','admission_id':'admission','type':'message.delta','payload':{'text':'TEST DOUBLE 🙂'}}]}
            client.sync_stream(attempt,replay)
            self.assertEqual(client.stream_cursor(attempt)['last_sequence'],1)
            client.close(); client=Connector(Path(directory)/'state.sqlite',hub)
            client.recover_stream(attempt)
            self.assertEqual(client.db.execute('select count(*) from outbox').fetchone()[0],1)
            client.sync_stream(attempt,{'snapshot_required':True})
            self.assertIsNone(client.stream_cursor(attempt))
            client.close()
