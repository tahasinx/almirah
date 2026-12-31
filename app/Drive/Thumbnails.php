<?php

namespace App\Drive;

use Illuminate\Support\Facades\Process;

class Thumbnails
{
    private const SIDE = 640;

    /** More would need too much memory. */
    private const MAX_PIXELS = 50_000_000;

    /** @return ?array{webp: string, width: ?int, height: ?int} */
    public function make(string $path, string $mime, int $bytes): ?array
    {
        if ($bytes === 0) {
            return null;
        }
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'], true)) {
            return $this->fromPicture($path, true);
        }

        $out = tempnam(sys_get_temp_dir(), 'alm');
        try {
            if ($mime === 'application/pdf') {
                Process::timeout(60)->quietly()->run([config('almirah.pdftoppm'), '-jpeg', '-singlefile', '-f', '1', '-l', '1', '-scale-to', (string) (self::SIDE * 2), $path, $out]);

                return $this->fromPicture("$out.jpg", false);
            }
            if (str_starts_with($mime, 'video/')) {
                foreach (['3', '0'] as $second) { // a film can be shorter than three seconds
                    Process::timeout(60)->quietly()->run([config('almirah.ffmpeg'), '-y', '-ss', $second, '-i', $path, '-frames:v', '1', '-f', 'mjpeg', "$out.jpg"]);
                    if ($picture = $this->fromPicture("$out.jpg", false)) {
                        return $picture;
                    }
                }
            }

            return null;
        } finally {
            @unlink($out);
            @unlink("$out.jpg");
        }
    }

    /** @return ?array{webp: string, width: ?int, height: ?int} */
    private function fromPicture(string $path, bool $original): ?array
    {
        $info = is_file($path) && filesize($path) ? @getimagesize($path) : false;
        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            return null;
        }

        // Phones write down which side is up instead of turning the picture.
        $turn = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? [3 => 180, 6 => -90, 8 => 90][@exif_read_data($path)['Orientation'] ?? 0] ?? 0 : 0;
        if ($turn) {
            $image = imagerotate($image, $turn, 0) ?: $image;
        }

        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::SIDE / max($width, $height));
        $small = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);
        ob_start();
        imagewebp($small, null, 80);
        $webp = (string) ob_get_clean();

        return $webp === '' ? null : ['webp' => $webp, 'width' => $original ? $width : null, 'height' => $original ? $height : null];
    }
}
