<?php

use Illuminate\Support\Facades\Blade;

it('renders a previous conversation card with its title and content, in the only look there is', function () {
    $html = Blade::render('<x-chat.history-card title="10/11/2026 02:53 → 03:21">corpo</x-chat.history-card>');

    preg_match_all('/data-history-variant="([^"]*)"/', $html, $variants);

    expect($variants[1])->toBe(['previous'])
        ->and($html)
        ->toContain('10/11/2026 02:53 → 03:21')
        ->toContain('corpo')
        ->toContain('border-gray-400')
        ->not->toContain('Legado')
        ->not->toContain('border-violet-');
});
