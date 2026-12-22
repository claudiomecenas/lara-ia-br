<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Messages\TextBlock;
use App\Support\Ai\AiSettings;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ClaudeConversationSummarizer implements ConversationSummarizer
{
    private const int MAX_TOKENS = 600;

    public function __construct(private Client $client, private string $model) {}

    public function summarize(string $transcript): string
    {
        try {
            $message = $this->client->messages->create(
                model: $this->model,
                maxTokens: self::MAX_TOKENS,
                system: [['type' => 'text', 'text' => self::systemPrompt()]],
                messages: [['role' => 'user', 'content' => [['type' => 'text', 'text' => $transcript]]]],
                outputConfig: ['effort' => 'low'],
            );
        } catch (Throwable $exception) {
            Log::warning('Falha ao gerar sugestão de resumo pela IA', ['model' => $this->model, 'error' => $exception->getMessage()]);

            throw new SummaryUnavailable($exception->getMessage(), previous: $exception);
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text = trim($block->text);
                break;
            }
        }

        if ($text === '') {
            throw new SummaryUnavailable('Resposta vazia do modelo');
        }

        return $text;
    }

    public static function systemPrompt(): string
    {
        $aiName = AiSettings::name();

        return <<<PROMPT
Você resume atendimentos de uma empresa para a equipe comercial.
Receberá a transcrição de uma conversa de WhatsApp entre o cliente, a IA de pré-atendimento (que aparece como "{$aiName}") e os atendentes.
Escreva um resumo em português, em até cinco linhas, cobrindo nesta ordem:
1. Demanda: o que o cliente pediu, com datas, quantidades e os detalhes que importam.
2. Situação final: contratou, desistiu, ficou de responder, ou outro desfecho.
3. Pendências ou combinados importantes (pagamento, horários, contrato).
Não invente dados que não estejam na conversa. Não use saudações nem comentários sobre a transcrição.
PROMPT;
    }
}
