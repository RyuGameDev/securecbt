<?php

namespace App\Services\Media;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class MediaStore
{
    public function driver(string $disk): MediaDriver
    {
        return match ($disk) {
            'local' => app(LocalMedia::class),
            'telegram' => app(TelegramMedia::class),
            default => throw new RuntimeException('Penyedia media belum tersedia.'),
        };
    }

    public function upload(User $owner, UploadedFile $file): object
    {
        if (! $file->isValid() || $file->getSize() > config('media.limit') * 1048576) {
            $this->invalid();
        }
        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $info = @getimagesize($path);
        if (! $info || ! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) || $info['mime'] !== $mime ||
            $info[0] > 5000 || $info[1] > 5000 || $info[0] * $info[1] > 8000000) {
            $this->invalid();
        }
        $image = @imagecreatefromstring(file_get_contents($path));
        if (! $image) {
            $this->invalid();
        }
        try {
            if ($mime !== 'image/jpeg') {
                imagesavealpha($image, true);
            }
            ob_start();
            try {
                $ok = match ($mime) {
                    'image/jpeg' => imagejpeg($image, null, config('media.compress') ? 89 : 96),
                    'image/webp' => imagewebp($image, null, config('media.compress') ? 91 : 100),
                    'image/png' => imagepng($image, null, config('media.compress') ? 7 : 3),
                };
                $bytes = ob_get_contents();
            } finally {
                ob_end_clean();
            }
        } finally {
            unset($image);
        }
        if (! $ok || ! $bytes || strlen($bytes) > config('media.limit') * 1048576) {
            $this->invalid();
        }
        $hash = hash('sha256', $bytes);
        $disk = config('media.disk');

        return Cache::lock('media:upload:'.$owner->id.':'.$hash, 90)->block(10, function () use ($owner, $hash, $mime, $info, $bytes, $disk) {
            $existing = DB::table('media_files')->where(['user_id' => $owner->id, 'sha256' => $hash])->first();
            if ($existing) {
                return $existing;
            }
            $id = (string) Str::uuid();
            try {
                $remote = $this->driver($disk)->store($id, $bytes);
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['file' => 'Gambar gagal disimpan. Periksa penyedia media bersama administrator.']);
            }
            $row = ['id' => $id, 'user_id' => $owner->id, 'mime' => $mime, 'sha256' => $hash, 'size' => strlen($bytes),
                'width' => $info[0], 'height' => $info[1], 'disk' => $disk, 'remote_id' => $remote, 'created_at' => now()];
            DB::table('media_files')->insert($row);

            return (object) $row;
        });
    }

    public function read(object $media): string
    {
        $bytes = $this->driver($media->disk)->read($media);
        if (! hash_equals($media->sha256, hash('sha256', $bytes))) {
            throw new RuntimeException('Pemeriksaan integritas gambar gagal.');
        }

        return $bytes;
    }

    public function response(object $media): Response
    {
        try {
            return response($this->read($media), 200, ['Content-Type' => $media->mime, 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']);
        } catch (RuntimeException) {
            abort(503, 'Gambar sementara tidak tersedia. Hubungi pengawas.');
        }
    }

    public function assertAvailable(array $versions): void
    {
        $files = DB::table('media_files')->whereIn('id', DB::table('question_media')->whereIn('question_version_id', $versions)->select('media_file_id'))->get();
        foreach ($files as $file) {
            try {
                $this->read($file);
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['media' => 'Ada gambar yang tidak dapat dibaca. Periksa penyimpanan media.']);
            }
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['file' => 'Gunakan gambar JPEG, PNG, atau WebP yang valid, hingga '.config('media.limit').' MB, 5.000 piksel per sisi dan 8 megapiksel.']);
    }
}
