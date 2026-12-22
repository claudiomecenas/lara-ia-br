<?php

use App\Enums\AiFunction;
use App\Enums\SegmentStatus;
use App\Support\Ai\Segment;
use App\Support\Ai\SegmentCatalog;

function deliverySegment(): Segment
{
    return SegmentCatalog::find('delivery-de-comida') ?? throw new RuntimeException('The delivery segment left the catalog.');
}

it('is the only tested segment of the catalog', function () {
    $tested = array_filter(SegmentCatalog::all(), fn (Segment $segment): bool => $segment->status === SegmentStatus::Tested);

    expect(array_values(array_column($tested, 'name')))->toBe(['Delivery de comida']);
});

it('is built from its own text, not from the common one of the drafts', function () {
    expect(deliverySegment()->prompt)
        ->toBe(trim((string) file_get_contents(resource_path('ai/segments/delivery-de-comida.md'))))
        ->and(deliverySegment()->suggestedFunctions)->toBe([AiFunction::Sale]);
});

it('conducts the five pieces of the order and asks about each of them', function (string $inThePrompt, string $inTheQuestions) {
    expect(deliverySegment()->prompt)->toContain($inThePrompt)
        ->and(implode("\n", deliverySegment()->qualifyingQuestions))->toMatch($inTheQuestions);
})->with([
    'items' => ['**Itens**', '/itens/iu'],
    'quantity' => ['**Quantidade**', '/quantidade/iu'],
    'remarks' => ['**Observações**', '/observação/iu'],
    'address or pickup' => ['**Endereço ou retirada**', '/entregar.*retirar.*endereço/iu'],
    'payment' => ['**Forma de pagamento**', '/forma de pagamento/iu'],
]);

it('hands the summarized order to the team, to be checked and prepared', function () {
    expect(deliverySegment()->prompt)
        ->toContain('`action` `handoff`')
        ->toContain('com o pedido resumido')
        ->toContain('para conferência e preparo')
        ->toContain('"pedido pronto para conferência"');
});

it('brings examples of turns, with replies that fit the limit of a message', function () {
    preg_match_all('/^Você: "(.+)"$/mu', deliverySegment()->prompt, $replies);

    expect(count($replies[1]))->toBeGreaterThanOrEqual(3)
        ->and(array_filter($replies[1], fn (string $reply): bool => mb_strlen($reply) > 600))->toBe([])
        // The fixed part forbids opening with a word of approval.
        ->and(array_filter($replies[1], fn (string $reply): bool => preg_match('/^(perfeito|ótimo|entendi|anotado|combinado|certo|claro)\b/iu', $reply) === 1))->toBe([]);
});
