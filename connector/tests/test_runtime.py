import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock
from connector.client import DeliveryError
from connector.runtime import Credentials, capabilities, onboard, run, tick


@unittest.skipUnless(os.name == 'posix', 'POSIX credential backend')
class RuntimeTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.directory = Path(self.tmp.name) / 'private'

    def tearDown(self):
        self.tmp.cleanup()

    def test_enrollment_persists_token_once_and_refuses_replacement(self):
        transport = Mock()
        transport.request.return_value = {'id': 'device', 'token': 'a' * 64}
        factory = Mock(return_value=transport)
        self.assertEqual('device', onboard(self.directory, 'https://hub.test', 'b' * 32, factory))
        self.assertEqual('a' * 64, Credentials(self.directory).load()['token'])
        self.assertEqual(0o600, (self.directory / 'device.json').stat().st_mode & 0o777)
        with self.assertRaises(ValueError):
            onboard(self.directory, 'https://hub.test', 'b' * 32, factory)
        self.assertEqual(1, factory.call_count)

    def test_unsafe_permissions_and_symlinks_fail_closed(self):
        store = Credentials(self.directory)
        store.save({'hub': 'https://hub.test', 'token': 'a' * 64})
        store.path.chmod(0o644)
        with self.assertRaises(ValueError):
            store.load()
        store.path.unlink()
        store.path.symlink_to('/dev/null')
        with self.assertRaises(OSError):
            store.load()

    def test_failed_exchange_never_saves_credential(self):
        transport = Mock()
        transport.request.side_effect = DeliveryError()
        with self.assertRaises(DeliveryError):
            onboard(self.directory, 'https://hub.test', 'b' * 32, lambda *_: transport)
        self.assertFalse((self.directory / 'device.json').exists())

    def test_runtime_does_not_claim_or_execute(self):
        client = Mock()
        client.db.execute.return_value.fetchall.return_value = []
        run(client, once=True)
        client.heartbeat.assert_called_once()
        client.flush_one.assert_called_once()
        client.poll.assert_not_called()
        client.transport.request.assert_called_once_with(
            'POST', '/api/v1/device/capabilities', {'report': capabilities()})
        self.assertFalse(capabilities()['execution_enabled'])
        json.dumps(capabilities())

    def test_revoked_device_stops_runtime(self):
        client = Mock()
        client.heartbeat.side_effect = DeliveryError(401)
        with self.assertRaises(DeliveryError):
            run(client, once=True)
        client.flush_one.assert_not_called()
