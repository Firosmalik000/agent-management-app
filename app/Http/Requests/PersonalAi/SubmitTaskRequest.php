<?php

namespace App\Http\Requests\PersonalAi;

use Illuminate\Foundation\Http\FormRequest;

class SubmitTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['key' => ['required', 'uuid'], 'objective' => ['required', 'string', 'max:2000'],
            'user_id' => ['prohibited'], 'device_id' => ['prohibited'], 'status' => ['prohibited']];
    }
}
