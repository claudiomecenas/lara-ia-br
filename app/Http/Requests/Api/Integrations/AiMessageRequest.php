<?php

namespace App\Http\Requests\Api\Integrations;

use App\Enums\MessageType;
use App\Http\Middleware\EnsureIntegrationAccess;
use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Support\Ai\AiReplyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class AiMessageRequest extends FormRequest
{
    public const int BODY_MAX = 4000;

    /**
     * An unknown conversation answers 404 before the body is judged: `message_id` is only valid inside one.
     */
    protected function prepareForValidation(): void
    {
        Conversation::withSimulations()->findOrFail($this->conversationId());
    }

    /**
     * @return array<string, list<string|Exists>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'wamid' => ['nullable', 'string', 'max:100'],
            'message_id' => ['bail', 'required', 'integer', Rule::exists('messages', 'id')
                ->where('conversation_id', $this->conversationId())
                ->where('type', MessageType::Inbound->value)],
            'input_tokens' => ['nullable', 'integer', 'min:0'],
            'output_tokens' => ['nullable', 'integer', 'min:0'],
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
            'message_id.required' => 'Informe a mensagem do lead que a resposta atende.',
            'message_id.integer' => 'A mensagem informada não é do lead desta conversa.',
            'message_id.exists' => 'A mensagem informada não é do lead desta conversa.',
            'input_tokens.integer' => 'Os tokens de entrada devem ser um número inteiro.',
            'input_tokens.min' => 'Os tokens de entrada não podem ser negativos.',
            'output_tokens.integer' => 'Os tokens de saída devem ser um número inteiro.',
            'output_tokens.min' => 'Os tokens de saída não podem ser negativos.',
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

    /**
     * What the reply answers and spent, and the access key of the call (null when it came by the secret of the API).
     */
    public function context(): AiReplyContext
    {
        $key = $this->attributes->get(EnsureIntegrationAccess::ATTRIBUTE);

        return new AiReplyContext(
            leadMessageId: $this->integer('message_id'),
            accessKeyId: $key instanceof AiAccessKey ? $key->id : null,
            inputTokens: $this->filled('input_tokens') ? $this->integer('input_tokens') : null,
            outputTokens: $this->filled('output_tokens') ? $this->integer('output_tokens') : null,
        );
    }

    private function conversationId(): int
    {
        return (int) $this->route('conversation');
    }
}
