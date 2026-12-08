<?php

namespace App\Http\Requests\PersonalAi;

use App\Services\PersonalAi\Foundation;
use Illuminate\Foundation\Http\FormRequest;

class TaskDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Service authenticates bearer and fences owner/device/attempt atomically.
    }

    public function rules(): array
    {
        $operation = $this->route('operation');
        $rules = ['attempt_id' => ['required', 'uuid']];
        if ($operation === 'progress') {
            return $rules + ['sequence' => ['required', 'integer', 'min:1', 'max:512'], 'kind' => ['required', 'in:response_delta,activity'], 'text' => ['present', 'string', 'max:4096']];
        }
        if ($operation === 'event') {
            return $rules + ['event_id' => ['required', 'uuid'], 'kind' => ['required', 'in:started,heartbeat,interrupted,cancel_acknowledged']];
        }
        if ($operation === 'checkpoint') {
            return $rules + ['revision' => ['required', 'integer', 'min:1', 'max:1000000'], 'text' => ['required', 'string', 'max:1000']];
        }
        if (in_array($operation, ['session', 'lease'], true)) {
            return $rules + ['session_id' => ['required', 'string', 'max:128', 'regex:/\Alocal-[A-Za-z0-9_-]{1,122}\z/D']];
        }
        if (in_array($operation, ['completion', 'result'], true)) {
            return $rules + ['key' => ['required', 'uuid'], 'status' => ['required', 'in:succeeded,failed'], 'text' => ['required', 'string', 'max:'.($operation === 'result' ? Foundation::RESULT_BYTES : 1000)]];
        }

        return ['key' => ['required', 'uuid'], 'task_id' => ['sometimes', 'uuid']];
    }
}
