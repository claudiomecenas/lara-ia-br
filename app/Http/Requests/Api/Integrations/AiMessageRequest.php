<?php

namespace App\Http\Requests\Api\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class AiMessageRequest extends FormRequest
{
    public const int BODY_MAX = 4000;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'wamid' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Informe o texto da mensagem.',
            'body.string' => 'O texto da mensagem deve ser uma string.',
            'body.max' => 'A mensagem pode ter no máximo 4000 caracteres.',
            'wamid.string' => 'O identificador da Meta deve ser uma string.',
            'wamid.max' => 'O identificador da Meta pode ter no máximo 100 caracteres.',
        ];
    }

    public function body(): string
    {
        return trim($this->string('body')->toString());
    }

    public function wamid(): ?string
    {
        $wamid = trim($this->string('wamid')->toString());

        return $wamid === '' ? null : $wamid;
    }
}
