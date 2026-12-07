<?php

namespace App\Http\Requests\PersonalAi;

use Illuminate\Foundation\Http\FormRequest;

class CapabilitiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Device identity is resolved from bearer under the service transaction.
    }

    public function rules(): array
    {
        return [
            'report' => ['required', 'array:protocol,os,architecture,python,execution_enabled,capabilities,credential_backend'],
            'report.protocol' => ['required', 'integer', 'in:1'],
            'report.os' => ['required', 'string', 'in:Linux,Windows,Darwin'],
            'report.architecture' => ['required', 'string', 'max:40', 'regex:/\A[a-zA-Z0-9_-]+\z/D'],
            'report.python' => ['required', 'string', 'max:40', 'regex:/\A[0-9]+\.[0-9]+\.[0-9]+\z/D'],
            'report.execution_enabled' => ['required', 'boolean', 'declined'],
            'report.capabilities' => ['required', 'array', 'max:3'],
            'report.capabilities.*' => ['required', 'string', 'distinct', 'in:heartbeat,durable_outbox,reconciliation'],
            'report.credential_backend' => ['required', 'in:posix-private-file,windows-credential-manager,unsupported'],
        ];
    }
}
