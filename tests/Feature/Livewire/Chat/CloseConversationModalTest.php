<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\ConversationSummarizer;
use Livewire\Livewire;
use Tests\Support\FakeConversationSummarizer;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->for($this->conversation)->create(['body' => 'Quero um orçamento']);
});

it('prefills the summary with the ai suggestion', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer('Cliente quer um orçamento.'));

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->mountAction('close')
        ->assertActionDataSet(['summary' => 'Cliente quer um orçamento.'])
        ->assertSet('summarySuggestionFailed', false);
});

it('leaves the summary empty with a notice when the suggestion fails', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer(null));

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->mountAction('close')
        ->assertActionDataSet(['summary' => ''])
        ->assertSet('summarySuggestionFailed', true);
});

it('closes with the edited summary and the chosen reason', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer('Sugestão'));
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->mountAction('close')
        ->assertActionDataSet(['summary' => 'Sugestão'])
        ->fillForm(['closing_reason_id' => $reason->id, 'summary' => 'Texto editado'], 'mountedActionSchema0')
        ->callMountedAction()
        ->assertNotified('Conversa fechada');

    $this->conversation->refresh();
    expect($this->conversation->isOpen())->toBeFalse()
        ->and($this->conversation->summary)->toBe('Texto editado')
        ->and($this->conversation->closing_reason_id)->toBe($reason->id);
});

it('requires reason and summary', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer(null));

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->callAction('close', data: ['closing_reason_id' => null, 'summary' => ''])
        ->assertHasFormErrors(['closing_reason_id' => 'required', 'summary' => 'required']);
});

it('rejects an inactive reason', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer('Sugestão'));
    $inactive = ClosingReason::factory()->inactive()->create(['name' => 'Inativo']);

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->callAction('close', data: ['closing_reason_id' => $inactive->id, 'summary' => 'Texto'])
        ->assertHasFormErrors(['closing_reason_id']);

    expect($this->conversation->refresh()->isOpen())->toBeTrue();
});
