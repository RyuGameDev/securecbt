<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PhpExtensionsTest extends TestCase
{
    public function test_ekstensi_minimum_tersedia(): void
    {
        foreach (['pdo_mysql', 'gd', 'mbstring', 'zip', 'fileinfo', 'openssl', 'curl', 'intl', 'sodium'] as $extension) {
            $this->assertTrue(extension_loaded($extension), $extension);
        }
    }
}
