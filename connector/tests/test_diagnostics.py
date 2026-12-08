import unittest
from connector.diagnostics import failure_details

class DiagnosticsTest(unittest.TestCase):
    def test_rate_limit_overrides_upstream_auth_label_without_leaking_error(self):
        result=failure_details({'outcome':'failed','result':{'failure_reason':'auth_permanent','error':'HTTP 429 token=SECRET','api_calls':0}})
        self.assertEqual(result['classification'],'rate_limited')
        self.assertEqual(result['upstream_reason'],'auth_permanent')
        self.assertEqual(result['http_status'],429)
        self.assertEqual(result['api_calls'],0)
        self.assertNotIn('SECRET',str(result))
    def test_auth_without_rate_limit_is_not_called_permanently_invalid(self):
        self.assertEqual(failure_details({'outcome':'failed','result':{'failure_reason':'auth_permanent','error':'401 unauthorized'}})['classification'],'auth_error')
        self.assertIsNone(failure_details({'outcome':'failed','result':{}})['api_calls'])
