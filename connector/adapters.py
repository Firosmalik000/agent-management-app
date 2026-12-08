"""Universal execution adapter catalog and deterministic DAG workflow planner."""
from pathlib import Path
import shutil


TOOL_BINARIES = {
    'ffmpeg': 'ffmpeg',
    'imagemagick': 'magick',
    'ghostscript': 'gs',
    'git': 'git',
    'chrome': 'google-chrome',
}


def discover_adapters(hermes_available=False, codex_available=False, agy_available=False, mcp_servers=None, which_fn=shutil.which):
    """Report supported execution adapters with explicit safety and gating boundaries."""
    mcp_list = list(mcp_servers or [])
    adapters = [
        {
            'key': 'hermes_text',
            'label': 'Hermes Reasoning & Planner',
            'category': 'text_reasoning',
            'surface': 'hermes_isolated',
            'available': bool(hermes_available),
            'status': 'ready' if hermes_available else 'unavailable',
            'requires_approval': False,
            'supports_parallel': True,
            'writes_workspace': False,
            'paid_fallback': False,
            'notes': 'Isolated Linux orchestration & bounded reasoning without shell.',
        },
        {
            'key': 'codex_exec_cli',
            'label': 'Codex Native Coding Agent',
            'category': 'native_coding_agent',
            'surface': 'codex_cli',
            'available': bool(codex_available),
            'status': 'ready' if codex_available else 'unavailable',
            'requires_approval': True,
            'supports_parallel': False,
            'writes_workspace': True,
            'paid_fallback': False,
            'notes': 'Reads/edits authorized project workspace via sandboxed Codex CLI.',
        },
        {
            'key': 'antigravity_cli',
            'label': 'Antigravity Native Agent',
            'category': 'native_coding_agent',
            'surface': 'antigravity_cli',
            'available': bool(agy_available),
            'status': 'ready' if agy_available else 'unavailable',
            'requires_approval': True,
            'supports_parallel': False,
            'writes_workspace': True,
            'paid_fallback': False,
            'notes': 'Gemini-backed native CLI execution with workspace isolation.',
        },
        {
            'key': 'local_media_tools',
            'label': 'Deterministic Local Media & Document Tools',
            'category': 'local_deterministic_tool',
            'surface': 'local_binary',
            'available': bool(which_fn(TOOL_BINARIES['ffmpeg']) or which_fn(TOOL_BINARIES['imagemagick']) or which_fn(TOOL_BINARIES['ghostscript'])),
            'status': 'ready' if (which_fn(TOOL_BINARIES['ffmpeg']) or which_fn(TOOL_BINARIES['imagemagick']) or which_fn(TOOL_BINARIES['ghostscript'])) else 'unavailable',
            'tools': {name: bool(which_fn(binary)) for name, binary in TOOL_BINARIES.items()},
            'requires_approval': False,
            'supports_parallel': True,
            'writes_workspace': False,
            'paid_fallback': False,
            'notes': 'Local FFmpeg, ImageMagick, Ghostscript artifact conversion and validation.',
        },
        {
            'key': 'mcp_tools',
            'label': 'Connected MCP Tooling',
            'category': 'mcp_integration',
            'surface': 'mcp_stdio',
            'available': len(mcp_list) > 0,
            'status': 'ready' if mcp_list else 'unavailable',
            'servers': mcp_list,
            'requires_approval': False,
            'supports_parallel': True,
            'writes_workspace': False,
            'paid_fallback': False,
            'notes': 'Discovered local MCP servers such as figcraft or lerd.',
        },
        {
            'key': 'google_creative_ecosystem',
            'label': 'Google Creative Surfaces (Flow / Veo / Nano Banana / NotebookLM)',
            'category': 'creative_generation',
            'surface': 'browser_assisted',
            'available': False,
            'status': 'gated_external_web',
            'requires_approval': True,
            'supports_parallel': False,
            'writes_workspace': False,
            'paid_fallback': False,
            'notes': 'No official CLI/non-paid API detected locally; never scrapes browser cookies or bypasses auth/CAPTCHA. Produces prompts, storyboards, and owner handoff brief.',
        },
    ]
    return adapters


def build_workflow_plan(objective, adapters=None, matched_skills=None, has_workspace=False):
    """Decompose an objective into a dependency-aware DAG of child workflow steps."""
    text = (objective or '').strip()
    lower = text.lower()
    skill_slugs = [item.get('slug') for item in (matched_skills or []) if item.get('slug')]
    available_map = {item['key']: item for item in (adapters or [])}

    is_coding = has_workspace or any(k in lower for k in ('code', 'laravel', 'react', 'bug', 'refactor', 'test', 'endpoint', 'migration', 'ui', 'page'))
    is_creative = any(k in lower for k in ('image', 'video', 'poster', 'banner', 'slide', 'audio', 'brand', 'design', 'veo', 'nano banana', 'flow'))
    is_research = any(k in lower for k in ('research', 'compare', 'audit', 'analyze', 'analysis', 'plan', 'report', 'summary', 'summarize'))

    steps = [
        {
            'step_key': 'understand-and-brief',
            'title': 'Understand objective & assemble context',
            'description': 'Analyze intent, bind relevant memories and skills, and emit a structured execution brief.',
            'capability': 'text_reasoning',
            'adapter_key': 'hermes_text',
            'skill_slugs': skill_slugs[:2],
            'depends_on': [],
            'parallel_group': None,
            'requires_workspace_write': False,
            'requires_approval': False,
            'expected_artifact_type': 'markdown',
        },
    ]

    artifact_source = 'understand-and-brief'
    if is_research:
        steps.append({
            'step_key': 'research-synthesis',
            'title': 'Research & structured analysis',
            'description': 'Gather workspace facts or analytical evidence into a reusable markdown report.',
            'capability': 'text_reasoning',
            'adapter_key': 'hermes_text',
            'skill_slugs': skill_slugs[:2],
            'depends_on': ['understand-and-brief'],
            'parallel_group': 'branch-a',
            'requires_workspace_write': False,
            'requires_approval': False,
            'expected_artifact_type': 'document',
        })
        artifact_source = 'research-synthesis'

    if is_creative:
        creative_adapter = 'local_media_tools' if available_map.get('local_media_tools', {}).get('available') else 'google_creative_ecosystem'
        steps.append({
            'step_key': 'creative-asset-prep',
            'title': 'Prepare creative prompt & media artifacts',
            'description': 'Generate structured storyboard/prompt specs or transform local media artifacts safely.',
            'capability': 'creative_generation',
            'adapter_key': creative_adapter,
            'skill_slugs': [s for s in skill_slugs if s in ('creative-studio', 'content-suite', 'frontend-craft')] or skill_slugs[:1],
            'depends_on': ['understand-and-brief'],
            'parallel_group': 'branch-b' if is_research else None,
            'requires_workspace_write': False,
            'requires_approval': creative_adapter == 'google_creative_ecosystem',
            'expected_artifact_type': 'image' if creative_adapter == 'local_media_tools' else 'markdown',
        })

    if is_coding:
        coding_adapter = 'codex_exec_cli' if available_map.get('codex_exec_cli', {}).get('available') else (
            'antigravity_cli' if available_map.get('antigravity_cli', {}).get('available') else 'hermes_text'
        )
        steps.append({
            'step_key': 'workspace-implementation',
            'title': 'Implement changes in authorized workspace',
            'description': 'Apply focused changes in the workspace under single-writer workspace lock.',
            'capability': 'native_coding_agent',
            'adapter_key': coding_adapter,
            'skill_slugs': skill_slugs,
            'depends_on': [artifact_source],
            'parallel_group': None,
            'requires_workspace_write': True,
            'requires_approval': True,
            'expected_artifact_type': 'code',
        })
        artifact_source = 'workspace-implementation'

    verify_deps = [s['step_key'] for s in steps if s['step_key'] != 'understand-and-brief'] or ['understand-and-brief']
    steps.append({
        'step_key': 'quality-gate-delivery',
        'title': 'Verify quality gate & package deliverables',
        'description': 'Check outputs, record verification evidence, and summarize reusable lessons.',
        'capability': 'verification',
        'adapter_key': 'hermes_text',
        'skill_slugs': [s for s in skill_slugs if s == 'code-quality'] or skill_slugs[:1],
        'depends_on': verify_deps,
        'parallel_group': None,
        'requires_workspace_write': False,
        'requires_approval': False,
        'expected_artifact_type': 'markdown',
    })

    return {
        'objective_summary': text[:180],
        'steps': steps,
        'budget': {
            'max_steps': max(len(steps), 4),
            'max_parallel': 2,
            'max_model_calls': 8,
            'max_seconds': 300,
        },
        'zero_paid_fallback': True,
    }


def validate_safe_local_tool_path(workspace_root, candidate_path):
    """Ensure local deterministic tools only touch files inside an authorized workspace."""
    root = Path(workspace_root).resolve(strict=True)
    target = Path(candidate_path).resolve(strict=False)
    if not target.is_relative_to(root):
        raise PermissionError('Tool path escapes authorized workspace root')
    return target
