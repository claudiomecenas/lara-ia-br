<?php

use Illuminate\Support\Facades\Blade;

it('marks a legacy JetSales block with its own badge and colour', function () {
    $html = Blade::render('<x-chat.history-card variant="legacy" title="2024 – 2025 · 37 mensagens">corpo</x-chat.history-card>');

    expect($html)
        ->toContain('data-history-variant="legacy"')
        ->toContain('Legado · JetSales')
        ->toContain('2024 – 2025 · 37 mensagens')
        ->toContain('corpo')
        ->toContain('border-violet-');
});

it('keeps a previous conversation card without the legacy badge', function () {
    $html = Blade::render('<x-chat.history-card variant="previous" title="10/11/2026 02:53 → 03:21">corpo</x-chat.history-card>');

    expect($html)
        ->toContain('data-history-variant="previous"')
        ->not->toContain('Legado')
        ->not->toContain('border-violet-');
});
