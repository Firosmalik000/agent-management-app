"""One-time native companion installer and autostart helper (Linux + Windows foundation)."""
import argparse
import os
import shlex
import shutil
import stat
import subprocess
import sys
from pathlib import Path

from connector.companion import DEFAULT_PORT, DEFAULT_STATE_DIR


def linux_paths(home=None):
    base = Path(home) if home else Path.home()
    return {
        'launcher': base / '.local/bin/personal-ai-companion',
        'desktop': base / '.local/share/applications/personal-ai-companion.desktop',
        'systemd_unit': base / '.config/systemd/user/personal-ai-companion.service',
        'autostart_desktop': base / '.config/autostart/personal-ai-companion.desktop',
    }


def render_linux_launcher(repo_root, python_bin, state_dir=DEFAULT_STATE_DIR, port=DEFAULT_PORT):
    return (
        '#!/usr/bin/env sh\n'
        'set -eu\n'
        f'export PYTHONPATH={shlex.quote(str(repo_root))}\n'
        f'exec {shlex.quote(str(python_bin))} -m connector.companion '
        f'--state-dir {shlex.quote(str(state_dir))} --port {int(port)} "$@"\n'
    )


def render_linux_desktop(launcher_path):
    return (
        '[Desktop Entry]\n'
        'Type=Application\n'
        'Name=Personal AI OS Companion\n'
        'Comment=Local companion service for Personal AI OS\n'
        f'Exec={launcher_path} uri %u\n'
        'Terminal=false\n'
        'NoDisplay=true\n'
        'MimeType=x-scheme-handler/personal-ai-os;\n'
        'Categories=Utility;\n'
    )


def render_systemd_unit(launcher_path, hub_origin=None):
    serve_args = f'serve --hub-origin {shlex.quote(hub_origin)}' if hub_origin else 'serve'
    return (
        '[Unit]\n'
        'Description=Personal AI OS Local Companion\n'
        'After=network-online.target\n\n'
        '[Service]\n'
        'Type=simple\n'
        'PassEnvironment=DISPLAY WAYLAND_DISPLAY XAUTHORITY DBUS_SESSION_BUS_ADDRESS\n'
        f'ExecStart={launcher_path} {serve_args}\n'
        'Restart=on-failure\n'
        'RestartSec=5\n\n'
        '[Install]\n'
        'WantedBy=default.target\n'
    )


def install_linux(repo_root, home=None, python_bin=None, state_dir=DEFAULT_STATE_DIR, port=DEFAULT_PORT, autostart=False, register_desktop=True, hub_origin=None):
    if os.name != 'posix':
        raise RuntimeError('Linux installer requires a POSIX environment')
    paths = linux_paths(home)
    launcher = paths['launcher']
    desktop = paths['desktop']
    launcher.parent.mkdir(parents=True, exist_ok=True)
    desktop.parent.mkdir(parents=True, exist_ok=True)

    launcher.write_text(
        render_linux_launcher(Path(repo_root).resolve(), python_bin or sys.executable, state_dir=state_dir, port=port),
        encoding='utf-8',
    )
    os.chmod(launcher, stat.S_IRWXU | stat.S_IRGRP | stat.S_IXGRP | stat.S_IROTH | stat.S_IXOTH)
    desktop.write_text(render_linux_desktop(launcher), encoding='utf-8')

    if register_desktop and shutil.which('xdg-mime'):
        subprocess.run(['xdg-mime', 'default', desktop.name, 'x-scheme-handler/personal-ai-os'], check=False)

    unit = paths['systemd_unit']
    if autostart:
        unit.parent.mkdir(parents=True, exist_ok=True)
        unit.write_text(render_systemd_unit(launcher, hub_origin=hub_origin), encoding='utf-8')
        if register_desktop and shutil.which('systemctl'):
            subprocess.run(['systemctl', '--user', 'import-environment', 'DISPLAY', 'WAYLAND_DISPLAY', 'DBUS_SESSION_BUS_ADDRESS'], check=False)
            subprocess.run(['systemctl', '--user', 'daemon-reload'], check=False)
            subprocess.run(['systemctl', '--user', 'enable', unit.name], check=False)
            subprocess.run(['systemctl', '--user', 'restart', unit.name], check=False)

    return {k: str(v) for k, v in paths.items()}


def uninstall_linux(home=None, unregister=True):
    paths = linux_paths(home)
    unit = paths['systemd_unit']
    if unregister and unit.exists() and shutil.which('systemctl'):
        subprocess.run(['systemctl', '--user', 'disable', '--now', unit.name], check=False)
    for key in ('launcher', 'desktop', 'systemd_unit', 'autostart_desktop'):
        if paths[key].exists():
            paths[key].unlink()
    return {'removed': True}


def render_windows_cmd(repo_root, python_bin='python', port=DEFAULT_PORT):
    return (
        '@echo off\r\n'
        f'set PYTHONPATH={repo_root}\r\n'
        f'"{python_bin}" -m connector.companion --port {int(port)} %*\r\n'
    )


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['install', 'uninstall', 'status'])
    parser.add_argument('--repo-root', default=str(Path(__file__).resolve().parent.parent))
    parser.add_argument('--state-dir', default=DEFAULT_STATE_DIR)
    parser.add_argument('--port', type=int, default=DEFAULT_PORT)
    parser.add_argument('--hub-origin')
    parser.add_argument('--autostart', action='store_true')
    args = parser.parse_args()

    if os.name != 'posix':
        raise SystemExit('Use connector/installers/install-windows.ps1 on Windows.')
    if args.action == 'install':
        print(install_linux(args.repo_root, state_dir=args.state_dir, port=args.port, autostart=args.autostart, hub_origin=args.hub_origin))
    elif args.action == 'uninstall':
        print(uninstall_linux())
    else:
        paths = linux_paths()
        print({k: v.exists() for k, v in paths.items()})


if __name__ == '__main__':
    main()
