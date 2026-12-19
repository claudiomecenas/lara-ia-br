<?php

use App\Models\Message;
use App\Models\QuickMessage;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Message::MEDIA_DISK);
});

it('serves the image from the app for a logged person', function () {
    loginAsAttendant();
    $quick = QuickMessage::factory()->withImages(2)->create();

    $response = $this->get(route('quick-messages.image', [$quick, 1]));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/jpeg');
    expect($response->streamedContent())->toBe(Storage::disk(Message::MEDIA_DISK)->get($quick->images[1]));
});

it('sends a visitor to the login', function () {
    $quick = QuickMessage::factory()->withImages(1)->create();

    $this->get(route('quick-messages.image', [$quick, 0]))
        ->assertRedirect(route('filament.admin.auth.login'));
});

it('answers 404 for an index that does not exist', function () {
    loginAsAttendant();
    $quick = QuickMessage::factory()->withImages(2)->create();
    $plain = QuickMessage::factory()->create();

    $this->get(route('quick-messages.image', [$quick, 5]))->assertNotFound();
    $this->get(route('quick-messages.image', [$plain, 0]))->assertNotFound();
});

it('answers 404 when the file is missing from the disk', function () {
    loginAsAttendant();
    $quick = QuickMessage::factory()->withImages(1)->create();
    Storage::disk(Message::MEDIA_DISK)->delete($quick->images[0]);

    $this->get(route('quick-messages.image', [$quick, 0]))->assertNotFound();
});

it('answers 404 for a deleted quick message', function () {
    loginAsAttendant();
    $quick = QuickMessage::factory()->withImages(1)->create();
    $url = route('quick-messages.image', [$quick, 0]);
    $quick->delete();

    $this->get($url)->assertNotFound();
});

it('answers 404 for a listed path outside the quick messages directory', function (string $path) {
    loginAsAttendant();
    Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/x.jpg', 'lead photo');
    $quick = QuickMessage::factory()->create(['images' => [$path]]);

    $this->get(route('quick-messages.image', [$quick, 0]))->assertNotFound();
})->with([
    'another folder' => ['whatsapp/1/x.jpg'],
    'climbing out' => ['quick-messages/../whatsapp/1/x.jpg'],
]);
