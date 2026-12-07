<?php

namespace App\Http\Requests\PersonalAi;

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
        if ($operation === 'event') {
            return $rules + ['event_id' => ['required', 'uuid'], 'kind' => ['required', 'in:started,heartbeat,interrupted']];
        }
        if ($operation === 'checkpoint') {
            return $rules + ['revision' => ['required', 'integer', 'min:1', 'max:1000000'], 'text' => ['required', 'string', 'max:1000']];
        }
        if ($operation === 'completion') {
            return $rules + ['key' => ['required', 'uuid'], 'status' => ['required', 'in:succeeded,failed'], 'text' => ['required', 'string', 'max:1000']];
        }

        return ['key' => ['required', 'uuid']];
    }
}
