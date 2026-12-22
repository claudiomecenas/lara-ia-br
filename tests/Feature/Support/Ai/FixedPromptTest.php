<?php

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\PromptBuilder;
use App\Support\Ai\SegmentCatalog;

const PERSUASION_RULE = 'Promoção, prazo, vaga, desconto ou depoimento só podem ser usados se estiverem no Conhecimento ou no texto da empresa, e do jeito que estão lá. Nunca invente escassez, desconto nem depoimento';

function fixedPrompt(): string
{
    return (string) file_get_contents(resource_path('ai/fixed.md'));
}

it('carries each protected rule', function (string $excerpt) {
    expect(fixedPrompt())->toContain($excerpt);
})->with([
    'json format' => '{ "reply": string, "action": "none" | "handoff" | "close", "reason": "price" | "disrespect" | "other" | null, "summary": string | null, "language": string }',
    'only json' => 'Responda sempre e somente com um objeto JSON',
    'action none and the others' => '`none` para seguir conversando; `handoff` para passar à equipe; `close` para encerrar sem passar à equipe',
    'reason price' => '`action` `close`, `reason` `price`',
    'reason disrespect' => '`action` `close`, `reason` `disrespect`',
    'reason other' => '`action` `close`, `reason` `other`',
    'handoff with a farewell' => 'Toda transferência tem despedida.',
    'message limit' => 'Você tem um número limitado de mensagens por conversa (`ai_messages`).',
    'last message' => 'Com `remaining` 1, esta é a sua última mensagem',
    'disrespect' => 'Na primeira ofensa, diga com calma e firmeza que esse tipo de tratamento não é aceito',
    'summary note' => 'Vai em `summary` quando `action` é `handoff` ou `close`.',
    'persuasion' => PERSUASION_RULE,
    'knowledge as the only source' => 'A seção "Conhecimento ensinado pela equipe" é a sua única fonte de fatos da empresa',
    'point not filled in yet' => 'Trecho com "[completar]", no Conhecimento ou na seção "A empresa", ainda não foi preenchido pela equipe',
    'failed reply is not read' => 'marcada com envio falho (`delivery_status` `failed`) não chegou ao lead. Nunca a trate como lida',
]);

it('keeps the whole fixed part, persuasion rule included, in every combination of the catalog', function () {
    $functions = [[], [AiFunction::Sdr], [AiFunction::Sale], [AiFunction::Sdr, AiFunction::Sale]];
    $segments = [null, ...array_column(SegmentCatalog::all(), 'id')];
    $fixed = null;

    foreach ($segments as $segment) {
        foreach (AiTone::cases() as $tone) {
            foreach (AiAddress::cases() as $address) {
                foreach (AiEmoji::cases() as $emoji) {
                    foreach (AiReplyLength::cases() as $length) {
                        foreach ($functions as $on) {
                            $prompt = PromptBuilder::build(new AiConfiguration(
                                segment: $segment,
                                tone: $tone,
                                address: $address,
                                emoji: $emoji,
                                length: $length,
                                functions: $on,
                                companyText: 'Pizzaria Inventada',
                            ));

                            $fixed ??= substr($prompt, 0, (int) strpos($prompt, "\n## A empresa\n"));

                            if (! str_starts_with($prompt, $fixed) || substr_count($prompt, PERSUASION_RULE) !== 1) {
                                $this->fail("The fixed part changed with the segment [{$segment}].");
                            }
                        }
                    }
                }
            }
        }
    }

    expect($fixed)->toContain(PERSUASION_RULE)->toContain('## Formato da resposta');
});

it('says nothing of the invented school of the old prompt', function () {
    expect(preg_match('/escola|matr[ií]cula|professor|\baulas?\b|\bcursos?\b|\bturmas?\b|estudar|bras[ií]lia/iu', fixedPrompt()))->toBe(0);
});

it('has no cut title nor placeholder of the turn', function () {
    preg_match_all('/\{\{.*?\}\}/', fixedPrompt(), $found);

    expect(fixedPrompt())->not->toContain(PromptBuilder::KNOWLEDGE_TITLE)->not->toContain(PromptBuilder::CONVERSATION_TITLE)
        ->and(array_values(array_unique($found[0])))->toEqualCanonicalizing(['{{ai.name}}', '{{ai.google_reviews_url}}', '{{ai.business_hours}}']);
});
