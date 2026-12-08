import os
import subprocess
import tempfile
import unittest
from pathlib import Path

from connector.companion import CompanionService
from connector.workspace import (
    WorkspaceRegistry,
    inspect_workspace,
    list_tree,
    read_workspace_file,
    validate_workspace_root,
    workspace_diff,
)


class WorkspaceTest(unittest.TestCase):
    def test_rejects_root_home_and_sensitive_directories(self):
        with self.assertRaises(PermissionError):
            validate_workspace_root('/')
        with self.assertRaises(PermissionError):
            validate_workspace_root(str(Path.home()))
        ssh = Path.home() / '.ssh'
        if ssh.exists():
            with self.assertRaises(PermissionError):
                validate_workspace_root(str(ssh))

    def test_symlink_escape_and_secret_files_are_blocked(self):
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            outside = base / 'outside'
            outside.mkdir()
            secret_outside = outside / 'secret.txt'
            secret_outside.write_text('top-secret', encoding='utf-8')

            repo = base / 'project'
            repo.mkdir()
            (repo / 'README.md').write_text('# Demo\n', encoding='utf-8')
            (repo / '.env').write_text('API_KEY=nope\n', encoding='utf-8')
            (repo / 'escape.txt').symlink_to(secret_outside)

            tree = list_tree(repo)
            names = [entry['name'] for entry in tree['entries']]
            self.assertIn('README.md', names)
            self.assertNotIn('escape.txt', names)

            with self.assertRaises(PermissionError):
                read_workspace_file(repo, 'escape.txt')
            with self.assertRaises(PermissionError):
                read_workspace_file(repo, '../outside/secret.txt')
            with self.assertRaises(PermissionError):
                read_workspace_file(repo, '.env')

            readme = read_workspace_file(repo, 'README.md')
            self.assertEqual(readme['content'], '# Demo\n')

    def test_inspects_technologies_instructions_git_and_diff(self):
        with tempfile.TemporaryDirectory() as tmp:
            repo = Path(tmp) / 'my-app'
            repo.mkdir()
            (repo / 'package.json').write_text('{"dependencies":{"react":"19.0.0"}}', encoding='utf-8')
            (repo / 'AGENTS.md').write_text('# Rules\n', encoding='utf-8')
            (repo / 'app.ts').write_text('export const x = 1;\n', encoding='utf-8')
            if os.name == 'posix':
                subprocess.run(['git', '-C', str(repo), 'init'], check=True, stdout=subprocess.DEVNULL)
                subprocess.run(['git', '-C', str(repo), 'config', 'user.email', 'test@example.com'], check=True)
                subprocess.run(['git', '-C', str(repo), 'config', 'user.name', 'Test'], check=True)
                subprocess.run(['git', '-C', str(repo), 'add', '.'], check=True)
                subprocess.run(['git', '-C', str(repo), 'commit', '-m', 'init'], check=True, stdout=subprocess.DEVNULL)
                (repo / 'app.ts').write_text('export const x = 2;\n', encoding='utf-8')

            summary = inspect_workspace(repo)
            self.assertIn('React', summary['technologies'])
            self.assertIn('AGENTS.md', summary['instructions'])
            if os.name == 'posix':
                self.assertTrue(summary['git']['is_repo'])
                self.assertEqual(summary['git']['changed_count'], 1)
                diff = workspace_diff(repo)
                self.assertIn('export const x = 2;', diff['diff'])

    def test_companion_requires_local_authorization_before_exploring(self):
        with tempfile.TemporaryDirectory() as tmp:
            base = Path(tmp)
            state = base / 'state'
            repo = base / 'repo'
            repo.mkdir()
            (repo / 'index.txt').write_text('hello', encoding='utf-8')

            service = CompanionService(
                state,
                allowed_origin='https://agent-management-app.test',
                confirm_fn=lambda *_: False,
                pick_fn=lambda *_: str(repo),
            )
            with self.assertRaises(PermissionError):
                service.inspect_project_workspace('proj-1')
            with self.assertRaises(PermissionError):
                service.authorize_workspace('proj-1', str(repo))

            picked = service.pick_workspace('proj-1')
            self.assertFalse(picked['cancelled'])
            self.assertEqual(Path(picked['path']).resolve(), repo.resolve())
            tree = service.project_tree('proj-1')
            self.assertEqual([e['name'] for e in tree['entries']], ['index.txt'])
            self.assertEqual(WorkspaceRegistry(state).get('proj-1'), repo.resolve())


if __name__ == '__main__':
    unittest.main()
