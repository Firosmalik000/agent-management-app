<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Services\PersonalAi\Combos;
use App\Services\PersonalAi\Resources;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ComboController extends Controller
{
    public function index(Request $request, Combos $combos, Resources $resources): Response
    {
        $owner = $request->user()->id;

        return Inertia::render('combos/index', [
            'combos' => $combos->listing($owner),
            'templates' => $combos->templates(),
            'models' => $resources->models($owner),
            'accounts' => $resources->accounts($owner),
            'combosSchemaReady' => $combos->hasTable(),
        ]);
    }

    public function store(Request $request, Combos $combos): RedirectResponse
    {
        $combos->save($request->user()->id, $this->validated($request));

        return back();
    }

    public function update(Request $request, Combos $combos, string $combo): RedirectResponse
    {
        $combos->save($request->user()->id, $this->validated($request), $combo);

        return back();
    }

    public function duplicate(Request $request, Combos $combos, string $combo): RedirectResponse
    {
        $combos->duplicate($request->user()->id, $combo);

        return back();
    }

    public function destroy(Request $request, Combos $combos, string $combo): RedirectResponse
    {
        $combos->delete($request->user()->id, $combo);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'template_key' => ['sometimes', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'strategy' => ['required', 'string', 'in:'.implode(',', Combos::STRATEGIES)],
            'primary_model_id' => ['nullable', 'uuid'],
            'fallback_model_ids' => ['sometimes', 'array', 'max:8'],
            'fallback_model_ids.*' => ['uuid', 'distinct'],
            'account_id' => ['nullable', 'uuid'],
            'reasoning_mode' => ['required', 'string', 'in:'.implode(',', Combos::REASONING_MODES)],
            'reasoning_effort' => ['nullable', 'string', 'in:low,medium,high,xhigh,max'],
            'required_capabilities' => ['sometimes', 'array', 'max:6'],
            'required_capabilities.*' => ['in:text,code,vision,files,audio,tools', 'distinct'],
            'cost_policy' => ['sometimes', 'string', 'in:'.implode(',', Combos::COST_POLICIES)],
            'context_budget' => ['sometimes', 'integer', 'min:512', 'max:8000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }
}
