<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\User;
use Livewire\Attributes\Renderless;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->conversation = Conversation::factory()->assignedTo($this->me)->create();
    $this->thread = fn () => Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id]);
});

it('hands the recents of who is logged in', function () {
    $this->me->forceFill(['recent_emojis' => ['👍', '🙏']])->save();
    User::factory()->create(['recent_emojis' => ['🚗']]);

    ($this->thread)()->call('recentEmojis')->assertReturned(['👍', '🙏']);
});

it('hands an empty list to who never used the panel', function () {
    ($this->thread)()->call('recentEmojis')->assertReturned([]);
});

it('records the emoji picked and answers the new list', function () {
    ($this->thread)()->call('recordEmojiUse', '👍')->assertReturned(['👍']);

    expect($this->me->fresh()->recent_emojis)->toBe(['👍']);
});

it('ignores what is not an emoji, without error', function () {
    $this->me->forceFill(['recent_emojis' => ['👍']])->save();

    ($this->thread)()->call('recordEmojiUse', '<b>oi</b>')->assertHasNoErrors()->assertReturned(['👍']);

    expect($this->me->fresh()->recent_emojis)->toBe(['👍']);
});

it('works with no conversation selected', function () {
    Livewire::test(ConversationThread::class)->call('recordEmojiUse', '👍')->assertReturned(['👍']);
});

it('never renders the thread again for the recents', function (string $method) {
    expect((new ReflectionMethod(ConversationThread::class, $method))->getAttributes(Renderless::class))->toHaveCount(1);
})->with(['recentEmojis', 'recordEmojiUse']);
