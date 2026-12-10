<?php

namespace App\Services\Hr;

use Illuminate\Support\Facades\Storage;

class ContractThumbnail
{
    public function make(string $path): ?string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }
        $target = 'hr/contract-thumbnails/'.hash('sha256', $path).'.jpg';
        if ($disk->exists($target)) {
            return $target;
        }
        $fullPath = $disk->path($path);
        $info = @getimagesize($fullPath);
        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png'], true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 16000000) {
            return null;
        }
        try {
            $source = $info['mime'] === 'image/png' ? @imagecreatefrompng($fullPath) : @imagecreatefromjpeg($fullPath);
            if (! $source) {
                return null;
            }
            $scale = min(1, 480 / max($info[0], $info[1]));
            $width = max(1, (int) round($info[0] * $scale));
            $height = max(1, (int) round($info[1] * $scale));
            $thumb = imagecreatetruecolor($width, $height);
            if (! $thumb) {
                imagedestroy($source);
                return null;
            }
            imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
            ob_start();
            imagejpeg($thumb, null, 80);
            $bytes = ob_get_clean();
            imagedestroy($thumb);
            imagedestroy($source);
            if (! is_string($bytes) || $bytes === '') {
                return null;
            }
            $disk->put($target, $bytes);

            return $target;
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
