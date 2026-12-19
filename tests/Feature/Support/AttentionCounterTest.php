<?php

use App\Enums\NotifyScope;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\AttentionCounter;

beforeEach(function () {
    $this->sdr = Stage::factory()->handledByAi()->create(['position' => 0]);
    $this->atendimento = Stage::factory()->create(['position' => 1]);
    $this->me = User::factory()->create();
    $this->colleague = User::factory()->create();

    Conversation::factory()->for($this->atendimento)->assignedTo($this->me)->create(['unread_count' => 2]);
    Conversation::factory()->for($this->atendimento)->create(['unread_count' => 1]);
    Conversation::factory()->for($this->atendimento)->create(['handed_off_at' => now()]);
    Conversation::factory()->for($this->atendimento)->assignedTo($this->colleague)->create(['unread_count' => 4]);
    Conversation::factory()->for($this->sdr)->create(['unread_count' => 5]);
    Conversation::factory()->for($this->atendimento)->closed()->create(['unread_count' => 3]);
    Conversation::factory()->for($this->atendimento)->assignedTo($this->me)->create();
});

it('counts my conversations, pending ones and ai hand-offs for the mine scope', function () {
    $this->me->forceFill(['notify_scope' => NotifyScope::Mine])->save();

    expect(AttentionCounter::count($this->me))->toBe(3);
});

it("adds colleagues' conversations for the all scope", function () {
    $this->me->forceFill(['notify_scope' => NotifyScope::All])->save();

    expect(AttentionCounter::count($this->me))->toBe(4);
});

it('counts a handed-off conversation with unread messages once', function () {
    Conversation::query()->delete();
    Conversation::factory()->for($this->atendimento)->create(['unread_count' => 2, 'handed_off_at' => now()]);

    expect(AttentionCounter::count($this->me))->toBe(1);
});

describe('with a stage linked', function () {
    beforeEach(function () {
        $this->other = Stage::factory()->create(['position' => 2]);
        User::factory()->create()->stages()->attach($this->other);
        $this->unwatched = Stage::factory()->create(['position' => 3]);
        $this->me->stages()->attach($this->atendimento);
        $this->me = $this->me->fresh();

        // pending in a stage of someone else: out for Mine; pending in a stage nobody has: in
        Conversation::factory()->for($this->other)->create(['unread_count' => 1]);
        Conversation::factory()->for($this->unwatched)->create(['unread_count' => 1]);
    });

    it('counts mine, pending of my stages and of stages nobody has for the mine scope', function () {
        $this->me->forceFill(['notify_scope' => NotifyScope::Mine])->save();

        expect(AttentionCounter::count($this->me))->toBe(4);
    });

    it('counts everything for the all scope', function () {
        $this->me->forceFill(['notify_scope' => NotifyScope::All])->save();

        expect(AttentionCounter::count($this->me))->toBe(6);
    });
});

it('counts everything for the all scope without a stage', function () {
    $this->me->forceFill(['notify_scope' => NotifyScope::All])->save();

    expect(AttentionCounter::count($this->me))->toBe(4);
});
