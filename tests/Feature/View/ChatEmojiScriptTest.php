<?php

it('serves the emoji picker from our own build, loaded on demand', function () {
    $script = (string) file_get_contents(resource_path('js/chat-emoji.js'));

    expect($script)->not->toContain('jsdelivr')
        ->and($script)->not->toMatch('#https?://#')
        ->and($script)->toContain("import('emoji-picker-element')")
        ->and($script)->toContain('emoji-picker-element-data/pt/cldr/data.json')
        ->and($script)->toContain('dataSource')
        ->and($script)->toContain('window.laraEmoji');
});

it('writes the data source on the element itself, so a copy of it never falls back to the CDN', function () {
    // Livewire copies the picker when it redraws the thread; a copy only inherits attributes, and
    // without them the library would fetch its default data from another site.
    $script = (string) file_get_contents(resource_path('js/chat-emoji.js'));

    expect($script)
        ->toContain("setAttribute('data-source', dataUrl)")
        ->toContain("setAttribute('locale', 'pt')");
});

it('keeps the picker inside a shadow tree, out of reach of the copies Livewire makes', function () {
    // Livewire copies the thread to redraw it; a copied picker would open its own database and ask
    // for the emoji data again on every redraw. A shadow tree is not copied.
    expect((string) file_get_contents(resource_path('js/chat-emoji.js')))->toContain("attachShadow({ mode: 'open' })");
});

it('never lets the panel grow past the room above the field on a short screen', function () {
    expect((string) file_get_contents(resource_path('js/chat-emoji.js')))->toMatch('/height: min\(22rem, max\(11rem, calc\(100dvh - [0-9.]+rem\)\)\)/');
});

it('builds the picker again on the next opening when the emoji data could not be loaded', function () {
    $script = (string) file_get_contents(resource_path('js/chat-emoji.js'));

    expect($script)->toContain('database.ready()')->toContain('entry.failed = true')->toContain('existing.failed');
});

it('pins the emoji packages to exact versions', function () {
    $package = json_decode((string) file_get_contents(base_path('package.json')), true);

    expect($package['dependencies']['emoji-picker-element'])->toBe('1.29.1')
        ->and($package['dependencies']['emoji-picker-element-data'])->toBe('1.8.0');
});

it('builds the emoji entry', function () {
    expect((string) file_get_contents(base_path('vite.config.js')))->toContain('resources/js/chat-emoji.js');
});
