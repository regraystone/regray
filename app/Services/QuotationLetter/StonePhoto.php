<?php

namespace App\Services\QuotationLetter;

use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * A photo for the letter, cut to its frame. A stone's card frame is
 * landscape (5.08 × 2.98 cm) and every stone photo is portrait, so a portrait
 * stone photo is turned a quarter; a project's inspiration photo (a room) is
 * never turned. Then it is cut from the middle to the frame's shape and made
 * small enough to keep the letter light.
 */
class StonePhoto
{
    /** The stone card frame's width over its height: 144 × 84.4 points in the template. */
    public const RATIO = 144 / 84.4;

    /** A project's inspiration photo, beside its stone cards: 110 × 84.4 points. */
    public const PROJECT_RATIO = 110 / 84.4;

    private const WIDTH = 1000;

    /**
     * The photo at `$path` on `$disk` as a JPEG file at `$ratio`, or null
     * when it is missing or cannot be read. A portrait photo is turned to
     * landscape first when `$turn`. Made once per photo and kept in the
     * framework cache folder: the editor writes a preview on every change,
     * and a new photo is a new path (or a new size) there.
     */
    public function file(string $path, string $diskName = 'public', float $ratio = self::RATIO, bool $turn = true): ?string
    {
        try {
            $disk = Storage::disk($diskName);

            if (! $disk->exists($path)) {
                return null;
            }

            $cached = storage_path('framework/cache/quotation-photos/'.sha1($diskName.'|'.$path.'|'.$disk->size($path).'|'.round($ratio, 4).'|'.(int) $turn).'.jpg');

            if (is_file($cached)) {
                return $cached;
            }

            $source = imagecreatefromstring((string) $disk->get($path));

            if ($source === false) {
                return null;
            }

            if ($turn && imagesy($source) > imagesx($source)) {
                $source = imagerotate($source, 90, 0) ?: $source;
            }

            $bytes = $this->jpeg($this->fit($source, $ratio));

            if ($bytes === null) {
                return null;
            }

            File::ensureDirectoryExists(dirname($cached));
            // Written whole, then moved in place, so a parallel preview never reads half a photo.
            $partial = $cached.'.'.Str::random(8);
            file_put_contents($partial, $bytes);
            rename($partial, $cached);

            return $cached;
        } catch (Throwable $e) {
            Log::warning('A photo could not be prepared for a quotation letter.', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** The middle of `$image` at the frame's shape, at most WIDTH pixels wide. */
    private function fit(GdImage $image, float $ratio): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width / $height > $ratio) {
            $cropHeight = $height;
            $cropWidth = (int) round($height * $ratio);
        } else {
            $cropWidth = $width;
            $cropHeight = (int) round($width / $ratio);
        }

        $targetWidth = max(1, min(self::WIDTH, $cropWidth));
        $targetHeight = max(1, (int) round($targetWidth / $ratio));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);

        imagecopyresampled(
            $target, $image,
            0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2),
            $targetWidth, $targetHeight, $cropWidth, $cropHeight,
        );

        return $target;
    }

    private function jpeg(GdImage $image): ?string
    {
        ob_start();
        $written = imagejpeg($image, null, 82);
        $bytes = ob_get_clean();

        return $written && is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}
