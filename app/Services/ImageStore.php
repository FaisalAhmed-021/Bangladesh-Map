<?php

namespace App\Services;

use App\Models\PlaceImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shrinks an uploaded photo (max 1400 px, JPEG) and stores it in the database. */
class ImageStore
{
    public static function save(UploadedFile $file, int $placeId, int $order, bool $cover): PlaceImage
    {
        $raw = file_get_contents($file->getRealPath());
        $src = @imagecreatefromstring($raw);
        if (! $src) {
            throw ValidationException::withMessages(['images' => 'One of the files could not be read as an image.']);
        }

        if (function_exists('exif_read_data') && in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            $exif = @exif_read_data($file->getRealPath());
            $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
            if ($rot) {
                $src = imagerotate($src, $rot, 0) ?: $src;
            }
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 1400 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 78);
        $jpeg = ob_get_clean();

        return DB::transaction(function () use ($placeId, $order, $cover, $jpeg) {
            $image = PlaceImage::create([
                'place_id' => $placeId,
                'path' => 'db',
                'sort_order' => $order,
                'is_cover' => $cover,
            ]);
            DB::table('place_image_data')->insert([
                'place_image_id' => $image->id,
                'mime' => 'image/jpeg',
                'data' => base64_encode($jpeg),
            ]);

            return $image;
        });
    }
}