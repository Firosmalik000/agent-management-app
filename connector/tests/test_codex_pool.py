import json
import tempfile
import unittest
from pathlib import Path

from connector.codex_pool import CodexPoolManager


class FakeAppServer:
    def __init__(self, codex_home=None):
        self.codex_home = codex_home
        self.logged_out = []
        self.proc = None

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return None

    def start(self):
        return None

    def close(self):
        return None

    def call(self, method, params=None, timeout=12):
        if method == 'account/read':
            if self.codex_home:
                return {'account': {'type': 'chatgpt', 'email': 'isolated@example.com', 'planType': 'plus', 'workspaceName': 'Personal'}}
            return {
                'account': {'type': 'chatgpt', 'email': 'active@example.com', 'planType': 'team', 'workspaceName': 'Team WS'},
                'workspaceRouting': {'chatgptAccountId': 'ws-123'},
            }
        if method == 'account/rateLimits/read':
            return {
                'ordinaryUsageAllowed': True,
                'rateLimits': {
                    'limitId': 'codex',
                    'planType': 'team',
                    'primary': {'usedPercent': 80, 'windowDurationMins': 300, 'resetsAt': 1796721497},
                    'secondary': {'usedPercent': 40, 'windowDurationMins': 10080, 'resetsAt': 1796890255},
                    'credits': {'hasCredits': False, 'unlimited': False, 'balance': None},
                },
            }
        if method == 'account/usage/read':
            return {'summary': {'lifetimeTokens': 12345, 'currentStreakDays': 3}}
        if method == 'model/list':
            return {
                'data': [
                    {
                        'id': 'gpt-6.1-sol',
                        'model': 'gpt-6.1-sol',
                        'displayName': 'GPT-6.1-Sol',
                        'description': 'Coding model',
                        'hidden': False,
                        'isDefault': True,
                        'defaultReasoningEffort': 'medium',
                        'supportedReasoningEfforts': [{'reasoningEffort': 'low'}, {'reasoningEffort': 'medium'}, {'reasoningEffort': 'high'}],
                    }
                ]
            }
        if method == 'account/login/start':
            return {'type': 'chatgpt', 'loginId': 'login-1', 'authUrl': 'https://chatgpt.com/oauth/authorize?state=1'}
        if method == 'account/logout':
            self.logged_out.append(self.codex_home)
            return {}
        raise AssertionError(f'Unexpected RPC method: {method}')


class CodexPoolTest(unittest.TestCase):
    def test_refresh_pool_aggregates_active_switcher_rate_limits_and_models_without_secrets(self):
        with tempfile.TemporaryDirectory() as tmp:
            state = Path(tmp) / 'state'
            state.mkdir(mode=0o700)
            manager = CodexPoolManager(
                state,
                client_factory=FakeAppServer,
                switcher_reader=lambda: [
                    {'email': 'active@example.com', 'plan_type': 'team', 'active_in_switcher': True},
                    {'email': 'second@example.com', 'plan_type': 'plus', 'active_in_switcher': False},
                ],
            )
            pool = manager.refresh_pool()
            self.assertEqual(pool['default_account_id'], 'codex-active')
            active = pool['accounts']['codex-active']
            self.assertEqual(active['email'], 'active@example.com')
            self.assertEqual(active['rate_limits']['primary']['used_percent'], 80)
            self.assertEqual(active['rate_limits']['primary']['remaining_percent'], 20)
            self.assertEqual(active['usage_summary']['lifetimeTokens'], 12345)
            self.assertIn('switcher-second-example-com', pool['accounts'])
            self.assertEqual(pool['models'][0]['model_key'], 'gpt-6.1-sol')
            self.assertEqual(pool['models'][0]['reasoning_efforts'], ['low', 'medium', 'high'])
            serialized = json.dumps(pool)
            self.assertNotIn('token', serialized.lower().replace('lifetimetokens', ''))

    def test_isolated_login_and_removal_never_touch_default_home(self):
        with tempfile.TemporaryDirectory() as tmp:
            state = Path(tmp) / 'state'
            state.mkdir(mode=0o700)
            manager = CodexPoolManager(state, client_factory=FakeAppServer, switcher_reader=lambda: [])
            login = manager.start_login('Work Secondary')
            self.assertEqual(login['auth_url'], 'https://chatgpt.com/oauth/authorize?state=1')
            profile_dir = state / 'codex-accounts' / login['profile_id']
            self.assertTrue(profile_dir.is_dir())
            pool = manager.remove_account(login['profile_id'])
            self.assertNotIn(login['profile_id'], pool['accounts'])
            self.assertFalse(profile_dir.exists())


if __name__ == '__main__':
    unittest.main()
