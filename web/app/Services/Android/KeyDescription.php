<?php

namespace App\Services\Android;

use phpseclib4\File\ASN1;
use phpseclib4\File\ASN1\Constructed;

/**
 * Hanya dijalankan untuk ekstensi sertifikat yang sudah lolos validasi jalur.
 * phpseclib membaca tag dan panjang. Batas di sini mengikuti struktur KeyDescription AOSP.
 */
final class KeyDescription
{
    public function verify(string $encoded, string $challenge): array
    {
        Rejected::ensure(strlen($encoded) <= 12288);
        $d = $this->sequence($this->one($encoded), 8);
        $version = $this->number($d[0]);
        $level = $this->number($d[1], ASN1::TYPE_ENUMERATED);
        $this->number($d[2]);
        $keyLevel = $this->number($d[3], ASN1::TYPE_ENUMERATED);
        Rejected::ensure($version >= 2 && in_array($level, [1, 2], true) && in_array($keyLevel, [1, 2], true));
        Rejected::ensure(hash_equals($challenge, $this->octets($d[4])));
        $this->octets($d[5]);
        $soft = $this->authorizations($d[6]);
        $hard = $this->authorizations($d[7]);
        Rejected::ensure(isset($soft[709],$hard[704],$hard[702],$hard[1],$hard[2]) && ! isset($soft[704]) && ! isset($hard[709]));
        Rejected::ensure($this->number($hard[702]) === 0 && $this->number($hard[2]) === 3);
        $purposes = array_map(fn ($n) => $this->number($n), $this->children($hard[1], ASN1::TYPE_SET));
        Rejected::ensure(in_array(2, $purposes, true) && ! in_array(7, $purposes, true));
        $boot = $this->children($hard[704], ASN1::TYPE_SEQUENCE);
        Rejected::ensure(in_array(count($boot), [3, 4], true) && $this->octets($boot[0]) !== '');
        $this->expect($boot[1], ASN1::TYPE_BOOLEAN);
        Rejected::ensure($boot[1]['content']->value === true && $this->number($boot[2], ASN1::TYPE_ENUMERATED) === 0);
        if (isset($boot[3])) {
            Rejected::ensure($this->octets($boot[3]) !== '');
        }
        $app = $this->sequence($this->one($this->octets($soft[709])), 2);
        $packages = $this->children($app[0], ASN1::TYPE_SET);
        Rejected::ensure(count($packages) === 1);
        [$name,$code] = $this->sequence($packages[0], 2);
        $package = (string) config('exam.android.package');
        Rejected::ensure($package !== '' && hash_equals($package, $this->octets($name)));
        $appVersion = $this->number($code);
        Rejected::ensure($appVersion >= max(1, config('exam.android.minimum')), 'APK_VERSION_REJECTED');
        $signers = $this->children($app[1], ASN1::TYPE_SET);
        Rejected::ensure(count($signers) > 0);
        $accepted = [];
        foreach ($signers as $signer) {
            $digest = bin2hex($this->octets($signer));
            Rejected::ensure(strlen($digest) === 64 && in_array($digest, config('exam.android.certificates'), true));
            $accepted[] = $digest;
        }

        return ['version' => $appVersion, 'attestation' => $level === 2 ? 'StrongBox' : 'TEE', 'key_level' => $keyLevel === 2 ? 'StrongBox' : 'TEE',
            'boot' => 'verified', 'package' => $package, 'signers' => $accepted];
    }

    private function one(string $bytes): array
    {
        $list = $this->read($bytes);
        Rejected::ensure(count($list) === 1);

        return $list[0];
    }

    private function read(string $bytes): array
    {
        $nodes = [];
        while ($bytes !== '') {
            Rejected::ensure(count($nodes) < 100);
            $node = ASN1::decodeBER($bytes);
            $size = $node['headerlength'] + $node['length'];
            Rejected::ensure($size >= 2 && $size <= strlen($bytes));
            $nodes[] = $node;
            $bytes = substr($bytes, $size);
        }

        return $nodes;
    }

    private function authorizations(array $sequence): array
    {
        $out = [];
        foreach ($this->children($sequence, ASN1::TYPE_SEQUENCE) as $field) {
            Rejected::ensure(isset($field['constant']) && $field['type'] === ASN1::CLASS_CONTEXT_SPECIFIC &&
                $field['content'] instanceof Constructed && ! isset($out[$field['constant']]));
            $out[$field['constant']] = $this->one($field['content']->getEncodedWithoutHeader());
        }

        return $out;
    }

    private function sequence(array $node, int $length): array
    {
        $items = $this->children($node, ASN1::TYPE_SEQUENCE);
        Rejected::ensure(count($items) === $length);

        return $items;
    }

    private function expect(array $node, int $type): void
    {
        Rejected::ensure(! isset($node['constant']) && $node['type'] === $type);
    }

    private function children(array $node, int $type): array
    {
        $this->expect($node, $type);
        Rejected::ensure($node['content'] instanceof Constructed);

        return $this->read($node['content']->getEncodedWithoutHeader());
    }

    private function number(array $node, int $type = ASN1::TYPE_INTEGER): int
    {
        $this->expect($node, $type);
        $v = (string) $node['content'];
        Rejected::ensure(ctype_digit($v) && strlen($v) <= 10);

        return (int) $v;
    }

    private function octets(array $node): string
    {
        $this->expect($node,ASN1::TYPE_OCTET_STRING);

        return (string) $node['content'];
    }
}
