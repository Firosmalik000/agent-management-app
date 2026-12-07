<?php

namespace App\Http\Requests\PersonalAi;

use Illuminate\Foundation\Http\FormRequest;

class ExchangePairingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Possession of the single-use code is checked atomically in the service.
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/D'],
            'name' => ['prohibited'], 'user_id' => ['prohibited'], 'token' => ['prohibited']];
    }
}
