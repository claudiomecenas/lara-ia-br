<?php

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Enums\SegmentStatus;
use App\Filament\Resources\AiKnowledge\Schemas\AiKnowledgeForm;
use App\Support\Ai\Segment;
use App\Support\Ai\SegmentCatalog;
use Illuminate\Support\Str;

/**
 * The segments by name, as the two lists write them: the one of the owner (21) and the one of the roadmap (19).
 * Only the brand between parentheses in "hospedagem por temporada" is left out: no text of the catalog names one.
 *
 * @return list<string>
 */
function segmentNamesOfTheTwoLists(): array
{
    return [
        // The list of the owner, one segment for each item between semicolons.
        'Delivery de comida',
        'Restaurante com mesa',
        'Restaurante com mesa e delivery',
        'Hospedagem por temporada',
        'Pousadas, hotéis e resorts',
        'Escolas',
        'Escolas de artes marciais, de música e de artes',
        'Oficina mecânica',
        'Revenda de carros e motos',
        'Farmácia e drogaria',
        'Estética automotiva',
        'Funilaria',
        'Autopeças e equipadora de veículos',
        'Loja de roupas (atacado e varejo)',
        'Consultório médico',
        'Consultório odontológico',
        'Agência de turismo',
        'Barbearia',
        'Cabeleireiro',
        'Estúdio de massagens e cuidados',
        'Estúdio de tatuagem',
        // The list of the roadmap ("Revisão de 2026-12-21").
        'Advocacia',
        'Contabilidade',
        'Imobiliária',
        'Academia e personal trainer',
        'Pet shop e clínica veterinária',
        'Psicologia',
        'Nutrição',
        'Clínica de estética',
        'Salão de beleza e manicure',
        'Fotografia',
        'Buffet e eventos',
        'Floricultura',
        'Ótica',
        'Autoescola',
        'Curso de idiomas',
        'Assistência técnica de celular',
        'Materiais de construção',
        'Energia solar',
        'Corretora de seguros',
    ];
}

/**
 * Every text a segment puts in the prompt, on the screen or in the knowledge of the company.
 */
function textsOfSegment(Segment $segment): string
{
    return implode("\n", [
        $segment->name,
        $segment->prompt,
        ...$segment->qualifyingQuestions,
        ...array_column($segment->suggestedKnowledge, 'title'),
        ...array_column($segment->suggestedKnowledge, 'content'),
    ]);
}

it('has the 40 segments of the two lists and the generic one, with unique names and ids', function () {
    $names = array_column(SegmentCatalog::all(), 'name');
    $ids = array_column(SegmentCatalog::all(), 'id');

    expect(segmentNamesOfTheTwoLists())->toHaveCount(40)
        ->and($names)->toHaveCount(41)
        ->and($names)->toEqualCanonicalizing([...segmentNamesOfTheTwoLists(), 'Outro segmento'])
        ->and(array_unique($names))->toHaveCount(41)
        ->and(array_unique($ids))->toHaveCount(41);

    foreach (SegmentCatalog::all() as $segment) {
        expect($segment->id)->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/')
            ->and(SegmentCatalog::find($segment->id))->toBe($segment);
    }
});

it('fills every field of every segment', function () {
    foreach (SegmentCatalog::all() as $segment) {
        expect(trim($segment->name))->not->toBe('', $segment->id)
            ->and(trim($segment->prompt))->not->toBe('', $segment->id)
            ->and($segment->suggestedStyle['tone'])->toBeInstanceOf(AiTone::class)
            ->and($segment->suggestedStyle['address'])->toBeInstanceOf(AiAddress::class)
            ->and($segment->suggestedStyle['emoji'])->toBeInstanceOf(AiEmoji::class)
            ->and($segment->suggestedStyle['length'])->toBeInstanceOf(AiReplyLength::class)
            ->and($segment->suggestedFunctions)->not->toBeEmpty()
            ->and($segment->qualifyingQuestions)->not->toBeEmpty()
            ->and(array_filter($segment->qualifyingQuestions, fn (string $question): bool => ! str_ends_with($question, '?')))->toBe([])
            ->and($segment->status)->toBeInstanceOf(SegmentStatus::class);
    }
});

it('suggests knowledge the screen accepts in every segment but the generic one', function () {
    foreach (SegmentCatalog::all() as $segment) {
        expect($segment->suggestedKnowledge === [])->toBe($segment->id === 'outro-segmento', $segment->id);

        $titles = array_map(Str::lower(...), array_column($segment->suggestedKnowledge, 'title'));

        expect(array_unique($titles))->toHaveCount(count($segment->suggestedKnowledge), $segment->id);

        foreach ($segment->suggestedKnowledge as $item) {
            expect(trim($item['title']))->not->toBe('')
                ->and(mb_strlen($item['title']))->toBeLessThanOrEqual(AiKnowledgeForm::TITLE_MAX)
                ->and(trim($item['content']))->not->toBe('')
                ->and(mb_strlen($item['content']))->toBeLessThanOrEqual(AiKnowledgeForm::CONTENT_MAX);
        }

        // An item activated before being completed must not be read as a fact.
        if (str_contains(implode("\n", array_column($segment->suggestedKnowledge, 'content')), '[completar]')) {
            expect($segment->prompt)->toContain('[completar]');
        }
    }
});

it('suggests only functions that can be turned on', function () {
    foreach (SegmentCatalog::all() as $segment) {
        expect(array_filter($segment->suggestedFunctions, fn (AiFunction $function): bool => ! $function->isAvailable()))
            ->toBe([], $segment->id);
    }
});

it('suggests a formal style without emoji for law and for the health offices', function (string $name) {
    $segment = array_find(SegmentCatalog::all(), fn (Segment $segment): bool => $segment->name === $name);

    expect($segment?->suggestedStyle['tone'])->toBe(AiTone::Formal)
        ->and($segment?->suggestedStyle['emoji'])->toBe(AiEmoji::Never)
        ->and($segment?->suggestedStyle['address'])->toBe(AiAddress::Formal)
        // The questions go in the prompt: they cannot use the address the style forbids.
        ->and(implode(' ', $segment->qualifyingQuestions ?? []))->not->toMatch('/\bvocê\b/iu');
})->with(['Advocacia', 'Consultório médico', 'Consultório odontológico', 'Psicologia', 'Nutrição']);

it('puts the qualifying questions of each draft in its prompt, with no placeholder left', function () {
    foreach (SegmentCatalog::all() as $segment) {
        expect($segment->prompt)->not->toContain('{{')->not->toMatch('/^##? /m');

        // These two have a text of their own, not the common one of the drafts.
        if (in_array($segment->id, ['outro-segmento', 'delivery-de-comida'], true)) {
            continue;
        }

        foreach ($segment->qualifyingQuestions as $question) {
            expect(str_contains($segment->prompt, $question))->toBeTrue("[{$segment->id}] lost the question \"{$question}\".");
        }
    }
});

it('has no link, e-mail, phone, price nor brand in any text', function () {
    foreach (SegmentCatalog::all() as $segment) {
        expect(textsOfSegment($segment))
            ->not->toMatch('/https?:|www\.|\.com\b|@|\d{4,}|R\$/iu')
            ->not->toMatch('/airbnb|booking|ifood|instagram|google|whatsapp/iu');
    }
});
