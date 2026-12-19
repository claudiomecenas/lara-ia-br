<?php

function chatPdfScript(): string
{
    return (string) file_get_contents(resource_path('js/chat-pdf.js'));
}

it('loads the PDF library on demand, with the worker from our own build', function () {
    expect(chatPdfScript())
        ->toContain("import('pdfjs-dist')")
        ->toMatch("#import \\w+ from 'pdfjs-dist/build/pdf\\.worker\\.min\\.mjs\\?url'#")
        ->toContain('GlobalWorkerOptions.workerSrc')
        ->toContain('window.laraPdf');
});

it('never reaches another site, not even for character maps or fonts', function () {
    $script = strtolower(chatPdfScript());

    expect($script)->not->toContain('cdn')
        ->not->toContain('jsdelivr')
        ->not->toContain('unpkg')
        ->not->toContain('http')
        ->not->toContain('cmapurl')
        ->not->toContain('standardfontdataurl');
});

it('keeps the thumbnails of an address in a cache, so a redraw does not download again', function () {
    expect(chatPdfScript())->toContain('new Map');
});

it('lets the document go after drawing the first page', function () {
    expect(chatPdfScript())->toContain('getPage(1)')->toContain('.destroy()')->toContain("'image/jpeg'");
});

it('pins the PDF library to an exact version', function () {
    $package = json_decode((string) file_get_contents(base_path('package.json')), true);

    expect($package['dependencies']['pdfjs-dist'])->toMatch('/^\d+\.\d+\.\d+$/');
});

it('builds the PDF entry', function () {
    expect((string) file_get_contents(base_path('vite.config.js')))->toContain('resources/js/chat-pdf.js');
});

it('renames only the PDF worker to .js in the build, so a server that does not know .mjs still serves it as JavaScript', function () {
    expect((string) file_get_contents(base_path('vite.config.js')))
        ->toContain("asset.names.includes('pdf.worker.min.mjs')")
        ->toContain("'assets/pdf.worker.min-[hash].js'")
        ->toContain("'assets/[name]-[hash][extname]'");
});
