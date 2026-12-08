<?php

namespace App\Http\Requests\PersonalAi;

use App\Services\PersonalAi\Conversations;
use Illuminate\Foundation\Http\FormRequest;

class ConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        if ($this->routeIs('conversations.messages.store', 'chat.messages.store', 'chat.start')) {
            return [
                'key' => ['required', 'uuid'],
                'content' => ['required', 'string', 'max:'.Conversations::MESSAGE_CHARACTERS],
                'model_id' => [$this->routeIs('chat.start') ? 'nullable' : 'prohibited', 'uuid'],
                'combo_id' => [$this->routeIs('chat.start') ? 'nullable' : 'prohibited', 'uuid'],
                'reasoning_effort' => [$this->routeIs('chat.start') ? 'nullable' : 'prohibited', 'in:low,medium,high,xhigh,max'],
                'user_id' => ['prohibited'],
                'device_id' => ['prohibited'],
            ];
        }
        if ($this->isMethod('patch')) {
            return [
                'model_id' => ['nullable', 'uuid'],
                'combo_id' => ['nullable', 'uuid'],
                'reasoning_effort' => ['nullable', 'in:low,medium,high,xhigh,max'],
                'project_id' => ['nullable', 'uuid'],
                'intelligence_mode' => ['sometimes', 'in:economy,adaptive,maximum_quality,manual'],
                'autonomy_mode' => ['sometimes', 'in:strict,balanced,high'],
                'execution_device_id' => ['nullable', 'uuid'],
                'title' => ['sometimes', 'required', 'string', 'max:120'],
                'archived' => ['sometimes', 'required', 'boolean'],
            ];
        }

        return [
            'model_id' => ['nullable', 'uuid'],
            'combo_id' => ['nullable', 'uuid'],
            'reasoning_effort' => ['nullable', 'in:low,medium,high,xhigh,max'],
            'project_id' => ['nullable', 'uuid'],
            'key' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:120'],
        ];
    }
}
