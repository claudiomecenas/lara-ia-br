<?php

use App\Support\MediaMime;

it('normalizes mime types', function () {
    expect(MediaMime::normalize('audio/ogg; codecs=opus'))->toBe('audio/ogg')
        ->and(MediaMime::normalize('IMAGE/JPEG'))->toBe('image/jpeg')
        ->and(MediaMime::normalize('audio/x-m4a'))->toBe('audio/m4a')
        ->and(MediaMime::normalize(''))->toBeNull()
        ->and(MediaMime::normalize(null))->toBeNull();
});

it('maps mime types to file extensions', function () {
    expect(MediaMime::extension('audio/ogg'))->toBe('ogg')
        ->and(MediaMime::extension('image/jpeg'))->toBe('jpg')
        ->and(MediaMime::extension('application/pdf'))->toBe('pdf')
        ->and(MediaMime::extension('application/octet-stream'))->toBe('bin');
});
