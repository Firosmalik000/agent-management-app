import http.client
import json
import os
import tempfile
import threading
import unittest
from pathlib import Path
from unittest.mock import patch

from connector.companion import CompanionService, create_server, parse_companion_uri
from connector.installer import install_linux, render_windows_cmd, uninstall_linux


class FakeTransport:
    def __init__(self, hub, token=''):
        self.hub = hub
        self.token = token

    def request(self, method, path, payload=None):
        if method == 'POST' and path == '/api/v1/device/exchange':
            return {'id': 'device-uuid-1', 'token': 'a' * 64}
        if method == 'POST' and path == '/api/v1/device/heartbeat':
            return {'device_id': 'device-uuid-1'}
        if method == 'POST' and path == '/api/v1/device/capabilities':
            return {'received_at': '2026-12-08T12:00:00Z'}
        return {}


class CompanionTest(unittest.TestCase):
    def test_uri_parser_accepts_short_lived_pairing_and_rejects_credentials_or_commands(self):
        code = '0123456789abcdef0123456789abcdef'
        parsed = parse_companion_uri(f'personal-ai-os://pair?hub=https://agent-management-app.test&code={code}')
        self.assertEqual(parsed, {'action': 'pair', 'hub': 'https://agent-management-app.test', 'code': code})

        for bad in [
            f'http://pair?hub=https://agent-management-app.test&code={code}',
            f'personal-ai-os://pair?hub=http://agent-management-app.test&code={code}',
            f'personal-ai-os://pair?hub=https://agent-management-app.test&code={code}&token=secret',
            f'personal-ai-os://pair?hub=https://agent-management-app.test&code={code}&command=rm',
            'personal-ai-os://pair?hub=https://agent-management-app.test&code=short',
            f'personal-ai-os://exec?hub=https://agent-management-app.test&code={code}',
        ]:
            with self.assertRaises(ValueError):
                parse_companion_uri(bad)

    def test_loopback_bridge_validates_origin_requires_confirmation_and_supports_stop(self):
        with tempfile.TemporaryDirectory() as tmp:
            state = Path(tmp) / 'state'
            confirmed = []
            service = CompanionService(
                state,
                allowed_origin='https://agent-management-app.test',
                confirm_fn=lambda hub, code: confirmed.append((hub, code)) or True,
                transport_factory=FakeTransport,
            )
            server = create_server(service, port=0)
            port = server.server_address[1]
            thread = threading.Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                # Rejects untrusted origin
                conn = http.client.HTTPConnection('127.0.0.1', port)
                conn.request('GET', '/v1/health', headers={'Origin': 'https://evil.example'})
                self.assertEqual(conn.getresponse().status, 403)
                conn.close()

                # Allows trusted hub origin and hides credentials
                conn = http.client.HTTPConnection('127.0.0.1', port)
                conn.request('GET', '/v1/health', headers={'Origin': 'https://agent-management-app.test'})
                resp = conn.getresponse()
                self.assertEqual(resp.status, 200)
                body = json.loads(resp.read().decode())
                self.assertEqual(body['companion'], 'running')
                self.assertFalse(body['enrolled'])
                self.assertNotIn('token', body)
                conn.close()

                # Pairing requires matching hub origin and local confirmation
                code = 'abcdef0123456789abcdef0123456789'
                conn = http.client.HTTPConnection('127.0.0.1', port)
                conn.request(
                    'POST',
                    '/v1/pair',
                    body=json.dumps({'hub': 'https://agent-management-app.test', 'code': code}),
                    headers={'Origin': 'https://agent-management-app.test', 'Content-Type': 'application/json'},
                )
                pair_resp = conn.getresponse()
                self.assertEqual(pair_resp.status, 201)
                pair_data = json.loads(pair_resp.read().decode())
                self.assertEqual(pair_data['device_id'], 'device-uuid-1')
                self.assertEqual(confirmed, [('https://agent-management-app.test', code)])
                conn.close()

                # Emergency stop creates STOP and halts monitor
                conn = http.client.HTTPConnection('127.0.0.1', port)
                conn.request('POST', '/v1/emergency-stop', body=b'{}', headers={'Origin': 'https://agent-management-app.test'})
                stop_resp = conn.getresponse()
                self.assertEqual(stop_resp.status, 200)
                self.assertTrue((state / 'STOP').exists())
                conn.close()

                # Cannot start monitor while STOP is active
                conn = http.client.HTTPConnection('127.0.0.1', port)
                conn.request('POST', '/v1/monitor/start', body=b'{}', headers={'Origin': 'https://agent-management-app.test'})
                blocked_resp = conn.getresponse()
                self.assertEqual(blocked_resp.status, 403)
                conn.close()
            finally:
                service.worker.stop()
                server.shutdown()
                server.server_close()

    def test_pairing_declined_locally_does_not_enroll(self):
        with tempfile.TemporaryDirectory() as tmp:
            state = Path(tmp) / 'state'
            service = CompanionService(
                state,
                allowed_origin='https://agent-management-app.test',
                confirm_fn=lambda hub, code: False,
                transport_factory=FakeTransport,
            )
            with self.assertRaises(PermissionError):
                service.pair('https://agent-management-app.test', '0123456789abcdef0123456789abcdef')
            self.assertFalse((state / 'device.json').exists())

    @unittest.skipUnless(os.name == 'posix', 'Linux installer test requires POSIX')
    def test_linux_installer_and_windows_cmd_generation(self):
        with tempfile.TemporaryDirectory() as tmp:
            home = Path(tmp) / 'home'
            with patch('connector.installer.shutil.which', return_value=None):
                paths = install_linux('/repo', home=home, python_bin='/usr/bin/python3', autostart=True, register_desktop=False)
            self.assertTrue(Path(paths['launcher']).exists())
            self.assertTrue(Path(paths['desktop']).exists())
            self.assertTrue(Path(paths['systemd_unit']).exists())
            self.assertIn('x-scheme-handler/personal-ai-os', Path(paths['desktop']).read_text(encoding='utf-8'))
            self.assertIn('ExecStart=', Path(paths['systemd_unit']).read_text(encoding='utf-8'))
            uninstall_linux(home=home, unregister=False)
            self.assertFalse(Path(paths['launcher']).exists())
            self.assertFalse(Path(paths['systemd_unit']).exists())

        win_cmd = render_windows_cmd('C:\\PersonalAiOs')
        self.assertIn('connector.companion', win_cmd)


if __name__ == '__main__':
    unittest.main()
