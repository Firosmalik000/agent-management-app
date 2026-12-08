import json
import subprocess
import tempfile
import unittest
from pathlib import Path

from connector.codex_agent import CodexAgentAdapter


class CodexAgentTest(unittest.TestCase):
    def test_requires_explicit_enablement_and_safe_sandbox(self):
        with tempfile.TemporaryDirectory() as tmp:
            repo = Path(tmp) / 'repo'
            repo.mkdir()
            with self.assertRaises(ValueError):
                CodexAgentAdapter(repo, enabled=True, sandbox_mode='danger-full-access', codex_bin='/usr/bin/codex')

            disabled = CodexAgentAdapter(repo, enabled=False, sandbox_mode='read-only', codex_bin='/usr/bin/codex')
            with self.assertRaises(PermissionError):
                disabled.run_task('Inspect repo')

    def test_runs_official_codex_exec_with_sandbox_and_classifies_rate_limit(self):
        with tempfile.TemporaryDirectory() as tmp:
            repo = Path(tmp) / 'repo'
            repo.mkdir()
            captured = {}

            def fake_runner(cmd, **kwargs):
                captured['cmd'] = cmd
                captured['kwargs'] = kwargs
                events = '\n'.join([
                    json.dumps({'type': 'thread.started', 'thread_id': 't1'}),
                    json.dumps({'type': 'item.completed', 'item': {'type': 'agent_message', 'text': 'Checked repository cleanly.'}}),
                ])
                return subprocess.CompletedProcess(cmd, 0, stdout=events, stderr='')

            adapter = CodexAgentAdapter(
                repo,
                enabled=True,
                sandbox_mode='read-only',
                codex_bin='/usr/local/bin/codex',
                runner=fake_runner,
            )
            result = adapter.run_task('Summarize files')
            self.assertEqual(result['status'], 'succeeded')
            self.assertEqual(result['content'], 'Checked repository cleanly.')
            self.assertEqual(captured['kwargs']['shell'], False)
            self.assertEqual(captured['kwargs']['input'], 'Summarize files')
            self.assertIn('--sandbox', captured['cmd'])
            self.assertIn('read-only', captured['cmd'])
            self.assertIn('--cd', captured['cmd'])
            self.assertNotIn('--dangerously-bypass-approvals-and-sandbox', captured['cmd'])

            def rate_limited_runner(cmd, **kwargs):
                return subprocess.CompletedProcess(cmd, 1, stdout='', stderr='HTTP 429 rate_limit exceeded')

            failing = CodexAgentAdapter(
                repo,
                enabled=True,
                sandbox_mode='read-only',
                codex_bin='/usr/local/bin/codex',
                runner=rate_limited_runner,
            )
            fail_res = failing.run_task('Summarize files')
            self.assertEqual(fail_res['status'], 'failed')
            self.assertEqual(fail_res['failure_reason'], 'rate_limited')


if __name__ == '__main__':
    unittest.main()
