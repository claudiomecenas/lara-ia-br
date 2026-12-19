<?php

use App\Models\Message;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3')->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiration, array $options): string => "https://s3.test/{$path}",
    );
});

it('sends a guest to the panel login', function () {
    $message = Message::factory()->audio()->stored('whatsapp/1/voz.ogg', 'audio/ogg')->create();

    $this->get(route('media.show', $message))->assertRedirect(route('filament.admin.auth.login'));
});

it('redirects a logged attendant to the presigned url of the stored file', function () {
    loginAsAttendant();
    $message = Message::factory()->audio()->stored('whatsapp/1/voz.ogg', 'audio/ogg')->create();

    $this->get(route('media.show', $message))->assertRedirect('https://s3.test/whatsapp/1/voz.ogg');
});

it('answers 404 for a message without a stored file', function () {
    loginAsAttendant();
    $message = Message::factory()->audio()->create();

    $this->get(route('media.show', $message))->assertNotFound();
});

it('answers 404 for a message that does not exist or a non numeric id', function () {
    loginAsAttendant();

    $this->get('/media/999999')->assertNotFound();
    $this->get('/media/abc')->assertNotFound();
});
