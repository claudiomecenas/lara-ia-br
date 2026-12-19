<?php

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

function renderMessageBubble(Message $message, bool $archived = false): string
{
    return view('livewire.chat.message', ['message' => $message->fresh(), 'archived' => $archived])->render();
}

function pdfMessage(?string $path = 'whatsapp/media/contrato.pdf', string $mime = 'application/pdf', string $filename = 'contrato.pdf'): Message
{
    $factory = Message::factory()->for(Conversation::factory())->document(filename: $filename)->state(['type' => MessageType::Inbound]);

    return ($path === null ? $factory : $factory->stored($path, $mime))->create();
}

it('draws the first page area of a PDF inside the link that opens it', function () {
    $message = pdfMessage();

    $html = renderMessageBubble($message);

    $link = route('media.show', $message);
    $preview = route('media.preview', $message);

    expect(substr_count($html, 'data-pdf-preview'))->toBe(1)
        ->and($html)->toContain($preview)
        ->and($html)->toMatch('#<a href="'.preg_quote($link, '#').'"[^>]*>\s*<div[^>]*data-pdf-preview[^>]*wire:ignore#s')
        ->and($html)->toContain('x-intersect.once')
        ->and($html)->toContain('thumbnail(src, { width: 224 })')
        ->and($html)->toContain('contrato.pdf')
        ->and($html)->not->toContain('<img');
});

it('draws the area for a PDF sent by the team too', function () {
    $message = Message::factory()->for(Conversation::factory())->outbound(User::factory()->create())
        ->document(filename: 'roteiro.pdf')->stored('whatsapp/media/roteiro.pdf', 'application/pdf')->create();

    expect(renderMessageBubble($message))->toContain('data-pdf-preview')->toContain(route('media.preview', $message));
});

it('keeps only the link for a document that is not a PDF', function () {
    $html = renderMessageBubble(pdfMessage(mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', filename: 'contrato.docx'));

    expect($html)->toContain('contrato.docx')->not->toContain('data-pdf-preview');
});

it('keeps the text of today while the PDF is still arriving', function () {
    $html = renderMessageBubble(pdfMessage(path: null));

    expect($html)->toContain('recebendo…')->not->toContain('data-pdf-preview');
});

it('keeps only the link in the compact history', function () {
    $message = pdfMessage();

    $html = renderMessageBubble($message, archived: true);

    expect($html)->toContain(route('media.show', $message))->not->toContain('data-pdf-preview');
});

it('keeps the caption of a PDF under the preview, without repeating the file name', function () {
    $captioned = pdfMessage();
    $captioned->update(['meta' => [...$captioned->meta, 'caption' => 'Segue o roteiro da viagem']]);

    $html = renderMessageBubble($captioned);

    expect($html)->toContain('data-pdf-preview')
        ->and($html)->toMatch('#</a>\s*<p[^>]*>Segue o roteiro da viagem</p>#');

    $same = pdfMessage();
    $same->update(['meta' => [...$same->meta, 'caption' => 'contrato.pdf']]);

    expect(substr_count(renderMessageBubble($same), 'contrato.pdf'))->toBe(1);
});
