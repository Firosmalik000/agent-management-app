"""Safe provider observations; upstream labels are evidence, not credential verdicts."""
import hashlib
import re


def failure_details(receipt):
    result = receipt.get('result') or {}
    error = result.get('error')
    error = error if isinstance(error, str) else ''
    reason = result.get('failure_reason')
    reason = reason if isinstance(reason, str) and re.fullmatch(r'[a-z_]{1,60}', reason) else None
    http_status = 429 if re.search(r'(?<!\d)429(?!\d)', error[:8192]) else None
    rate_limited = http_status == 429 or reason in ('rate_limit', 'upstream_rate_limit', 'codex_rate_limited', 'model_rate_limited')
    classification = 'unknown'
    if receipt.get('outcome') == 'completed':
        classification = 'last_success'
    elif rate_limited:
        classification = 'rate_limited'
    elif reason in ('auth', 'auth_permanent'):
        classification = 'auth_error'
    elif receipt.get('outcome') == 'failed':
        classification = 'unavailable'
    reset = result.get('failure_resets_at')
    return {'classification': classification, 'upstream_reason': reason, 'http_status': http_status,
            'api_calls': result.get('api_calls') if type(result.get('api_calls')) is int and result['api_calls'] >= 0 else None,
            'reset_at': reset if type(reset) in (int, float) and 0 <= reset <= 4102444800 else None,
            'error_sha256': hashlib.sha256(error.encode()).hexdigest() if error else None}
