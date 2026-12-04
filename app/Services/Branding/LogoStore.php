<?php

namespace App\Services\Branding;

use App\Models\School;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * School logo on the public disk. The upload is DECODED and RE-ENCODED as PNG (GD): whatever else the
 * file carried (metadata, scripts, polyglots) is dropped, and the size is capped at MAX_SIDE pixels.
 * SVG is not accepted: it can carry scripts. A new random name on every upload avoids stale caches.
 */
final class LogoStore
{
    public const MAX_SIDE = 600;

    public function store(School $school, UploadedFile $file): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($image === false) {
            throw new InvalidArgumentException(__('settings.identity.logo_unreadable'));
        }
        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);

        ob_start();
        imagepng($out, null, 9);
        $png = (string) ob_get_clean();

        $path = 'branding/'.$school->id.'/logo-'.Str::lower(Str::random(12)).'.png';
        Storage::disk('public')->put($path, $png);
        $this->delete($school->logo_path);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && str_starts_with($path, 'branding/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
