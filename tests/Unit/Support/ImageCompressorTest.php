<?php

use App\Support\ImageCompressor;

it('scales the longest side down to 1024 and encodes a jpeg', function () {
    $result = (new ImageCompressor)->compress(pngBytes(2000, 1000));

    expect($result['width'])->toBe(1024)
        ->and($result['height'])->toBe(512)
        ->and(strlen($result['binary']))->toBeLessThanOrEqual(ImageCompressor::TARGET_BYTES)
        ->and(substr($result['binary'], 0, 2))->toBe("\xFF\xD8");

    [$width, $height] = (array) getimagesizefromstring($result['binary']);
    expect($width)->toBe(1024)->and($height)->toBe(512);
});

it('keeps small images at their size', function () {
    $result = (new ImageCompressor)->compress(pngBytes(400, 300));

    expect($result['width'])->toBe(400)->and($result['height'])->toBe(300);
});

it('flattens transparency on white', function () {
    $result = (new ImageCompressor)->compress(pngBytes(50, 50, transparent: true));

    $image = imagecreatefromstring($result['binary']);
    $rgb = imagecolorat($image, 10, 10);

    expect([($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF])->toBe([255, 255, 255]);
});

it('refuses bytes that are not an image', function () {
    (new ImageCompressor)->compress('definitivamente não é uma imagem');
})->throws(RuntimeException::class);
