<?php

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Support\QuickMessageImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('s3'));

it('stores a reduced JPEG', function () {
    $file = UploadedFile::fake()->image('a.png', 3000, 2000);
    $binary = (string) file_get_contents($file->getRealPath());

    $path = QuickMessageImages::store($binary);

    expect($path)->toStartWith('quick-messages/')->toEndWith('.jpg');
    Storage::disk('s3')->assertExists($path);

    $stored = (string) Storage::disk('s3')->get($path);
    $size = getimagesizefromstring($stored);

    expect(Storage::disk('s3')->mimeType($path))->toBe('image/jpeg')
        ->and($size)->not->toBeFalse()
        ->and(max($size[0], $size[1]))->toBeLessThanOrEqual(1024)
        ->and(strlen($stored))->toBeLessThanOrEqual(300 * 1024);
});

it('turns a transparent PNG white, not black', function () {
    $image = imagecreatetruecolor(10, 10);
    imagesavealpha($image, true);
    imagealphablending($image, false);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $path = QuickMessageImages::store($png);

    $stored = imagecreatefromstring((string) Storage::disk('s3')->get($path));
    expect($stored)->toBeInstanceOf(GdImage::class);

    $rgb = imagecolorat($stored, 5, 5);

    expect(($rgb >> 16) & 0xFF)->toBeGreaterThanOrEqual(250)
        ->and(($rgb >> 8) & 0xFF)->toBeGreaterThanOrEqual(250)
        ->and($rgb & 0xFF)->toBeGreaterThanOrEqual(250);
});

it('refuses above 40 megapixels and writes nothing', function () {
    $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 10000, 5000)."\x08\x02\x00\x00\x00".pack('N', 0);

    expect(QuickMessageImages::tooLarge($header))->toBeTrue();
    expect(fn () => QuickMessageImages::store($header))
        ->toThrow(ConversationActionNotAllowed::class, 'Foto muito grande. Envie uma foto de até 40 megapixels');

    expect(Storage::disk('s3')->allFiles('quick-messages'))->toBe([]);
});

it('refuses what is not an image', function () {
    expect(QuickMessageImages::tooLarge('%PDF-1.4 not an image'))->toBeFalse();
    expect(fn () => QuickMessageImages::store('%PDF-1.4 not an image'))
        ->toThrow(ConversationActionNotAllowed::class, 'Imagem não reconhecida');

    expect(Storage::disk('s3')->allFiles('quick-messages'))->toBe([]);
});
