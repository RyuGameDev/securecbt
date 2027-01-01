<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class LocalMedia implements MediaDriver
{
    public function store(string $id, string $bytes): ?string
    {
        if (! Storage::disk('local')->put('media/'.$id, $bytes)) {
            throw new RuntimeException('Penyimpanan media tidak tersedia.');
        }

        return null;
    }

    public function read(object $media): string
    {
        return Storage::disk('local')->get('media/'.$media->id) ?? throw new RuntimeException('Media tidak ditemukan.');
    }

    public function healthy(): bool
    {
        return is_writable(Storage::disk('local')->path(''));
    }
}
