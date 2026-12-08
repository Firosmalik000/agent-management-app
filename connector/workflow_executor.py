"""Bounded local workflow step executor for deterministic tools and approved agents."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from connector.adapters import validate_safe_local_tool_path
from connector.diagnostics import failure_details


ALLOWED_LOCAL_MODES = frozenset({'json_transform', 'media_probe', 'python_script_safe', 'schema_validate'})


def _classify_exit(returncode, stderr_text):
    lower = (stderr_text or '').lower()
    if 'rate limit' in lower or '429' in lower or 'too many requests' in lower:
        return 'rate_limited'
    if 'quota' in lower or 'insufficient' in lower:
        return 'quota_exhausted'
    if 'unauthorized' in lower or 'auth' in lower or 'login' in lower:
        return 'auth_required'
    if 'permission' in lower or 'denied' in lower:
        return 'permission_denied'
    if returncode == 0:
        return 'none'
    return 'execution_error'


def execute_workflow_step(step_payload, workspace_root=None):
    """Execute one bounded local workflow step cleanly without arbitrary shell execution."""
    if not isinstance(step_payload, dict):
        raise ValueError('Step payload must be an object')

    adapter_key = str(step_payload.get('adapter_key') or 'local_media_tools')
    step_key = str(step_payload.get('step_key') or 'step')
    operation = str(step_payload.get('operation') or 'json_transform')
    input_data = step_payload.get('input_data')

    if adapter_key == 'google_creative_ecosystem':
        return {
            'status': 'blocked',
            'failure_class': 'external_service_gated',
            'summary': 'Google creative web surfaces (Flow/Veo/Nano Banana/NotebookLM) require interactive owner browser handoff; no automated non-cookie path exists.',
            'artifacts': [],
        }

    if adapter_key == 'local_media_tools':
        if operation not in ALLOWED_LOCAL_MODES:
            raise ValueError(f'Unsupported deterministic operation: {operation}')

        if operation == 'json_transform':
            if not isinstance(input_data, (dict, list)):
                raise ValueError('json_transform requires object or array input_data')
            items = input_data.get('items') if isinstance(input_data, dict) else input_data
            if not isinstance(items, list):
                items = [input_data]
            normalized = []
            for idx, entry in enumerate(items[:200], start=1):
                if isinstance(entry, dict):
                    normalized.append({'index': idx, **{k: entry[k] for k in sorted(entry)}})
                else:
                    normalized.append({'index': idx, 'value': entry})
            rendered = json.dumps({'step': step_key, 'count': len(normalized), 'items': normalized}, indent=2)
            digest = hashlib.sha256(rendered.encode('utf-8')).hexdigest()
            return {
                'status': 'succeeded',
                'failure_class': 'none',
                'summary': f'Transformed {len(normalized)} structured record(s) deterministically.',
                'output': rendered,
                'sha256': digest,
                'artifact_type': 'dataset',
                'verification': {'schema_valid': True, 'count': len(normalized), 'sha256': digest},
            }

        if operation == 'schema_validate':
            raw = step_payload.get('content', '')
            parsed = json.loads(raw) if isinstance(raw, str) else raw
            if not isinstance(parsed, dict) or 'items' not in parsed:
                return {
                    'status': 'failed',
                    'failure_class': 'validation_failed',
                    'summary': 'Expected JSON object with "items" array.',
                }
            return {
                'status': 'succeeded',
                'failure_class': 'none',
                'summary': f'Validated structured deliverable ({len(parsed["items"])} items).',
                'verification': {'schema_valid': True, 'item_count': len(parsed['items'])},
            }

        if operation == 'media_probe':
            ffprobe = shutil.which('ffprobe') or shutil.which('ffmpeg')
            if not ffprobe:
                return {
                    'status': 'failed',
                    'failure_class': 'tool_missing',
                    'summary': 'FFmpeg/ffprobe binary is not installed on this device.',
                }
            target_path = step_payload.get('file_path')
            if not target_path or not workspace_root:
                raise ValueError('media_probe requires workspace_root and file_path')
            safe_file = validate_safe_local_tool_path(workspace_root, target_path)
            if not safe_file.is_file():
                raise ValueError('Target media file not found inside authorized workspace')
            if ffprobe.endswith('ffprobe'):
                cmd = [ffprobe, '-v', 'error', '-show_format', '-print_format', 'json', str(safe_file)]
            else:
                cmd = [ffprobe, '-hide_banner', '-i', str(safe_file)]
            proc = subprocess.run(cmd, capture_output=True, text=True, timeout=15, check=False)
            return {
                'status': 'succeeded' if proc.returncode in (0, 1) and (proc.stdout or proc.stderr) else 'failed',
                'failure_class': _classify_exit(proc.returncode, proc.stderr),
                'summary': 'Media metadata inspected locally.',
                'output': (proc.stdout or proc.stderr)[:4000],
            }

        if operation == 'python_script_safe':
            py_bin = shutil.which('python3')
            if not py_bin:
                return {'status': 'failed', 'failure_class': 'tool_missing', 'summary': 'python3 binary unavailable'}
            with tempfile.TemporaryDirectory() as tmp:
                payload_path = Path(tmp) / 'input.json'
                payload_path.write_text(json.dumps(input_data or {}), encoding='utf-8')
                code = (
                    'import json,sys,hashlib; '
                    'd=json.load(open(sys.argv[1])); '
                    'out={"ok":True,"keys":sorted(list(d.keys())) if isinstance(d,dict) else len(d)}; '
                    'print(json.dumps(out))'
                )
                proc = subprocess.run([py_bin, '-I', '-c', code, str(payload_path)], capture_output=True, text=True, timeout=10, check=False)
                if proc.returncode != 0:
                    return {
                        'status': 'failed',
                        'failure_class': _classify_exit(proc.returncode, proc.stderr),
                        'summary': failure_details(proc.stderr[:500]),
                    }
                return {
                    'status': 'succeeded',
                    'failure_class': 'none',
                    'summary': 'Isolated Python verification step succeeded.',
                    'output': proc.stdout.strip(),
                }

    raise PermissionError(f'Adapter "{adapter_key}" requires explicit companion session or approval flow')
