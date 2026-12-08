import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock
from connector.runtime import run
from connector.status import local_status

class StatusTest(unittest.TestCase):
    def test_unenrolled_status_never_creates_state_or_network(self):
        with tempfile.TemporaryDirectory() as directory:
            path=Path(directory)/'missing'
            report=local_status(path)
            self.assertFalse(report['credential_present']); self.assertEqual(report['provider'],'unknown')
            self.assertFalse(path.exists())
    def test_stop_file_prevents_monitor_network_or_claim(self):
        with tempfile.TemporaryDirectory() as directory:
            stop=Path(directory)/'STOP';stop.touch();client=Mock()
            run(client,once=True,stop_file=stop)
            client.heartbeat.assert_not_called();client.poll.assert_not_called()

    def test_monitor_runs_in_separate_process_and_stops_without_development_session(self):
        """Real subprocess/lifecycle; TEST DOUBLE hub, no network/provider/task claims."""
        import os
        import subprocess
        import sys
        from connector.runtime import Credentials
        if os.name != 'posix':
            self.skipTest('POSIX process lock')
        with tempfile.TemporaryDirectory() as directory:
            Credentials(directory).save({'hub':'https://test.invalid','token':'a'*64,'device_id':'test-double'})
            script = '''
from unittest.mock import patch
from connector.runtime import main

def fake_request(method,path,payload=None):
    if path.endswith('/heartbeat'):
        print('TEST_DOUBLE_MONITOR_READY',flush=True)
    return {}

with patch('connector.runtime.Transport') as transport:
    transport.return_value.request.side_effect=fake_request
    main()
'''
            env={'PATH':os.environ.get('PATH','/usr/bin:/bin'),'HOME':directory}
            process=subprocess.Popen([sys.executable,'-c',script,'run','--state-dir',directory],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,env=env)
            try:
                import select
                self.assertTrue(select.select([process.stdout],[],[],10)[0])
                self.assertEqual(process.stdout.readline().strip(),'TEST_DOUBLE_MONITOR_READY')
                self.assertEqual(local_status(directory)['connector'],'process_active')
                stop=subprocess.run([sys.executable,'-m','connector.runtime','stop','--state-dir',directory],capture_output=True,text=True,env=env,timeout=10)
                self.assertEqual(stop.returncode,0)
                process.wait(timeout=10)
                self.assertEqual(process.returncode,0)
                self.assertEqual(local_status(directory)['connector'],'stopped')
            finally:
                if process.poll() is None:
                    process.terminate();process.wait(timeout=10)
                process.stdout.close();process.stderr.close()
