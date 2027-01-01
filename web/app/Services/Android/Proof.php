<?php

namespace App\Services\Android;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Proof
{
    public function publicKey(string $spki): string
    {
        $binary = base64_decode($spki, true);
        Rejected::ensure($binary !== false && strlen($binary) < 256 && hash_equals(base64_encode($binary), $spki));
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split($spki, 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = @openssl_pkey_get_public($pem);
        Rejected::ensure((bool) $key);
        $details = openssl_pkey_get_details($key);
        Rejected::ensure($details && $details['type'] === OPENSSL_KEYTYPE_EC && ($details['ec']['curve_name'] ?? null) === 'prime256v1');

        return $details['key'];
    }

    public function verify(string $key, string $data, string $signature): void
    {
        $bytes = base64_decode($signature, true);
        Rejected::ensure($bytes !== false && strlen($bytes) <= 80 && @openssl_verify($data, $bytes, $key, OPENSSL_ALGO_SHA256) === 1, 'INVALID_SIGNATURE');
    }

    public function validateRequest(Request $r, object $session): void
    {
        $nonce = (string) $r->header('X-CBT-Nonce');
        $timestamp = (string) $r->header('X-CBT-Time');
        $signature = (string) $r->header('X-CBT-Signature');
        $attempt = (string) ($r->route('attempt') ?? '0');
        $path = $r->getRequestUri();
        $origin = rtrim(config('app.url'), '/');
        Rejected::ensure($r->isMethod('POST') && $r->getRealMethod() === 'POST' && $r->isJson() &&
            hash_equals($origin, $r->getSchemeAndHttpHost()) && ! str_contains($path, '?') && ! str_contains($path, '%') &&
            ! str_contains($path, '#') && (string) ($session->exam_attempt_id ?? 0) === $attempt &&
            preg_match('/^[0-9]{10}$/D', $timestamp) && abs(now()->timestamp - (int) $timestamp) <= 90 &&
            Str::isUuid($nonce) && strtolower($nonce) === $nonce && strlen($signature) <= 128, 'INVALID_SIGNATURE');
        $canonical = implode("\n", ['CBT-1', $origin, 'POST', $path, hash('sha256', $r->getContent()), $timestamp, $nonce, $session->id, $attempt]);
        $this->verify($session->public_key, $canonical, $signature);
        // Di luar transaksi pengerjaan agar nonce tetap terpakai meski validasi jawaban gagal.
        Rejected::ensure(DB::table('request_nonces')->insertOrIgnore([
            'client_session_id' => $session->id, 'nonce' => $nonce, 'expires_at' => now()->addMinutes(4),
        ]) === 1, 'REQUEST_REPLAY');
    }
}
