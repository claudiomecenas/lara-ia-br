<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

function renderComposer(string $attributes = '', ?string $bodyError = null): string
{
    $errors = new ViewErrorBag;

    if ($bodyError !== null) {
        $errors->put('default', new MessageBag(['body' => [$bodyError]]));
    }

    View::share('errors', $errors);

    return Blade::render('<x-chat.composer '.$attributes.' />');
}

it('renders the message form bound to the component', function () {
    $html = renderComposer('placeholder="Digite uma mensagem..."');

    expect($html)
        ->toContain('wire:submit="send"')
        ->toContain('wire:model="body"')
        ->toContain('placeholder="Digite uma mensagem..."')
        ->toContain('data-chat-composer');
});

it('starts as a single line with 16px text on phones', function () {
    $html = renderComposer();

    expect($html)->toContain('rows="1"')->toContain('text-base')->toContain('lg:text-sm');
});

it('labels the icon-only send button', function () {
    expect(renderComposer())->toContain('aria-label="Enviar"')->toContain('type="submit"');
});

it('passes extra attributes on to the form', function () {
    expect(renderComposer('x-on:submit="$dispatch(\'chat-sending\')"'))
        ->toContain('x-on:submit="$dispatch(\'chat-sending\')"');
});

it('shows the validation error of the message', function () {
    expect(renderComposer(bodyError: 'Escreva a mensagem.'))->toContain('Escreva a mensagem.');
});

it('sends with Enter only where the pointer is fine', function () {
    expect(renderComposer())->toContain("matchMedia('(pointer: coarse)')");
});

it('keeps the desktop field one line tall inside a single box, with the panel send button', function () {
    $html = renderComposer();

    expect($html)->toContain('data-composer-box')->toContain('lg:min-h-9')->not->toContain('lg:min-h-16')
        ->toContain('fi-btn')->toContain('lg:hidden');
});

/**
 * The opening tag of the button labelled `$label` in the rendered composer.
 */
function composerButton(string $html, string $label): string
{
    preg_match('/<button\b[^>]*aria-label="'.preg_quote($label, '/').'"[^>]*>/s', $html, $match);

    return $match[0] ?? '';
}

it('offers the clip and the microphone when attachments are on', function () {
    $html = renderComposer(':attachments="true" :can-attach="true"');

    expect($html)
        ->toContain('aria-label="Anexar arquivo"')
        ->toContain('accept="image/jpeg,image/png,application/pdf"')
        ->toContain('multiple')
        ->toContain('aria-label="Gravar áudio"')
        ->toContain('sendAttachments')
        ->toContain('laraRecorder');

    expect(composerButton($html, 'Anexar arquivo'))->not->toMatch('/\sdisabled[\s>]/');
    expect(composerButton($html, 'Gravar áudio'))->not->toMatch('/\sdisabled[\s>]/');
});

it('keeps the Simulator composer without clip or microphone', function () {
    $html = renderComposer('placeholder="Escreva como o lead..."');

    expect($html)
        ->not->toContain('Anexar arquivo')
        ->not->toContain('Gravar áudio')
        ->not->toContain('laraRecorder');
});

it('disables the clip and the microphone when the conversation cannot take attachments', function () {
    $html = renderComposer(':attachments="true" :can-attach="false"');

    expect(composerButton($html, 'Anexar arquivo'))->toMatch('/\sdisabled[\s>]/');
    expect(composerButton($html, 'Gravar áudio'))->toMatch('/\sdisabled[\s>]/');
});

it('tells the attendant to allow the microphone when it is denied', function () {
    expect(renderComposer(':attachments="true"'))
        ->toContain('Libere o microfone nas configurações do navegador para gravar áudio');
});

it('tells the attendant when the recorder does not answer, instead of staying locked', function () {
    expect(renderComposer(':attachments="true"'))
        ->toContain("'TimeoutError'")
        ->toContain('Não foi possível gravar o áudio. Tente de novo.');
});

it('reduces big photos in the browser before uploading them', function () {
    expect(renderComposer(':attachments="true"'))->toContain('window.laraShrinkImage(item.file)');
});

it('shows the first page and the page count of a PDF waiting to go, when the script can draw it', function () {
    $html = renderComposer(':attachments="true" :can-attach="true"');

    expect($html)
        ->toContain('if (! window.laraPdf) return')
        ->toContain('window.laraPdf.thumbnail(file, { width: 40 })')
        ->toContain('if (pdf) this.thumbnail(this.sequence, file)')
        ->toContain('x-if="item.pdf && ! item.url"')
        ->toContain("'1 página'")
        ->toContain("' páginas'")
        ->toContain('item.uploaded ? details(item)')
        // A late picture of an item already gone is let go, never shown.
        ->toContain('URL.revokeObjectURL(thumb.url)');
});
