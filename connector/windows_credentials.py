"""Windows Credential Manager backend. Never falls back to plaintext credentials."""
import ctypes
import hashlib
import json
import os
from ctypes import wintypes
from pathlib import Path


class Credential(ctypes.Structure):
    _fields_ = [('Flags', wintypes.DWORD), ('Type', wintypes.DWORD),
                ('TargetName', wintypes.LPWSTR), ('Comment', wintypes.LPWSTR),
                ('LastWritten', wintypes.FILETIME), ('CredentialBlobSize', wintypes.DWORD),
                ('CredentialBlob', ctypes.POINTER(ctypes.c_ubyte)), ('Persist', wintypes.DWORD),
                ('AttributeCount', wintypes.DWORD), ('Attributes', ctypes.c_void_p),
                ('TargetAlias', wintypes.LPWSTR), ('UserName', wintypes.LPWSTR)]


class WindowsCredentials:
    def __init__(self, directory):
        if os.name != 'nt':
            raise ValueError('Windows Credential Manager requires Windows')
        self.target = 'PersonalAiOs/connector/' + hashlib.sha256(
            str(Path(directory).resolve()).casefold().encode()).hexdigest()
        self.api = ctypes.WinDLL('Advapi32.dll', use_last_error=True)
        self.api.CredReadW.argtypes = [wintypes.LPCWSTR, wintypes.DWORD, wintypes.DWORD,
                                       ctypes.POINTER(ctypes.POINTER(Credential))]
        self.api.CredReadW.restype = wintypes.BOOL
        self.api.CredWriteW.argtypes = [ctypes.POINTER(Credential), wintypes.DWORD]
        self.api.CredWriteW.restype = wintypes.BOOL
        self.api.CredFree.argtypes = [ctypes.c_void_p]
        self.api.CredFree.restype = None

    def exists(self):
        try:
            self.load()
            return True
        except FileNotFoundError:
            return False

    def save(self, value):
        if self.exists():
            raise ValueError('Credential already exists; replacement requires recovery')
        raw = json.dumps(value).encode('utf-8')
        if len(raw) > 2500:
            raise ValueError('Credential too large')
        blob = (ctypes.c_ubyte * len(raw)).from_buffer_copy(raw)
        entry = Credential()
        entry.Type = 1  # CRED_TYPE_GENERIC
        entry.TargetName = self.target
        entry.CredentialBlobSize = len(raw)
        entry.CredentialBlob = ctypes.cast(blob, ctypes.POINTER(ctypes.c_ubyte))
        entry.Persist = 2  # CRED_PERSIST_LOCAL_MACHINE: current user, not roaming.
        entry.UserName = 'PersonalAiOsConnector'
        if not self.api.CredWriteW(ctypes.byref(entry), 0):
            raise OSError('Windows credential write failed')

    def load(self):
        pointer = ctypes.POINTER(Credential)()
        if not self.api.CredReadW(self.target, 1, 0, ctypes.byref(pointer)):
            if ctypes.get_last_error() == 1168:
                raise FileNotFoundError('Device credential not enrolled')
            raise OSError('Windows credential read failed')
        try:
            entry = pointer.contents
            if entry.CredentialBlobSize > 2500:
                raise ValueError('Invalid credential size')
            return json.loads(ctypes.string_at(entry.CredentialBlob, entry.CredentialBlobSize))
        finally:
            self.api.CredFree(pointer)
