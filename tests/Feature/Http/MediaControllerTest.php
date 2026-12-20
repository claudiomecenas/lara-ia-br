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

it('answers 404 for a path outside the folder of the message files or climbing out of it', function (string $path) {
    loginAsAttendant();
    $message = Message::factory()->audio()->stored($path, 'audio/ogg')->create();

    $this->get(route('media.show', $message))->assertNotFound();
})->with([
    'another folder' => 'quick-messages/voz.ogg',
    'no folder' => 'voz.ogg',
    'from the top' => '/whatsapp/1/voz.ogg',
    'climbing out' => '../whatsapp/1/voz.ogg',
    'climbing from inside' => 'whatsapp/../../outra/whatsapp/1/voz.ogg',
    'climbing with backslashes' => 'whatsapp\\..\\..\\outra\\voz.ogg',
    'a folder that only starts the same' => 'whatsapp-de-outro/1/voz.ogg',
]);

it('writes every message file under the folder the route serves', function () {
    expect(Message::isMediaPath(Message::MEDIA_DIRECTORY.'/7/arquivo.ogg'))->toBeTrue()
        ->and((string) file_get_contents(app_path('Actions/Atendimento/SendAgentMedia.php')))->toContain('Message::MEDIA_DIRECTORY')
        ->and((string) file_get_contents(app_path('Jobs/ProcessInboundMedia.php')))->toContain('Message::MEDIA_DIRECTORY');
});
