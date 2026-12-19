<?php

namespace App\Support;

use GdImage;
use RuntimeException;

/**
 * Picture sent by the lead, ready for S3 the same way the AppTransfer does it: JPEG with the
 * longest side up to MAX_SIDE, 72 dpi and at most TARGET_BYTES. Starts at quality 80 and goes
 * down to 50; if still above the target, shrinks the dimensions by 15% and tries again. The
 * re-encode applies the EXIF rotation and discards the EXIF (the location the phone stored).
 */
final class ImageCompressor
{
    public const int MAX_SIDE = 1024;

    public const int TARGET_BYTES = 300 * 1024;

    public const int DPI = 72;

    /** @var list<int> */
    private const array QUALITIES = [80, 70, 60, 50];

    private const float SHRINK_STEP = 0.85;

    private const int MIN_SIDE = 320;

    /**
     * @return array{binary: string, width: int, height: int}
     *
     * @throws RuntimeException when GD does not recognize the content as an image
     */
    public function compress(string $binary): array
    {
        $image = @getimagesizefromstring($binary) !== false ? @imagecreatefromstring($binary) : false;

        if (! $image instanceof GdImage) {
            throw new RuntimeException('Imagem não reconhecida (JPEG, PNG ou WebP).');
        }

        $image = $this->onWhite($this->orient($image, $binary));
        $side = min(self::MAX_SIDE, max(imagesx($image), imagesy($image)));

        while (true) {
            $scaled = $this->fit($image, $side);

            foreach (self::QUALITIES as $quality) {
                $jpeg = $this->encode($scaled, $quality);

                if (strlen($jpeg) <= self::TARGET_BYTES) {
                    return ['binary' => $jpeg, 'width' => imagesx($scaled), 'height' => imagesy($scaled)];
                }
            }

            if ($side <= self::MIN_SIDE) {
                return ['binary' => $jpeg, 'width' => imagesx($scaled), 'height' => imagesy($scaled)];
            }

            $side = max(self::MIN_SIDE, (int) floor($side * self::SHRINK_STEP));
        }
    }

    private function fit(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= $maxSide) {
            return $image;
        }

        $scale = $maxSide / $longest;
        $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);

        if ($scaled === false) {
            throw new RuntimeException('Imagem não reconhecida (JPEG, PNG ou WebP).');
        }

        return $scaled;
    }

    private function encode(GdImage $image, int $quality): string
    {
        imageresolution($image, self::DPI, self::DPI);
        imageinterlace($image, true);

        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    /** PNG/WebP with transparency: JPEG has no alpha and the background would turn black. */
    private function onWhite(GdImage $image): GdImage
    {
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $canvas;
    }

    private function orient(GdImage $image, string $binary): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($binary, "\xFF\xD8")) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($binary));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
