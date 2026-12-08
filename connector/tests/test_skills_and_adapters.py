"""Tests for master skill discovery, universal execution adapters, and DAG planner."""
import http.client
import json
import tempfile
import threading
import unittest
from pathlib import Path

from connector.adapters import build_workflow_plan, discover_adapters, validate_safe_local_tool_path
from connector.companion import CompanionService, create_server
from connector.skills_registry import discover_skills, match_skills
from connector.workflow_executor import execute_workflow_step


class SkillsAndAdaptersTest(unittest.TestCase):
    def test_discovers_and_matches_read_only_skills(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            laravel = root / 'codex' / 'laravel-suite'
            creative = root / 'ag' / 'creative-studio'
            laravel.mkdir(parents=True)
            creative.mkdir(parents=True)
            (laravel / 'SKILL.md').write_text(
                '---\nname: laravel-suite\ndescription: Full-stack Laravel controllers, migrations, and React pages.\n---\n# Body\nKeep controllers thin.',
                encoding='utf-8',
            )
            (creative / 'SKILL.md').write_text(
                '---\nname: creative-studio\ndescription: Marketing banners, brand visuals, and video slides.\n---\n# Creative\nDesign clear slides.',
                encoding='utf-8',
            )

            discovered = discover_skills([('codex', root / 'codex'), ('antigravity', root / 'ag')])
            self.assertEqual(len(discovered), 2)
            by_slug = {item['slug']: item for item in discovered}
            self.assertEqual(by_slug['laravel-suite']['category'], 'engineering')
            self.assertEqual(by_slug['creative-studio']['category'], 'creative')
            matched = match_skills(discovered, 'Build a Laravel endpoint and migration for workflows')
            self.assertEqual(matched[0]['slug'], 'laravel-suite')

    def test_adapter_catalog_gates_external_google_web_without_paid_fallback(self):
        adapters = discover_adapters(
            hermes_available=True,
            codex_available=True,
            agy_available=True,
            mcp_servers=['figcraft', 'lerd'],
            which_fn=lambda name: f'/usr/bin/{name}' if name in ('ffmpeg', 'git') else None,
        )
        by_key = {item['key']: item for item in adapters}
        self.assertTrue(by_key['hermes_text']['available'])
        self.assertTrue(by_key['codex_exec_cli']['writes_workspace'])
        self.assertTrue(by_key['local_media_tools']['available'])
        self.assertEqual(by_key['google_creative_ecosystem']['status'], 'gated_external_web')
        self.assertFalse(by_key['google_creative_ecosystem']['available'])
        self.assertTrue(all(item['paid_fallback'] is False for item in adapters))

    def test_builds_dag_workflow_plan_and_validates_tool_paths(self):
        adapters = discover_adapters(hermes_available=True, codex_available=True, which_fn=lambda _: '/usr/bin/ffmpeg')
        plan = build_workflow_plan(
            'Research market trends, generate campaign video assets, and implement Laravel UI',
            adapters=adapters,
            matched_skills=[{'slug': 'creative-studio'}, {'slug': 'laravel-suite'}],
            has_workspace=True,
        )
        keys = [s['step_key'] for s in plan['steps']]
        self.assertEqual(keys[0], 'understand-and-brief')
        self.assertIn('research-synthesis', keys)
        self.assertIn('creative-asset-prep', keys)
        self.assertIn('workspace-implementation', keys)
        self.assertEqual(keys[-1], 'quality-gate-delivery')
        self.assertTrue(plan['zero_paid_fallback'])

        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp) / 'ws'
            root.mkdir()
            ok = root / 'clip.mp4'
            ok.write_bytes(b'0')
            self.assertEqual(validate_safe_local_tool_path(root, ok), ok.resolve())
            with self.assertRaises(PermissionError):
                validate_safe_local_tool_path(root, Path(tmp) / 'outside.mp4')

    def test_companion_endpoints_for_skills_adapters_and_workflow_plan(self):
        with tempfile.TemporaryDirectory() as tmp:
            service = CompanionService(tmp, allowed_origin='https://agent-management-app.test')
            server = create_server(service, host='127.0.0.1', port=0)
            port = server.server_address[1]
            thread = threading.Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                conn = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
                conn.request('GET', '/v1/adapters/catalog', headers={'Origin': 'https://agent-management-app.test'})
                res = conn.getresponse()
                body = json.loads(res.read().decode('utf-8'))
                self.assertEqual(res.status, 200)
                self.assertTrue(any(a['key'] == 'hermes_text' for a in body['adapters']))

                conn.request(
                    'POST',
                    '/v1/workflows/plan',
                    body=json.dumps({'objective': 'Audit React layout and write summary report'}),
                    headers={'Origin': 'https://agent-management-app.test', 'Content-Type': 'application/json'},
                )
                plan_res = conn.getresponse()
                plan_body = json.loads(plan_res.read().decode('utf-8'))
                self.assertEqual(plan_res.status, 200)
                self.assertGreaterEqual(len(plan_body['plan']['steps']), 3)

                conn.request(
                    'POST',
                    '/v1/workflows/execute-step',
                    body=json.dumps({
                        'step': {
                            'step_key': 'transform',
                            'adapter_key': 'local_media_tools',
                            'operation': 'json_transform',
                            'input_data': {'items': [{'task': 'verify', 'ok': True}]},
                        },
                    }),
                    headers={'Origin': 'https://agent-management-app.test', 'Content-Type': 'application/json'},
                )
                exec_res = conn.getresponse()
                exec_body = json.loads(exec_res.read().decode('utf-8'))
                self.assertEqual(exec_res.status, 200)
                self.assertEqual(exec_body['status'], 'succeeded')
                self.assertTrue(exec_body['verification']['schema_valid'])
            finally:
                server.shutdown()
                server.server_close()

    def test_deterministic_workflow_executor_vertical_slice_and_gating(self):
        step1 = execute_workflow_step({
            'step_key': 'generate',
            'adapter_key': 'local_media_tools',
            'operation': 'json_transform',
            'input_data': {'items': [{'name': 'alpha'}, {'name': 'beta'}]},
        })
        self.assertEqual(step1['status'], 'succeeded')

        step2 = execute_workflow_step({
            'step_key': 'validate',
            'adapter_key': 'local_media_tools',
            'operation': 'schema_validate',
            'content': step1['output'],
        })
        self.assertEqual(step2['status'], 'succeeded')
        self.assertEqual(step2['verification']['item_count'], 2)

        step_py = execute_workflow_step({
            'step_key': 'py-check',
            'adapter_key': 'local_media_tools',
            'operation': 'python_script_safe',
            'input_data': {'alpha': 1, 'beta': 2},
        })
        self.assertEqual(step_py['status'], 'succeeded')
        self.assertIn('"alpha"', step_py['output'])

        gated = execute_workflow_step({
            'step_key': 'veo-gen',
            'adapter_key': 'google_creative_ecosystem',
        })
        self.assertEqual(gated['status'], 'blocked')
        self.assertEqual(gated['failure_class'], 'external_service_gated')


if __name__ == '__main__':
    unittest.main()
