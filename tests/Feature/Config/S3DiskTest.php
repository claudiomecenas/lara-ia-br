<?php

use App\Models\Message;
use Illuminate\Support\Facades\Storage;

test('every object on the media disk lives under the lara-atende folder', function () {
    $disk = Storage::build([...config('filesystems.disks.'.Message::MEDIA_DISK), 'region' => 'us-east-1', 'bucket' => 'exemplo']);

    expect($disk->path('whatsapp/7/arquivo.ogg'))->toBe('lara-atende/whatsapp/7/arquivo.ogg');
});
