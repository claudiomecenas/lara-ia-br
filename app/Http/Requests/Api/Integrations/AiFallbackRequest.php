<?php

namespace App\Http\Requests\Api\Integrations;

use App\Services\Ai\AiFallbackIncident;
use Illuminate\Foundation\Http\FormRequest;

class AiFallbackRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'feature' => ['required', 'string', 'max:60'],
            'provider' => ['required', 'string', 'max:60'],
            'reason' => ['required', 'string', 'max:1000'],
            'status' => ['nullable', 'integer', 'min:100', 'max:599'],
            'paused' => ['required', 'boolean'],
            'fallback_failed' => ['required', 'boolean'],
            'fallback_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'feature.required' => 'Informe o recurso da IA.',
            'feature.max' => 'O recurso pode ter no máximo 60 caracteres.',
            'provider.required' => 'Informe o provedor que falhou.',
            'provider.max' => 'O provedor pode ter no máximo 60 caracteres.',
            'reason.required' => 'Informe o motivo da falha.',
            'reason.max' => 'O motivo pode ter no máximo 1000 caracteres.',
            'status.integer' => 'O status deve ser um número inteiro.',
            'status.min' => 'O status deve ser um código HTTP válido.',
            'status.max' => 'O status deve ser um código HTTP válido.',
            'paused.required' => 'Informe se o provedor foi pausado.',
            'paused.boolean' => 'O campo paused deve ser verdadeiro ou falso.',
            'fallback_failed.required' => 'Informe se a IA de Fallback também falhou.',
            'fallback_failed.boolean' => 'O campo fallback_failed deve ser verdadeiro ou falso.',
            'fallback_reason.max' => 'O motivo da IA de Fallback pode ter no máximo 1000 caracteres.',
        ];
    }

    public function incident(): AiFallbackIncident
    {
        return new AiFallbackIncident(
            feature: $this->string('feature')->toString(),
            provider: $this->string('provider')->toString(),
            reason: $this->string('reason')->toString(),
            status: $this->filled('status') ? $this->integer('status') : null,
            paused: $this->boolean('paused'),
            fallbackFailed: $this->boolean('fallback_failed'),
            fallbackReason: $this->filled('fallback_reason') ? $this->string('fallback_reason')->toString() : null,
        );
    }
}
