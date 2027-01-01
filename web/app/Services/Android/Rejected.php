<?php

namespace App\Services\Android;

use RuntimeException;

final class Rejected extends RuntimeException
{
    public static function ensure(bool $ok, string $type = 'CLIENT_VERIFICATION_FAILED'): void
    {
        if (! $ok) {
            throw new self($type);
        }
    }
}
