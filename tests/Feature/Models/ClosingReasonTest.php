<?php

use App\Models\ClosingReason;

it('lists active reasons in position order', function () {
    ClosingReason::factory()->create(['name' => 'Outro', 'position' => 5]);
    ClosingReason::factory()->create(['name' => 'Contratou', 'position' => 0]);
    ClosingReason::factory()->inactive()->create(['name' => 'Antigo', 'position' => 1]);

    expect(ClosingReason::query()->active()->ordered()->pluck('name')->all())->toBe(['Contratou', 'Outro']);
});

it('assigns the last position when none is given', function () {
    ClosingReason::factory()->create(['position' => 3]);

    $reason = ClosingReason::query()->create(['name' => 'Novo', 'is_active' => true]);

    expect($reason->position)->toBe(4);
});
