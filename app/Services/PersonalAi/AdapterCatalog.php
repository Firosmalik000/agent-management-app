<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;

class AdapterCatalog
{
    public const ZERO_PAID_FALLBACK = true;

    public function catalog(int $owner): array
    {
        $models = collect((new Resources)->models($owner));
        $hasCodex = $models->contains(fn ($m) => ($m['family'] ?? '') === 'openai_codex' && ! empty($m['selectable']));
        $hasAntigravity = $models->contains(fn ($m) => ($m['family'] ?? '') === 'google_antigravity' && ! empty($m['selectable']));
        $devicesOnline = DB::table('ai_devices')
            ->where('user_id', $owner)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->exists();

        return [
            [
                'key' => 'hermes_text',
                'label' => 'Hermes Reasoning & Planner',
                'category' => 'text_reasoning',
                'surface' => 'hermes_isolated',
                'available' => true,
                'status' => 'ready',
                'requires_approval' => false,
                'supports_parallel' => true,
                'writes_workspace' => false,
                'paid_fallback' => false,
                'notes' => 'Primary orchestration, context synthesis, and deterministic verification.',
            ],
            [
                'key' => 'codex_exec_cli',
                'label' => 'Codex Native Coding Agent',
                'category' => 'native_coding_agent',
                'surface' => 'codex_cli',
                'available' => $hasCodex && $devicesOnline,
                'status' => $hasCodex ? ($devicesOnline ? 'ready' : 'device_offline') : 'unconfigured',
                'requires_approval' => true,
                'supports_parallel' => false,
                'writes_workspace' => true,
                'paid_fallback' => false,
                'notes' => 'Executes coding steps in an authorized workspace via paired local companion.',
            ],
            [
                'key' => 'antigravity_cli',
                'label' => 'Antigravity Native Agent',
                'category' => 'native_coding_agent',
                'surface' => 'antigravity_cli',
                'available' => $hasAntigravity && $devicesOnline,
                'status' => $hasAntigravity ? ($devicesOnline ? 'ready' : 'device_offline') : 'unconfigured',
                'requires_approval' => true,
                'supports_parallel' => false,
                'writes_workspace' => true,
                'paid_fallback' => false,
                'notes' => 'Gemini-powered coding & MCP steps via local agy 1.5.0 surface.',
            ],
            [
                'key' => 'local_media_tools',
                'label' => 'Local Media & Document Tools',
                'category' => 'local_deterministic_tool',
                'surface' => 'local_binary',
                'available' => $devicesOnline,
                'status' => $devicesOnline ? 'ready' : 'device_offline',
                'requires_approval' => false,
                'supports_parallel' => true,
                'writes_workspace' => false,
                'paid_fallback' => false,
                'notes' => 'Allowlisted local binaries (FFmpeg, ImageMagick, Ghostscript) on local artifacts.',
            ],
            [
                'key' => 'mcp_tools',
                'label' => 'Connected MCP Servers',
                'category' => 'mcp_integration',
                'surface' => 'mcp_stdio',
                'available' => $hasAntigravity && $devicesOnline,
                'status' => $hasAntigravity && $devicesOnline ? 'ready' : 'unavailable',
                'requires_approval' => false,
                'supports_parallel' => true,
                'writes_workspace' => false,
                'paid_fallback' => false,
                'notes' => 'Local MCP integrations such as figcraft and lerd.',
            ],
            [
                'key' => 'google_creative_ecosystem',
                'label' => 'Google Creative Surfaces (Flow / Veo / Nano Banana / NotebookLM)',
                'category' => 'creative_generation',
                'surface' => 'browser_assisted',
                'available' => false,
                'status' => 'gated_external_web',
                'requires_approval' => true,
                'supports_parallel' => false,
                'writes_workspace' => false,
                'paid_fallback' => false,
                'notes' => 'No non-cookie official CLI/API detected locally; produces storyboard/prompt handoff briefs without scraping cookies or bypassing auth.',
            ],
        ];
    }
}
