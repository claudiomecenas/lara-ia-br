<?php

use App\Actions\Atendimento\RecordEmojiUse;
use App\Models\User;

it('stores the first emoji', function () {
    $user = User::factory()->create();

    expect(app(RecordEmojiUse::class)->handle($user, '👍'))->toBe(['👍'])
        ->and($user->fresh()->recent_emojis)->toBe(['👍']);
});

it('puts the newest first and moves a repeated one to the front', function () {
    $user = User::factory()->create();
    $action = app(RecordEmojiUse::class);

    $action->handle($user, '👍');
    $action->handle($user, '🙏');

    expect($action->handle($user, '👍'))->toBe(['👍', '🙏']);
});

it('keeps only the last sixteen', function () {
    $user = User::factory()->create(['recent_emojis' => ['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '🙃', '😉', '😊', '😇', '🥰', '😍', '🤩']]);

    $list = app(RecordEmojiUse::class)->handle($user, '👍');

    expect($list)->toHaveCount(16)
        ->and($list[0])->toBe('👍')
        ->and($list)->not->toContain('🤩')
        ->and($user->fresh()->recent_emojis)->toBe($list);
});

it('accepts emojis made of several code points', function (string $emoji) {
    $user = User::factory()->create();

    expect(app(RecordEmojiUse::class)->handle($user, $emoji))->toBe([$emoji]);
})->with(['👍🏽', '🇧🇷', '👨‍👩‍👧‍👦', '1️⃣', '❤️', '🧑🏻‍❤️‍💋‍🧑🏿']);

it('refuses what is not one emoji', function (string $text) {
    $user = User::factory()->create();

    expect(fn () => app(RecordEmojiUse::class)->handle($user, $text))->toThrow(InvalidArgumentException::class)
        ->and($user->fresh()->recent_emojis)->toBeNull();
})->with(['', ' ', 'a', 'oi 👍', '👍 👍', '123', '!!!', str_repeat('👍', 17)]);

it('writes over the list stored now, not the one the model was loaded with', function () {
    $user = User::factory()->create();
    $stale = User::query()->findOrFail($user->id);
    $action = app(RecordEmojiUse::class);

    $action->handle($user, '👍');

    expect($action->handle($stale, '🙏'))->toBe(['🙏', '👍']);
});

it('keeps each person their own list', function () {
    [$one, $other] = User::factory()->count(2)->create();

    app(RecordEmojiUse::class)->handle($one, '👍');

    expect($other->fresh()->recent_emojis)->toBeNull();
});
