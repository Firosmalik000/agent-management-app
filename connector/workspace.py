"""Read-only local workspace explorer with strict boundary, symlink, and secret isolation."""
import json
import os
import shutil
import stat
import subprocess
from pathlib import Path

IGNORED_DIRS = frozenset({'.git', 'node_modules', 'vendor', '.venv', 'venv', '__pycache__', '.next', 'dist', 'build', 'target'})
SENSITIVE_FILENAMES = frozenset({'.env', '.env.local', '.env.production', 'id_rsa', 'id_ed25519', 'credentials.json', 'device.json'})
SENSITIVE_SUFFIXES = ('.pem', '.key', '.p12', '.pfx', '.kdbx')
MAX_TREE_ENTRIES = 200
MAX_READ_BYTES = 65536
MAX_DIFF_BYTES = 32768


def _safe_home():
    return Path.home().resolve()


def validate_workspace_root(raw_path):
    """Resolve symlinks and reject filesystem roots or sensitive configuration directories."""
    if not isinstance(raw_path, str) or not raw_path.strip():
        raise ValueError('Workspace path is required')
    candidate = Path(raw_path).expanduser()
    if not candidate.is_absolute():
        raise ValueError('Absolute workspace path required')
    resolved = candidate.resolve(strict=True)
    if not resolved.is_dir():
        raise ValueError('Workspace path must be an existing directory')
    home = _safe_home()
    forbidden = {Path('/').resolve(), home}
    for sub in ('.ssh', '.gnupg', '.aws', '.config', '.local/share/personal-ai-os-connector'):
        forbidden.add((home / sub).resolve())
    for blocked in forbidden:
        if resolved == blocked or (blocked != home and blocked != Path('/').resolve() and resolved.is_relative_to(blocked)):
            raise PermissionError('Sensitive or root directory cannot be authorized as a project workspace')
    if len(resolved.parts) <= 2 and resolved != home:
        raise PermissionError('Top-level system directory cannot be authorized as a project workspace')
    return resolved


class WorkspaceRegistry:
    """Private local authorization map (project_id -> resolved workspace path)."""

    def __init__(self, state_dir):
        self.path = Path(state_dir) / 'workspaces.json'

    def _load(self):
        if not self.path.exists():
            return {}
        if self.path.is_symlink():
            raise PermissionError('Refusing symlink workspace registry')
        fd = os.open(self.path, os.O_RDONLY | os.O_NOFOLLOW)
        with os.fdopen(fd, 'r', encoding='utf-8') as handle:
            info = os.fstat(handle.fileno())
            if os.name == 'posix' and (not stat.S_ISREG(info.st_mode) or info.st_uid != os.getuid() or stat.S_IMODE(info.st_mode) & 0o077):
                raise PermissionError('Unsafe workspace registry permissions')
            data = json.loads(handle.read() or '{}')
        return data if isinstance(data, dict) else {}

    def _save(self, data):
        self.path.parent.mkdir(parents=True, exist_ok=True)
        fd = os.open(self.path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600)
        with os.fdopen(fd, 'w', encoding='utf-8') as handle:
            json.dump(data, handle)
            handle.flush()
            os.fsync(handle.fileno())

    def authorize(self, project_id, raw_path):
        if not isinstance(project_id, str) or not project_id.strip():
            raise ValueError('Project ID is required')
        root = validate_workspace_root(raw_path)
        data = self._load()
        data[project_id] = str(root)
        self._save(data)
        return root

    def get(self, project_id):
        data = self._load()
        raw = data.get(project_id)
        if not raw:
            raise PermissionError('Workspace is not locally authorized on this device')
        return validate_workspace_root(raw)


def resolve_inside_workspace(root, relative_path=''):
    """Resolve a user-supplied relative path strictly inside the authorized workspace root."""
    root_real = validate_workspace_root(str(root))
    rel = (relative_path or '').strip()
    if rel in ('', '.'):
        return root_real
    if Path(rel).is_absolute():
        raise PermissionError('Absolute target paths are forbidden')
    candidate = root_real / rel
    if candidate.is_symlink():
        target = candidate.resolve(strict=True)
        if not target.is_relative_to(root_real):
            raise PermissionError('Symlink escapes authorized workspace')
        return target
    resolved = candidate.resolve(strict=True)
    if not resolved.is_relative_to(root_real):
        raise PermissionError('Path escapes authorized workspace')
    return resolved


def pick_directory_native(initial_dir=None):
    """Open an OS-native folder picker locally on the companion host."""
    start = str(Path(initial_dir).expanduser()) if initial_dir else str(Path.home())
    if os.name == 'posix':
        has_gui = bool(os.environ.get('DISPLAY') or os.environ.get('WAYLAND_DISPLAY'))
        if shutil.which('zenity') and has_gui:
            res = subprocess.run(
                ['zenity', '--file-selection', '--directory', '--title=Select project workspace', f'--filename={start}/'],
                capture_output=True, text=True, check=False,
            )
            return res.stdout.strip() or None if res.returncode == 0 else None
        if shutil.which('kdialog') and has_gui:
            res = subprocess.run(['kdialog', '--getexistingdirectory', start], capture_output=True, text=True, check=False)
            return res.stdout.strip() or None if res.returncode == 0 else None
    if os.name == 'nt':
        script = (
            "Add-Type -AssemblyName System.Windows.Forms; "
            "$d = New-Object System.Windows.Forms.FolderBrowserDialog; "
            "if ($d.ShowDialog() -eq 'OK') { Write-Output $d.SelectedPath }"
        )
        res = subprocess.run(['powershell', '-NoProfile', '-Command', script], capture_output=True, text=True, check=False)
        return res.stdout.strip() or None if res.returncode == 0 else None
    try:
        import tkinter as tk
        from tkinter import filedialog
        root = tk.Tk()
        root.withdraw()
        selected = filedialog.askdirectory(initialdir=start, title='Select project workspace')
        root.destroy()
        return selected or None
    except Exception:
        return None


def _is_sensitive_file(path):
    name = path.name.lower()
    return name in SENSITIVE_FILENAMES or name.startswith('.env.') or name.endswith(SENSITIVE_SUFFIXES)


def list_tree(root, relative_path='', limit=MAX_TREE_ENTRIES):
    root_real = validate_workspace_root(str(root))
    target = resolve_inside_workspace(root_real, relative_path)
    if not target.is_dir():
        raise ValueError('Target is not a directory')
    entries = []
    for child in sorted(target.iterdir(), key=lambda p: (not p.is_dir(), p.name.lower())):
        if child.name in IGNORED_DIRS:
            continue
        if child.is_symlink():
            try:
                resolved_child = child.resolve(strict=True)
                if not resolved_child.is_relative_to(root_real):
                    continue
            except OSError:
                continue
        rel = str(child.relative_to(root_real))
        is_dir = child.is_dir()
        entries.append({
            'name': child.name,
            'path': rel,
            'type': 'dir' if is_dir else 'file',
            'size': None if is_dir else child.stat().st_size,
            'restricted': (not is_dir) and _is_sensitive_file(child),
        })
        if len(entries) >= min(limit, MAX_TREE_ENTRIES):
            break
    return {'root': str(root_real), 'path': '' if target == root_real else str(target.relative_to(root_real)), 'entries': entries}


def read_workspace_file(root, relative_path):
    root_real = validate_workspace_root(str(root))
    target = resolve_inside_workspace(root_real, relative_path)
    if not target.is_file():
        raise ValueError('Target is not a readable file')
    if _is_sensitive_file(target):
        raise PermissionError('Sensitive credential or environment files are protected and not readable from the UI')
    raw = target.read_bytes()[:MAX_READ_BYTES + 1]
    truncated = len(raw) > MAX_READ_BYTES
    chunk = raw[:MAX_READ_BYTES]
    if b'\x00' in chunk:
        raise ValueError('Binary file preview is unsupported')
    return {
        'path': str(target.relative_to(root_real)),
        'content': chunk.decode('utf-8', errors='replace'),
        'truncated': truncated,
        'bytes': target.stat().st_size,
    }


def _git(root, *args):
    if not shutil.which('git'):
        return None
    res = subprocess.run(['git', '-C', str(root), *args], capture_output=True, text=True, check=False, timeout=5)
    return res.stdout.strip() if res.returncode == 0 else None


def inspect_workspace(root):
    """Read-only project technology, Git, instruction, and skill discovery."""
    root_real = validate_workspace_root(str(root))
    technologies = []
    if (root_real / 'composer.json').is_file():
        technologies.append('PHP / Composer')
        try:
            composer = json.loads((root_real / 'composer.json').read_text(encoding='utf-8')[:65536])
            reqs = composer.get('require', {})
            if 'laravel/framework' in reqs:
                technologies.append('Laravel')
            if 'inertiajs/inertia-laravel' in reqs:
                technologies.append('Inertia.js')
        except (OSError, ValueError):
            pass
    if (root_real / 'package.json').is_file():
        technologies.append('Node / JS')
        try:
            pkg = json.loads((root_real / 'package.json').read_text(encoding='utf-8')[:65536])
            deps = {**pkg.get('dependencies', {}), **pkg.get('devDependencies', {})}
            if 'react' in deps:
                technologies.append('React')
            if 'typescript' in deps:
                technologies.append('TypeScript')
            if 'vite' in deps:
                technologies.append('Vite')
            if 'tailwindcss' in deps:
                technologies.append('Tailwind CSS')
        except (OSError, ValueError):
            pass
    if (root_real / 'pyproject.toml').is_file() or (root_real / 'requirements.txt').is_file():
        technologies.append('Python')
    if (root_real / 'go.mod').is_file():
        technologies.append('Go')
    if (root_real / 'Cargo.toml').is_file():
        technologies.append('Rust')

    instructions = [name for name in ('AGENTS.md', 'CLAUDE.md', 'README.md', '.cursorrules') if (root_real / name).is_file()]

    # Discover project-local or user master skill names (metadata only; never reads credentials).
    skills = []
    for skill_dir in (root_real / '.agents/skills', _safe_home() / '.gemini/config/skills', _safe_home() / '.codex/skills'):
        if skill_dir.is_dir() and not skill_dir.is_symlink():
            for item in sorted(skill_dir.iterdir()):
                if item.is_dir() and (item / 'SKILL.md').is_file() and item.name not in skills:
                    skills.append(item.name)
                if len(skills) >= 24:
                    break

    is_git = _git(root_real, 'rev-parse', '--is-inside-work-tree') == 'true'
    branch = _git(root_real, 'rev-parse', '--abbrev-ref', 'HEAD') if is_git else None
    changed_raw = _git(root_real, 'status', '--porcelain') if is_git else ''
    changed_files = []
    if changed_raw:
        for line in changed_raw.splitlines()[:100]:
            if len(line) >= 4:
                changed_files.append({'status': line[:2].strip() or 'M', 'path': line[3:].strip()})

    return {
        'root': str(root_real),
        'name': root_real.name,
        'technologies': technologies,
        'instructions': instructions,
        'skills': skills,
        'git': {
            'is_repo': is_git,
            'branch': branch,
            'changed_count': len(changed_files),
            'changed_files': changed_files,
        },
    }


def workspace_diff(root, relative_path=None):
    root_real = validate_workspace_root(str(root))
    if _git(root_real, 'rev-parse', '--is-inside-work-tree') != 'true':
        return {'diff': '', 'truncated': False}
    args = ['diff', '--no-color']
    if relative_path:
        target = resolve_inside_workspace(root_real, relative_path)
        args.extend(['--', str(target.relative_to(root_real))])
    output = _git(root_real, *args) or ''
    raw = output.encode('utf-8')
    return {
        'diff': raw[:MAX_DIFF_BYTES].decode('utf-8', errors='replace'),
        'truncated': len(raw) > MAX_DIFF_BYTES,
    }
