<?php

namespace App\Http\Requests\Api\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class HandoffRequest extends FormRequest
{
    public const int SUMMARY_MAX = 4000;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['summary' => ['required', 'string', 'max:'.self::SUMMARY_MAX]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'summary.required' => 'Informe o resumo do atendimento.',
            'summary.string' => 'O resumo deve ser uma string.',
            'summary.max' => 'O resumo pode ter no máximo 4000 caracteres.',
        ];
    }

    public function summary(): string
    {
        return trim($this->string('summary')->toString());
    }
}
