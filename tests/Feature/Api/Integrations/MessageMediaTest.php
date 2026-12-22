<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Support\Ai\MediaForAi;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const MEDIA_BYTES = 'bytes-inventados-do-arquivo';

beforeEach(function () {
    useIntegrationSecret();
    Storage::fake(Message::MEDIA_DISK);

    [$this->own, $this->other] = Conversation::factory()->count(2)->for(Stage::factory()->handledByAi())->create()->all();
    $this->key = aiAccessKeyFor($this->own);

    $this->media = fn (Message $message, ?array $headers = null): TestResponse => $this->getJson(
        "/api/integrations/conversations/{$this->own->id}/messages/{$message->id}/media",
        $headers ?? ['X-Ai-Access-Key' => $this->key],
    );
});

/**
 * A message with its file on the fake disk. A size makes a file of exactly that many bytes.
 */
function messageWithFile(Conversation $conversation, string $mime, ?int $bytes = null, string $path = 'whatsapp/1/arquivo'): Message
{
    Storage::disk(Message::MEDIA_DISK)->put($path, $bytes === null ? MEDIA_BYTES : str_pad(MEDIA_BYTES, $bytes, '.'));

    return Message::factory()->for($conversation)->create(['media_path' => $path, 'media_mime' => $mime]);
}

function assertNoMediaBytes(TestResponse $response): void
{
    expect($response->headers->get('Content-Type'))->toBe('application/json')
        ->and($response->getContent())->not->toContain(MEDIA_BYTES)
        ->and($response->json('message'))->toBeString()->not->toBeEmpty();
}

it('hands over the stored bytes and type of an image or pdf of the conversation of the key', function (string $mime) {
    $response = ($this->media)(messageWithFile($this->own, $mime))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe($mime)
        ->and($response->getContent())->toBe(MEDIA_BYTES);
})->with(['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf']);

it('hands over a file of exactly the limit', function (string $mime, int $limit) {
    $response = ($this->media)(messageWithFile($this->own, $mime, $limit))->assertOk();

    expect(strlen((string) $response->getContent()))->toBe($limit);
})->with([
    'image of 5 MB' => ['image/png', 5 * 1024 * 1024],
    'pdf of 10 MB' => ['application/pdf', 10 * 1024 * 1024],
]);

it('hands over the file of a simulated conversation', function () {
    $simulation = Conversation::factory()->simulation()->for(Stage::factory()->handledByAi())->create();
    $message = messageWithFile($simulation, 'image/png');

    $this->getJson(
        "/api/integrations/conversations/{$simulation->id}/messages/{$message->id}/media",
        ['X-Ai-Access-Key' => aiAccessKeyFor($simulation)],
    )->assertOk();
});

it('takes only the access key, not the secret of the api', function () {
    $response = ($this->media)(messageWithFile($this->own, 'image/png'), integrationHeaders())->assertUnauthorized();

    assertNoMediaBytes($response);
});

it('refuses the key of another conversation', function () {
    $response = ($this->media)(messageWithFile($this->own, 'image/png'), ['X-Ai-Access-Key' => aiAccessKeyFor($this->other)])->assertUnauthorized();

    assertNoMediaBytes($response);
});

it('answers 404 for a message of another conversation', function () {
    assertNoMediaBytes(($this->media)(messageWithFile($this->other, 'image/png'))->assertNotFound());
});

it('answers 404 for a message that does not exist or whose id is not a number', function (string $id) {
    $this->getJson("/api/integrations/conversations/{$this->own->id}/messages/{$id}/media", ['X-Ai-Access-Key' => $this->key])
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso não encontrado']);
})->with(['999999', 'abc']);

it('answers 404 for a message without a file', function () {
    assertNoMediaBytes(($this->media)(Message::factory()->for($this->own)->create())->assertNotFound());
});

it('answers 404 for a path outside the folder of the message files', function (string $path) {
    Storage::disk(Message::MEDIA_DISK)->put('mensagens-rapidas/foto.png', MEDIA_BYTES);
    $message = Message::factory()->for($this->own)->create(['media_path' => $path, 'media_mime' => 'image/png']);

    assertNoMediaBytes(($this->media)($message)->assertNotFound());
})->with(['mensagens-rapidas/foto.png', 'whatsapp/../mensagens-rapidas/foto.png']);

it('answers 404 when the file is no longer on the disk', function () {
    $message = Message::factory()->for($this->own)->create(['media_path' => 'whatsapp/1/sumiu.png', 'media_mime' => 'image/png']);

    assertNoMediaBytes(($this->media)($message)->assertNotFound());
});

it('answers 415 for audio and any other type', function (?string $mime) {
    $path = 'whatsapp/1/arquivo';
    Storage::disk(Message::MEDIA_DISK)->put($path, MEDIA_BYTES);
    $message = Message::factory()->for($this->own)->create(['media_path' => $path, 'media_mime' => $mime]);

    assertNoMediaBytes(($this->media)($message)->assertStatus(415));
})->with(['audio/ogg', 'image/svg+xml', 'text/html', null]);

it('answers 413 for a file one byte above the limit', function (string $mime, int $bytes) {
    assertNoMediaBytes(($this->media)(messageWithFile($this->own, $mime, $bytes))->assertStatus(413));
})->with([
    'image' => ['image/jpeg', MediaForAi::IMAGE_MAX_BYTES + 1],
    'pdf' => ['application/pdf', MediaForAi::PDF_MAX_BYTES + 1],
]);

it('keeps the documented limits', function () {
    expect(MediaForAi::IMAGE_MAX_BYTES)->toBe(5 * 1024 * 1024)
        ->and(MediaForAi::PDF_MAX_BYTES)->toBe(10 * 1024 * 1024);
});

it('declares the route in the mode that takes only the key', function () {
    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route): bool => str_ends_with($route->uri(), 'messages/{message}/media'));

    expect($route?->gatherMiddleware())->toContain('integration.access:key')->not->toContain('integration.access');
});
