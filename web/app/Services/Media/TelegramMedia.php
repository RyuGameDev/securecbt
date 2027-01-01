<?php

namespace App\Services\Media;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class TelegramMedia implements MediaDriver
{
    private const ERROR = 'Layanan gambar eksternal tidak tersedia. Hubungi administrator.';

    private const MAX = 20000000;

    public function healthy(): bool
    {
        try {
            if (! $this->configured()) {
                return false;
            }
            $bot = $this->call('getMe')->json('result.is_bot');
            $chat = $this->call('getChat', ['chat_id' => (string) config('media.telegram.chat')])->json('result');

            return $bot === true && is_array($chat) && in_array($chat['type'] ?? null, ['channel', 'private'], true) &&
                ($chat['type'] === 'private' || (empty($chat['username']) && empty($chat['active_usernames']))) && (string) ($chat['id'] ?? '') === (string) config('media.telegram.chat');
        } catch (Throwable) {
            return false;
        }
    }

    private function configured(): bool
    {
        return config('media.telegram.approved') && config('media.cache') &&
            preg_match('/^[0-9]+:[a-zA-Z0-9_-]{20,}$/D', (string) config('media.telegram.token')) &&
            preg_match('/^-?[0-9]{1,20}$/D', (string) config('media.telegram.chat'));
    }

    public function store(string $id, string $bytes): string
    {
        if (! Str::isUuid($id) || strlen($bytes) > self::MAX || ! $this->healthy()) {
            throw new RuntimeException(self::ERROR);
        }
        // SendDocument menjaga bita hasil penyandian lokal. Jangan ulangi pengiriman dengan hasil ambigu.
        $sent = $this->call('sendDocument', ['chat_id' => (string) config('media.telegram.chat'), 'protect_content' => 'true',
            'disable_content_type_detection' => 'true', 'disable_notification' => 'true'], [$id, $bytes]);
        $remote = $sent->json('result.document.file_id');
        if (! is_string($remote) || strlen($remote) < 6 || strlen($remote) > 512) {
            throw new RuntimeException(self::ERROR);
        }
        $this->cache($id, $bytes);

        return $remote;
    }

    public function read(object $media): string
    {
        if (! Str::isUuid($media->id)) {
            throw new RuntimeException(self::ERROR);
        }
        $bytes = $this->cached($media);
        if ($bytes !== null) {
            return $bytes;
        }
        try {
            return Cache::lock('media:remote:'.$media->id, 65)->block(12, function () use ($media) {
                if (($copy = $this->cached($media)) !== null) {
                    return $copy;
                }
                try {
                    $bytes = $this->remote($media);
                } catch (RuntimeException) {
                    $local = Storage::disk('local')->get('media/'.$media->id);
                    if (! $this->matches($media, $local)) {
                        throw new RuntimeException(self::ERROR);
                    }
                    $bytes = $local;
                }
                $this->cache($media->id, $bytes);

                return $bytes;
            });
        } catch (LockTimeoutException) {
            throw new RuntimeException(self::ERROR);
        }
    }

    public function remote(object $media): string
    {
        if (empty($media->remote_id) || ! $this->configured()) {
            throw new RuntimeException(self::ERROR);
        }
        $details = $this->call('getFile', ['file_id' => $media->remote_id])->json('result');
        $path = $details['file_path'] ?? null;
        if (! is_string($path) || ! preg_match('~^[a-zA-Z0-9_/-]+(?:\.[a-zA-Z0-9]{1,8})?$~D', $path) ||
            ! isset($details['file_size']) || (int) $details['file_size'] !== $media->size || $media->size > self::MAX) {
            throw new RuntimeException(self::ERROR);
        }
        $bytes = $this->call($path, [], null, true)->body();
        if (! $this->matches($media, $bytes)) {
            throw new RuntimeException(self::ERROR);
        }

        return $bytes;
    }

    private function matches(object $file, ?string $bytes): bool
    {
        return is_string($bytes) && strlen($bytes) === $file->size && hash_equals($file->sha256, hash('sha256', $bytes));
    }

    private function cached(object $file): ?string
    {
        $bytes = Storage::disk('local')->get('media-cache/'.$file->id);

        return $this->matches($file, $bytes) ? $bytes : null;
    }

    private function cache(string $id, string $bytes): void
    {
        $disk = Storage::disk('local');
        if (! $disk->put('media-cache/'.$id, $bytes)) {
            throw new RuntimeException('Cache gambar tidak dapat ditulis.');
        }
    }

    private function call(string $operation, array $fields = [], ?array $file = null, bool $binary = false): Response
    {
        if (! $this->configured()) {
            throw new RuntimeException(self::ERROR);
        }
        $url = 'https://api.telegram.org/'.($binary ? 'file/' : '').'bot'.config('media.telegram.token').'/'.$operation;
        $tries = $file ? 1 : 2;
        for ($i = 0; $i < $tries; $i++) {
            try {
                $client = Http::withoutRedirecting()->withOptions(['debug' => false, 'verify' => true, 'progress' => function ($total, $downloaded) use ($binary) {
                    $limit = $binary ? self::MAX : 1048576;
                    if ($total > $limit || $downloaded > $limit) {
                        throw new RuntimeException(self::ERROR);
                    }
                }])->connectTimeout(4)->timeout($file ? 18 : 9);
                if ($file) {
                    $client->attach('document', $file[1], $file[0].'.bin', ['Content-Type' => 'application/octet-stream']);
                }
                $response = $binary ? $client->get($url) : $client->post($url, $fields);
                if ($response->ok() && ($binary || $response->json('ok') === true)) {
                    return $response;
                }
                if (! $response->serverError()) {
                    break;
                }
            } catch (Throwable) {
                // Jangan laporkan URL, badan respons, token, atau exception asli HTTP.
            }
            if ($i + 1 < $tries) {
                usleep(random_int(150000,350000));
            }
        }
        throw new RuntimeException(self::ERROR);
    }
}
