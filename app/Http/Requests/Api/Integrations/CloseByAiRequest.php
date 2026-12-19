<?php

namespace App\Http\Requests\Api\Integrations;

use App\Actions\Atendimento\CloseConversation;
use App\Support\AiClosingReasons;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CloseByAiRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in(AiClosingReasons::apiKeys())],
            'summary' => ['required', 'string', 'max:'.CloseConversation::SUMMARY_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Informe o motivo do fechamento.',
            'reason.string' => 'Motivo inválido.',
            'reason.in' => 'Motivo inválido.',
            'summary.required' => 'Informe o resumo do atendimento.',
            'summary.string' => 'O resumo deve ser uma string.',
            'summary.max' => 'O resumo pode ter no máximo 2000 caracteres.',
        ];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    public function summary(): string
    {
        return trim($this->string('summary')->toString());
    }
}
