<?php

namespace App\Http\Requests\PersonalAi;

use App\Services\PersonalAi\Resources;
use Illuminate\Foundation\Http\FormRequest;

class ResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $secrets = ['token' => ['prohibited'], 'api_key' => ['prohibited'], 'password' => ['prohibited'], 'credentials' => ['prohibited'], 'access_token' => ['prohibited'], 'refresh_token' => ['prohibited'], 'execution_key' => ['prohibited'], 'registry_key' => ['prohibited'], 'auth_status' => ['prohibited'], 'availability' => ['prohibited']];
        $kind = $this->route('kind');
        if ($kind === 'providers') {
            return $secrets + ['name' => ['required', 'string', 'max:100'], 'family' => ['required', 'in:'.implode(',', array_keys((new Resources)->catalog()))], 'enabled' => ['required', 'boolean']];
        }
        if ($kind === 'accounts') {
            return $secrets + ['label' => ['required', 'string', 'max:100'], 'provider_id' => ['required', 'uuid'], 'auth_method' => ['required', 'in:local_oauth,local_api_key,local_service,not_verified'], 'enabled' => ['required', 'boolean']];
        }

        return $secrets + ['name' => ['required', 'string', 'max:100'], 'provider_id' => ['required', 'uuid'], 'model_key' => ['required', 'string', 'max:120', 'regex:/\A[a-zA-Z0-9_.:\/\-]+\z/D'], 'capabilities' => ['present', 'array', 'max:6'], 'capabilities.*' => ['in:text,code,vision,files,audio,tools', 'distinct'], 'context_budget' => ['required', 'integer', 'min:512', 'max:8000'], 'enabled' => ['required', 'boolean']];
    }
}
