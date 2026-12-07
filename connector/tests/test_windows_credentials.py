import os
import unittest
from connector.windows_credentials import WindowsCredentials


class WindowsBackendTest(unittest.TestCase):
    @unittest.skipIf(os.name == 'nt', 'Negative platform guard tested on non-Windows')
    def test_no_plaintext_fallback_on_non_windows(self):
        with self.assertRaises(ValueError):
            WindowsCredentials('unused')


@unittest.skipUnless(os.name == 'nt', 'Requires actual Windows Credential Manager')
class WindowsNativeTest(unittest.TestCase):
    def test_vault_roundtrip_and_no_overwrite(self):
        import ctypes
        import tempfile
        from ctypes import wintypes
        with tempfile.TemporaryDirectory() as directory:
            store = WindowsCredentials(directory)
            try:
                self.assertFalse(store.exists())
                value = {'hub': 'https://example.invalid', 'token': 'a' * 64, 'device_id': 'synthetic'}
                store.save(value)
                self.assertEqual(value, store.load())
                with self.assertRaises(ValueError):
                    store.save(value)
            finally:
                store.api.CredDeleteW.argtypes = [wintypes.LPCWSTR, wintypes.DWORD, wintypes.DWORD]
                store.api.CredDeleteW.restype = wintypes.BOOL
                if store.exists() and not store.api.CredDeleteW(store.target, 1, 0):
                    raise OSError('Synthetic vault cleanup failed')
