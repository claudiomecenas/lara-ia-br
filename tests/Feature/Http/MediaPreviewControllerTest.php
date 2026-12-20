<?php

use App\Models\Message;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Message::MEDIA_DISK);
});

it('sends a guest to the panel login', function () {
    $message = Message::factory()->document()->stored('whatsapp/1/contrato.pdf', 'application/pdf')->create();

    $this->get(route('media.preview', $message))->assertRedirect(route('filament.admin.auth.login'));
});

it('serves the stored PDF bytes through the app', function () {
    loginAsAttendant();
    Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/contrato.pdf', '%PDF-1.4 conteudo');
    $message = Message::factory()->document()->stored('whatsapp/1/contrato.pdf', 'application/pdf')->create();

    $response = $this->get(route('media.preview', $message));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('cache-control'))->toContain('private')->toContain('max-age=86400')
        ->and($response->streamedContent())->toBe('%PDF-1.4 conteudo');
});

it('answers 404 for a message that is not a stored PDF document', function (Message $message) {
    loginAsAttendant();
    Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/arquivo.bin', 'dados');

    $this->get(route('media.preview', $message))->assertNotFound();
})->with([
    'image' => fn () => Message::factory()->image()->stored('whatsapp/1/arquivo.bin', 'image/jpeg')->create(),
    'audio' => fn () => Message::factory()->audio()->stored('whatsapp/1/arquivo.bin', 'audio/ogg')->create(),
    'document that is not a PDF' => fn () => Message::factory()->document()->stored('whatsapp/1/arquivo.bin', 'application/zip')->create(),
    'PDF mime with parameters' => fn () => Message::factory()->document()->stored('whatsapp/1/arquivo.bin', 'application/pdf; charset=binary')->create(),
    'document without a stored file' => fn () => Message::factory()->document()->create(),
    'file missing from the disk' => fn () => Message::factory()->document()->stored('whatsapp/1/ausente.pdf', 'application/pdf')->create(),
]);

it('answers 404 for a message that does not exist or a non numeric id', function () {
    loginAsAttendant();

    $this->get('/media/999999/preview')->assertNotFound();
    $this->get('/media/abc/preview')->assertNotFound();
});

it('answers 404, without asking the disk, for a path climbing out of the folder of the message files', function (string $path) {
    loginAsAttendant();
    $message = Message::factory()->document()->stored($path, 'application/pdf')->create();

    $this->get(route('media.preview', $message))->assertNotFound();
})->with([
    'climbing out' => '../whatsapp/1/contrato.pdf',
    'climbing from inside' => 'whatsapp/../../outra/whatsapp/1/contrato.pdf',
    'another folder' => 'quick-messages/contrato.pdf',
]);
