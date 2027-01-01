<?php

namespace App\Services\Android;

use Throwable;

final class Attestation
{
    private const KEY_OID = '1.3.6.1.4.1.11129.2.1.17';

    private const PROVISIONING_OID = '1.3.6.1.4.1.11129.2.1.30';

    public function __construct(private GoogleTrust $trust, private KeyDescription $description) {}

    public function verify(array $chain, string $challenge, string $publicKey): array
    {
        try {
            return $this->validate($chain, $challenge, $publicKey);
        } catch (Rejected $e) {
            throw $e;
        } catch (Throwable) {
            throw new Rejected('CLIENT_VERIFICATION_FAILED');
        }
    }

    private function validate(array $chain, string $challenge, string $publicKey): array
    {
        Rejected::ensure(count($chain) >= 2 && count($chain) <= 8 && array_is_list($chain));
        [$roots,$deny] = $this->trust->current();
        $certs = $pems = $fingerprints = [];
        $description = null;
        $root = count($chain) - 1;
        foreach ($chain as $i => $base64) {
            Rejected::ensure(is_string($base64) && strlen($base64) <= 24576 && base64_decode($base64, true) !== false);
            $pems[$i] = "-----BEGIN CERTIFICATE-----\n".chunk_split($base64, 64, "\n")."-----END CERTIFICATE-----\n";
            $cert = @openssl_x509_read($pems[$i]);
            Rejected::ensure((bool) $cert);
            $certs[$i] = $cert;
            $parsed = openssl_x509_parse($cert);
            $fingerprint = openssl_x509_fingerprint($cert, 'sha256');
            Rejected::ensure($parsed && $fingerprint && ! isset($fingerprints[$fingerprint]) && ! empty($parsed['serialNumberHex']));
            $fingerprints[$fingerprint] = true;
            $serial = $this->trust->serial($parsed['serialNumberHex']);
            Rejected::ensure(! isset($deny[$serial]) && $parsed['validFrom_time_t'] <= time() && $parsed['validTo_time_t'] >= time());
            $extensions = $parsed['extensions'] ?? [];
            if (isset($extensions[self::KEY_OID])) {
                // Bukti paling dekat akar harus berada pada kunci penanda tangan. Tolak perpanjangan rantai.
                Rejected::ensure($i === 0);
                $description = $extensions[self::KEY_OID];
            }
            if (isset($extensions[self::PROVISIONING_OID])) {
                Rejected::ensure($i === 1);
            }
            if ($i === 0) {
                $key = @openssl_pkey_get_public($cert);
                Rejected::ensure($key && hash_equals($publicKey, openssl_pkey_get_details($key)['key']));
            } else {
                Rejected::ensure(str_contains($extensions['basicConstraints'] ?? '', 'CA:TRUE') && @openssl_x509_verify($certs[$i - 1], $cert) === 1);
            }
            if ($i === $root) {
                Rejected::ensure(in_array($fingerprint, $roots, true) && @openssl_x509_verify($cert, $cert) === 1);
            }
        }
        Rejected::ensure(is_string($description));
        $this->path($certs[0], $pems[$root], array_slice($pems, 1, -1));

        return $this->description->verify($description, $challenge);
    }

    private function path(\OpenSSLCertificate $leaf, string $root, array $issuers): void
    {
        $anchor = tempnam(storage_path('framework/cache'), 'ca_');
        $rest = tempnam(storage_path('framework/cache'), 'inter_');
        try {
            Rejected::ensure($anchor && $rest && file_put_contents($anchor, $root) !== false && file_put_contents($rest, implode('', $issuers)) !== false);
            Rejected::ensure(@openssl_x509_checkpurpose($leaf, X509_PURPOSE_ANY, [$anchor], $issuers ? $rest : null) === true);
        } finally {
            if ($anchor) {
                @unlink($anchor);
            }
            if ($rest) {
                @unlink($rest);
            }
        }
    }
}
