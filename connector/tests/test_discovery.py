import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from connector.discovery import discover_local_resources


class DiscoveryTest(unittest.TestCase):
    def test_discovery_returns_non_secret_metadata_only(self):
        with tempfile.TemporaryDirectory() as tmp:
            fake_home = Path(tmp) / 'home'
            (fake_home / '.codex').mkdir(parents=True)
            (fake_home / '.codex/auth.json').write_text('{"token":"SUPER_SECRET_NEVER_EXPOSE"}', encoding='utf-8')
            (fake_home / '.gemini/antigravity').mkdir(parents=True)
            state = Path(tmp) / 'state'
            state.mkdir(mode=0o700)

            with patch('connector.discovery.Path.home', return_value=fake_home), patch(
                'connector.discovery.shutil.which',
                side_effect=lambda cmd: '/usr/bin/codex' if cmd == 'codex' else None,
            ), patch(
                'connector.discovery._probe_local_json',
                return_value={'models': [{'name': 'qwen2.5-coder:7b'}]},
            ):
                result = discover_local_resources(state)

            serialized = json.dumps(result)
            self.assertNotIn('SUPER_SECRET_NEVER_EXPOSE', serialized)
            self.assertFalse(result['credentials_exposed'])
            families = {p['family'] for p in result['providers']}
            self.assertEqual(families, {'openai_codex', 'google_antigravity', 'local'})
            codex_model = next(m for m in result['models'] if m['model_key'] == 'gpt-6-sol')
            self.assertTrue(codex_model['execution_verified'])
            ollama_model = next(m for m in result['models'] if m['model_key'] == 'qwen2.5-coder:7b')
            self.assertFalse(ollama_model['execution_verified'])


if __name__ == '__main__':
    unittest.main()
