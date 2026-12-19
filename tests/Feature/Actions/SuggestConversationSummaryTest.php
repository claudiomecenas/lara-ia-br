<?php

use App\Actions\Atendimento\SuggestConversationSummary;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Ai\ClaudeConversationSummarizer;
use App\Services\Ai\ConversationSummarizer;
use Tests\Support\FakeConversationSummarizer;

function fakeSummarizer(?string $summary): FakeConversationSummarizer
{
    $fake = new FakeConversationSummarizer($summary);
    app()->instance(ConversationSummarizer::class, $fake);

    return $fake;
}

it('returns the suggestion built from the transcript without events', function () {
    $fake = fakeSummarizer('Cliente pediu orçamento e fechou.');
    $user = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create(['body' => 'Oi, preciso de um orçamento']);
    Message::factory()->for($conversation)->outbound($user)->create(['body' => 'Claro! Para quando?']);
    Message::factory()->for($conversation)->ai('Zeta')->create(['body' => 'Sou a IA']);
    Message::factory()->for($conversation)->note()->create(['body' => 'Lead quente', 'sender_name' => 'Zeta']);
    Message::factory()->for($conversation)->event()->create(['body' => 'Ingrid aceitou o atendimento']);

    $suggestion = app(SuggestConversationSummary::class)->handle($conversation);

    expect($suggestion)->toBe('Cliente pediu orçamento e fechou.')
        ->and($fake->lastTranscript)->toContain('Cliente: Oi, preciso de um orçamento')
        ->and($fake->lastTranscript)->toContain('Ingrid: Claro! Para quando?')
        ->and($fake->lastTranscript)->toContain('Zeta (IA): Sou a IA')
        ->and($fake->lastTranscript)->toContain('Nota interna (Zeta): Lead quente')
        ->and($fake->lastTranscript)->not->toContain('aceitou o atendimento');
});

it('returns null when the summarizer fails', function () {
    fakeSummarizer(null);
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create();

    expect(app(SuggestConversationSummary::class)->handle($conversation))->toBeNull();
});

it('returns null without calling the model when there are no messages', function () {
    $fake = fakeSummarizer('nunca');

    expect(app(SuggestConversationSummary::class)->handle(Conversation::factory()->create()))->toBeNull()
        ->and($fake->lastTranscript)->toBeNull();
});

it('keeps only the last 60000 characters of a huge transcript and skips blank bodies', function () {
    $fake = fakeSummarizer('ok');
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create(['body' => '   ']);
    foreach (range(1, 40) as $i) {
        Message::factory()->for($conversation)->create(['body' => str_repeat("m{$i} ", 500)]);
    }

    app(SuggestConversationSummary::class)->handle($conversation);

    expect(mb_strlen((string) $fake->lastTranscript))->toBeLessThanOrEqual(60000)
        ->and($fake->lastTranscript)->toContain('m40 ')
        ->and($fake->lastTranscript)->not->toContain("Cliente: \n");
});

it('writes the summary prompt for any company, naming the AI from the configuration', function () {
    config(['services.n8n.ai_name' => 'Assistente de Teste']);

    $prompt = ClaudeConversationSummarizer::systemPrompt();

    expect($prompt)->toContain('de uma empresa')
        ->and($prompt)->toContain('a IA de pré-atendimento (que aparece como "Assistente de Teste")')
        ->and(mb_strtolower($prompt))->not->toContain('transfer');
});
