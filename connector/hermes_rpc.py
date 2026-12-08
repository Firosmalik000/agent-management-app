"""Pinned local Hermes public-RPC bridge. No arbitrary RPC, shell or provider override."""
import asyncio
import json
import sys
from pathlib import Path


async def request(client, operation, payload, workspace):
    if operation == 'create':
        return await client.rpc('session.create', request_id=payload['request_id'], source='oneshot',
            cwd=workspace, provider='openai-codex', model='gpt-6-sol', toolsets=[],
            ignore_rules=True, max_turns=1)
    snapshot = await client.rpc('session.resume', session_id=payload['session_id'])
    if operation == 'submit':
        return await client.rpc('prompt.submit', session_id=payload['session_id'],
            input_id=payload['input_id'], text=payload['text'], finite=True)
    if operation == 'inspect':
        receipt = None
        if payload.get('admission_id'):
            receipt = await client.rpc('prompt.receipt', session_id=payload['session_id'],
                admission_id=payload['admission_id'], include_result=True)
        replay = None
        if payload.get('replay_epoch') is not None:
            replay = await client.rpc('session.events.since', session_id=payload['session_id'],
                replay_epoch=payload['replay_epoch'], last_sequence=payload['last_sequence'])
        return {'snapshot': snapshot, 'receipt': receipt, 'replay': replay}
    if operation != 'cancel':
        raise ValueError('Unsupported operation')
    # Refresh before each generation-fenced attempt. Never re-submit the prompt.
    for _ in range(2):
        receipt = await client.rpc('prompt.receipt', session_id=payload['session_id'],
            admission_id=payload['admission_id'], include_result=True)
        if receipt.get('status') == 'terminal':
            return {'acknowledged': False, 'receipt': receipt, 'snapshot': snapshot}
        try:
            acknowledgment = await client.rpc('session.interrupt', session_id=payload['session_id'],
                execution_generation=snapshot['execution_generation'])
            return {'acknowledged': True, 'acknowledgment': acknowledgment}
        except Exception as error:
            if str(error) != 'stale_generation':
                raise
            snapshot = await client.rpc('session.resume', session_id=payload['session_id'])
    return {'acknowledged': False, 'reason': 'stale_generation'}


def main():
    source, workspace = sys.argv[1:]
    sys.path.insert(0, str(Path(source).resolve(strict=True)))
    import hermes_bootstrap  # noqa: F401: installed dependency bootstrap, not ambient site packages
    from hermes_cli.gateway_client import connect_gateway
    raw = sys.stdin.buffer.read(16385)
    if len(raw) > 16384:
        raise ValueError('Request too large')
    payload = json.loads(raw)
    async def run():
        async with connect_gateway(max_size=2097152) as client:
            return await request(client, payload.pop('operation'), payload, workspace)
    try:
        result = asyncio.run(run())
        print(json.dumps(result, ensure_ascii=False))
    except Exception:
        # No raw exception bodies: provider errors can include secrets/response contents.
        print(json.dumps({'error': 'Hermes RPC outcome unknown; inspect original session'}))
        raise SystemExit(1)


if __name__ == '__main__':
    main()
