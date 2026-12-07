<?php

namespace App\Http\Requests\PersonalAi;

use Illuminate\Foundation\Http\FormRequest;

class EnrollDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100'], 'user_id' => ['prohibited'],
            'token' => ['prohibited'], 'expires_at' => ['prohibited']];
    }
}
