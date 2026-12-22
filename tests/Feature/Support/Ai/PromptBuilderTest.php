<?php

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Enums\SegmentStatus;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\PromptBuilder;
use App\Support\Ai\SegmentCatalog;

const SDR_TITLE = '## Função: SDR (qualificar o lead)';
const SALE_TITLE = '## Função: venda na conversa';

/**
 * @param  array<string, mixed>  $overrides
 */
function promptWith(array $overrides = []): string
{
    return PromptBuilder::build(new AiConfiguration(...[
        'name' => 'Lia Inventada',
        'segment' => 'outro-segmento',
        'functions' => [AiFunction::Sdr, AiFunction::Sale],
        'companyText' => 'Pizzaria Inventada, de massa fina.',
        'businessHours' => 'de terça a domingo, das 18h às 23h',
        'googleReviewsUrl' => 'https://example.com/avaliacoes',
        ...$overrides,
    ]));
}

it('puts each part once, in the order of the contract', function () {
    $prompt = promptWith();
    $parts = [
        'Você é Lia Inventada, assistente virtual que atende no WhatsApp desta empresa.',
        "\n## Formato da resposta\n",
        "\n## Segmento da empresa\n",
        (string) SegmentCatalog::find('outro-segmento')?->prompt,
        "\n## A empresa\n",
        'Pizzaria Inventada, de massa fina.',
        "\n## Estilo da conversa\n",
        "\n".SDR_TITLE."\n",
        "\n".SALE_TITLE."\n",
        "\n## Conhecimento ensinado pela equipe\n",
        "\n## Dados desta conversa\n",
    ];

    $positions = array_map(fn (string $part): int|false => strpos($prompt, $part), $parts);
    $sorted = $positions;
    sort($sorted);

    expect($positions)->not->toContain(false)->toBe($sorted);

    foreach ($parts as $part) {
        expect(substr_count($prompt, $part))->toBe(1, $part);
    }
});

it('has each cut title once, alone in its line, the knowledge first', function () {
    $prompt = promptWith();
    $titles = array_values(array_filter(
        explode("\n", $prompt),
        fn (string $line): bool => str_contains($line, PromptBuilder::KNOWLEDGE_TITLE) || str_contains($line, PromptBuilder::CONVERSATION_TITLE),
    ));

    expect($titles)->toBe(['## Conhecimento ensinado pela equipe', '## Dados desta conversa']);
});

it('leaves exactly the six placeholders of the turn, all below the first cut title', function () {
    $prompt = promptWith();
    preg_match_all('/\{\{.*?\}\}/', $prompt, $found);

    expect($found[0])->toBe(['{{knowledge}}', '{{contact_name}}', '{{ai_messages}}', '{{now}}', '{{previous}}', '{{history}}'])
        ->and(strstr($prompt, PromptBuilder::KNOWLEDGE_TITLE, before_needle: true))->not->toContain('{{');
});

it('fills the name, the business hours and the reviews link', function () {
    expect(promptWith())
        ->toContain('o atendimento humano funciona de terça a domingo, das 18h às 23h')
        ->toContain('os clientes contam como foi: https://example.com/avaliacoes')
        ->toContain('limite de mensagens da Lia Inventada');
});

it('says there is no reviews link when the company has none', function () {
    expect(promptWith(['googleReviewsUrl' => null]))
        ->toContain('os clientes contam como foi: (sem link configurado)')
        ->not->toContain('{{ai.');
});

it('builds the prompt of a company that saved nothing, without the empty parts', function (?string $segment) {
    $prompt = promptWith(['segment' => $segment, 'companyText' => " \n", 'functions' => []]);

    expect($prompt)
        ->toContain("\n## Estilo da conversa\n")
        ->toContain("\n## Dados desta conversa\n")
        ->not->toContain("\n## Segmento da empresa\n")
        ->not->toContain("\n## A empresa\n")
        ->not->toContain('## Função:');
})->with(['no segment' => null, 'segment out of the catalog' => 'segmento-que-saiu']);

it('writes a different excerpt for each value of the style', function (string $field, array $values) {
    $prompts = array_map(fn (BackedEnum $value): string => promptWith([$field => $value]), $values);

    expect(array_unique($prompts))->toHaveCount(count($values));

    // Only one line, the one of the changed list, tells two of these prompts apart.
    foreach (array_slice($prompts, 1) as $prompt) {
        expect(array_diff(explode("\n", $prompt), explode("\n", $prompts[0])))->toHaveCount(1);
    }
})->with([
    'tone' => ['tone', AiTone::cases()],
    'address' => ['address', AiAddress::cases()],
    'emoji' => ['emoji', AiEmoji::cases()],
    'length' => ['length', AiReplyLength::cases()],
]);

it('adds the excerpt of each function turned on', function (array $functions, bool $sdr, bool $sale) {
    $prompt = promptWith(['functions' => $functions]);

    expect(str_contains($prompt, SDR_TITLE))->toBe($sdr)
        ->and(str_contains($prompt, SALE_TITLE))->toBe($sale);
})->with([
    'only sdr' => [[AiFunction::Sdr], true, false],
    'only sale' => [[AiFunction::Sale], false, true],
    'both' => [[AiFunction::Sale, AiFunction::Sdr], true, true],
]);

it('ignores a function that is not available yet, even when it was stored', function (AiFunction $function) {
    expect(promptWith(['functions' => [AiFunction::Sdr, $function]]))->toBe(promptWith(['functions' => [AiFunction::Sdr]]));
})->with(array_values(array_filter(AiFunction::cases(), fn (AiFunction $function): bool => ! $function->isAvailable())));

it('sells only with the knowledge and hands the order over summed up', function () {
    expect(promptWith(['functions' => [AiFunction::Sale]]))
        ->toContain('use só o que está no Conhecimento ensinado pela equipe')
        ->toContain('**Apresentar**')
        ->toContain('**Tirar dúvida**')
        ->toContain('**Contornar objeção**')
        ->toContain('**Conduzir ao fechamento**')
        ->toContain('transfira para a equipe com o pedido resumido: `action` `handoff`');
});

it('has the generic segment in the catalog, as a draft', function () {
    $segment = SegmentCatalog::find('outro-segmento');

    expect($segment?->name)->toBe('Outro segmento')
        ->and($segment?->status)->toBe(SegmentStatus::Draft)
        ->and($segment?->prompt)->not->toBeEmpty()
        ->and($segment?->suggestedStyle)->toHaveKeys(['tone', 'address', 'emoji', 'length'])
        ->and($segment?->suggestedFunctions)->toBe([AiFunction::Sdr])
        ->and($segment?->qualifyingQuestions)->not->toBeEmpty()
        ->and($segment?->suggestedKnowledge)->toBe([])
        ->and(SegmentCatalog::find('nao-existe'))->toBeNull();
});
