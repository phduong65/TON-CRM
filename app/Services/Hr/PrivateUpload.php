<?php

namespace App\Services\Hr;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PrivateUpload
{
    public function store(?UploadedFile $file, string $folder): ?string
    {
        if (! $file) {
            return null;
        }
        $path = $file->store($folder, 'local');
        throw_unless($path, \RuntimeException::class, 'Không thể lưu file.');

        return $path;
    }

    public function discard(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}
