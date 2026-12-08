<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\ResourceRequest;
use App\Services\PersonalAi\Resources;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResourceController extends Controller
{
    public function index(Request $request, Resources $resources, string $kind): Response
    {
        $owner = $request->user()->id;

        return Inertia::render('resources/index', [
            'kind' => $kind,
            'providers' => $resources->providers($owner),
            'accounts' => $kind === 'accounts' ? $resources->accounts($owner) : [],
            'models' => $kind === 'models' ? $resources->models($owner) : [],
            'catalog' => $resources->catalog(),
            'poolSchemaReady' => $resources->hasPoolColumns(),
        ]);
    }

    public function store(ResourceRequest $request, Resources $resources, string $kind): RedirectResponse
    {
        $resources->save($request->user()->id, $kind, $request->validated());

        return back();
    }

    public function update(ResourceRequest $request, Resources $resources, string $kind, string $resource): RedirectResponse
    {
        $resources->save($request->user()->id, $kind, $request->validated(), $resource);

        return back();
    }

    public function existing(Request $request, Resources $resources): RedirectResponse
    {
        $resources->registerExisting($request->user()->id);

        return back();
    }

    public function defaultModel(Request $request, Resources $resources, string $model): RedirectResponse
    {
        $resources->setDefault($request->user()->id, $model);

        return back();
    }

    public function favoriteModel(Request $request, Resources $resources, string $model): RedirectResponse
    {
        $resources->toggleFavoriteModel($request->user()->id, $model);

        return back();
    }

    public function defaultAccount(Request $request, Resources $resources, string $account): RedirectResponse
    {
        $resources->setDefaultAccount($request->user()->id, $account);

        return back();
    }

    public function destroy(Request $request, Resources $resources, string $kind, string $resource): RedirectResponse
    {
        $resources->delete($request->user()->id, $kind, $resource);

        return back();
    }

    public function discover(Request $request, Resources $resources): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['prohibited'],
            'api_key' => ['prohibited'],
            'refresh_token' => ['prohibited'],
            'credentials' => ['prohibited'],
            'providers' => ['sometimes', 'array', 'max:20'],
            'providers.*.name' => ['required', 'string', 'max:100'],
            'providers.*.family' => ['required', 'string', 'max:40'],
            'accounts' => ['sometimes', 'array', 'max:40'],
            'accounts.*.label' => ['required', 'string', 'max:100'],
            'accounts.*.provider_family' => ['required', 'string', 'max:40'],
            'accounts.*.auth_method' => ['required', 'string', 'max:40'],
            'accounts.*.external_ref' => ['nullable', 'string', 'max:80'],
            'accounts.*.email' => ['nullable', 'string', 'max:160'],
            'accounts.*.plan_type' => ['nullable', 'string', 'max:40'],
            'accounts.*.auth_status' => ['nullable', 'string', 'max:40'],
            'accounts.*.availability' => ['nullable', 'string', 'max:40'],
            'accounts.*.is_default' => ['sometimes', 'boolean'],
            'accounts.*.usage_snapshot' => ['nullable', 'array'],
            'models' => ['sometimes', 'array', 'max:60'],
            'models.*.name' => ['required', 'string', 'max:100'],
            'models.*.provider_family' => ['required', 'string', 'max:40'],
            'models.*.model_key' => ['required', 'string', 'max:120', 'regex:/\A[a-zA-Z0-9_.:\/\-]+\z/D'],
            'models.*.execution_surface' => ['nullable', 'string', 'in:hermes_codex_text,codex_exec_cli,antigravity_cli,catalog_only'],
            'models.*.reasoning_efforts' => ['nullable', 'array', 'max:10'],
            'models.*.reasoning_efforts.*' => ['string', 'max:24'],
            'models.*.default_reasoning_effort' => ['nullable', 'string', 'max:24'],
        ]);

        $resources->syncDiscovered($request->user()->id, $data);

        return back();
    }
}
