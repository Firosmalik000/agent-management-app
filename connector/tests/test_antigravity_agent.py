import json
import subprocess
import tempfile
import unittest
from pathlib import Path

from connector.antigravity_agent import AntigravityAgentAdapter, discover_antigravity, parse_agy_mcp, parse_agy_models


class AntigravityAgentTest(unittest.TestCase):
    def test_parses_real_agy_models_and_mcp_output(self):
        sample_models = (
            '\r⠋ Fetching available models...\r'
            'gemini-4-hydrogen-high    Gemini 4 Hydrogen (High)\n'
            'gemini-4-hydrogen-low     Gemini 4 Hydrogen (Low)\n'
        )
        models = parse_agy_models(sample_models)
        self.assertEqual(len(models), 2)
        self.assertEqual(models[0]['model_key'], 'gemini-4-hydrogen-high')
        self.assertEqual(models[0]['default_reasoning_effort'], 'high')

        sample_mcp = (
            'NAME      TYPE   STATUS   COMMAND/URL\n'
            'figcraft  stdio  enabled  /home/user/.local/bin/figcraft-mcp\n'
            'lerd      stdio  enabled  lerd mcp\n'
        )
        mcp = parse_agy_mcp(sample_mcp)
        self.assertEqual([m['name'] for m in mcp], ['figcraft', 'lerd'])

        def fake_runner(cmd, **kwargs):
            if '--version' in cmd:
                return subprocess.CompletedProcess(cmd, 0, stdout='1.5.0\n', stderr='')
            if 'models' in cmd:
                return subprocess.CompletedProcess(cmd, 0, stdout=sample_models, stderr='')
            if 'mcp' in cmd:
                return subprocess.CompletedProcess(cmd, 0, stdout=sample_mcp, stderr='')
            return subprocess.CompletedProcess(cmd, 1, stdout='', stderr='')

        info = discover_antigravity(agy_bin='/usr/local/bin/agy', runner=fake_runner)
        self.assertEqual(info['version'], '1.5.0')
        self.assertEqual(len(info['models']), 2)
        self.assertEqual(info['quota_status'], 'unavailable')

    def test_requires_explicit_enablement_and_sandboxed_cli(self):
        with tempfile.TemporaryDirectory() as tmp:
            repo = Path(tmp) / 'repo'
            repo.mkdir()
            disabled = AntigravityAgentAdapter(repo, enabled=False, agy_bin='/usr/local/bin/agy')
            with self.assertRaises(PermissionError):
                disabled.run_task('Analyze')

            captured = {}

            def fake_exec(cmd, **kwargs):
                captured['cmd'] = cmd
                captured['kwargs'] = kwargs
                return subprocess.CompletedProcess(
                    cmd,
                    0,
                    stdout=json.dumps({'type': 'result', 'text': 'Done via Antigravity'}) + '\n',
                    stderr='',
                )

            adapter = AntigravityAgentAdapter(repo, enabled=True, mode='plan', effort='medium', agy_bin='/usr/local/bin/agy', runner=fake_exec)
            res = adapter.run_task('Inspect architecture', model='gemini-4-hydrogen-medium')
            self.assertEqual(res['status'], 'succeeded')
            self.assertEqual(res['content'], 'Done via Antigravity')
            self.assertIn('--sandbox', captured['cmd'])
            self.assertIn('--print', captured['cmd'])
            self.assertNotIn('--dangerously-skip-permissions', captured['cmd'])


if __name__ == '__main__':
    unittest.main()
