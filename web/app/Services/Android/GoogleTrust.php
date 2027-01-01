<?php

namespace App\Services\Android;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

final class GoogleTrust
{
    public const ROOTS = 'https://android.googleapis.com/attestation/root';

    public const STATUS = 'https://android.googleapis.com/attestation/status';

    public function refresh(): array
    {
        $source = Http::acceptJson()->withoutRedirecting()->connectTimeout(6)->timeout(20)->get(self::ROOTS)->throw();
        $status = Http::acceptJson()->withoutRedirecting()->connectTimeout(6)->timeout(20)->get(self::STATUS)->throw();
        $entries = $status->json('entries');
        $list = $source->json();
        Rejected::ensure($source->ok() && $status->ok() && is_array($list) && $list && count($list) < 64 && is_array($entries) && $entries);
        $roots = [];
        $unsupported = 0;
        foreach ($list as $pem) {
            Rejected::ensure(is_string($pem) && strlen($pem) < 20000 && str_contains($pem, 'BEGIN CERTIFICATE'));
            try {
                $cert = @openssl_x509_read($pem);
                if (! $cert || ! @openssl_pkey_get_public($cert) || @openssl_x509_verify($cert, $cert) !== 1) {
                    $unsupported++;

                    continue;
                }
                $fingerprint = openssl_x509_fingerprint($cert, 'sha256');
                Rejected::ensure(is_string($fingerprint));
                $roots[] = $fingerprint;
            } catch (Throwable) {
                $unsupported++;
            }
        }
        Rejected::ensure(count($roots) > 0);
        $revoked = [];
        foreach ($entries as $serial => $entry) {
            Rejected::ensure(ctype_xdigit((string) $serial) && isset($entry['status']) && is_string($entry['status']));
            $revoked[] = $this->serial((string) $serial);
        }
        $ttl = 3600;
        foreach ([$source, $status] as $response) {
            if (preg_match('/\bmax-age=(\d+)/i', $response->header('Cache-Control'), $m)) {
                $ttl = min($ttl, (int) $m[1] - (int) $response->header('Age'));
            }
        }
        Rejected::ensure($ttl > 0);
        DB::table('android_trust')->updateOrInsert(['id' => 1], [
            'roots' => json_encode($roots, JSON_THROW_ON_ERROR), 'revoked' => json_encode($revoked, JSON_THROW_ON_ERROR),
            'unsupported' => $unsupported, 'updated_at' => now(), 'valid_until' => now()->addSeconds($ttl),
        ]);

        return [count($roots), count($revoked), $unsupported, $ttl];
    }

    public function serial(string $serial): string
    {
        return strtolower(ltrim($serial, '0')) ?: '0';
    }

    public function current(): array
    {
        $record = DB::table('android_trust')->where('id', 1)->where('valid_until', '>', now())->first();
        Rejected::ensure((bool) $record);

        return [json_decode($record->roots, true, 8, JSON_THROW_ON_ERROR), array_flip(json_decode($record->revoked, true, 8, JSON_THROW_ON_ERROR))];
    }
}
