<?php

use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Support\Ai\AiAccessKeys;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->freezeSecond();
    $this->conversation = Conversation::factory()->create();
});

it('stores only the hash of the key, with the conversation and ten minutes of validity', function () {
    $key = AiAccessKeys::issue($this->conversation->id);

    $rows = DB::table('ai_access_keys')->get();

    // 40 random bytes in base64url, with no padding.
    expect($key)->toMatch('/^[A-Za-z0-9_-]{54}$/')
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->key_hash)->toBe(hash('sha256', $key))
        ->and(json_encode($rows))->not->toContain($key)
        ->and($rows[0]->conversation_id)->toBe($this->conversation->id)
        ->and($rows[0]->recorded_message_id)->toBeNull()
        ->and(AiAccessKey::query()->sole()->expires_at->equalTo(now()->addMinutes(10)))->toBeTrue();
});

it('gives a different key on each call, both valid', function () {
    $first = AiAccessKeys::issue($this->conversation->id);
    $second = AiAccessKeys::issue($this->conversation->id);

    expect($first)->not->toBe($second)
        ->and(AiAccessKeys::resolve($first))->not->toBeNull()
        ->and(AiAccessKeys::resolve($second))->not->toBeNull();
});

it('resolves the key until its validity ends', function () {
    $issuedAt = now()->toImmutable();
    $key = AiAccessKeys::issue($this->conversation->id);

    $this->travelTo($issuedAt->addMinutes(9)->addSeconds(59));
    expect(AiAccessKeys::resolve($key)?->conversation_id)->toBe($this->conversation->id);

    $this->travelTo($issuedAt->addMinutes(10));
    expect(AiAccessKeys::resolve($key))->toBeNull();

    $this->travelTo($issuedAt->addMinutes(10)->addSecond());
    expect(AiAccessKeys::resolve($key))->toBeNull();
});

it('resolves nothing for a key it did not issue', function () {
    $key = AiAccessKeys::issue($this->conversation->id);

    foreach ([null, '', 'chave-inventada', $key.'x', hash('sha256', $key)] as $invented) {
        expect(AiAccessKeys::resolve($invented))->toBeNull();
    }
});

it('deletes on each issue the keys expired for longer than the validity, and only those', function () {
    $old = AiAccessKeys::issue($this->conversation->id);
    $this->travel(6)->minutes();
    $recent = AiAccessKeys::issue($this->conversation->id);
    $this->travel(15)->minutes();
    $new = AiAccessKeys::issue($this->conversation->id);

    expect(AiAccessKey::query()->orderBy('id')->pluck('key_hash')->all())
        ->toBe([hash('sha256', $recent), hash('sha256', $new)])
        ->not->toContain(hash('sha256', $old))
        ->and(AiAccessKey::query()->where('expires_at', '<', now()->subMinutes(10))->exists())->toBeFalse();
});

it('issues a key for a simulated conversation and reaches it from the key', function () {
    $simulated = Conversation::factory()->simulation()->create();

    $key = AiAccessKeys::resolve(AiAccessKeys::issue($simulated->id));

    expect($key?->conversation->is($simulated))->toBeTrue();
});
