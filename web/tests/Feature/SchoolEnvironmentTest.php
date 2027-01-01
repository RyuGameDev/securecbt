<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchoolEnvironmentTest extends TestCase
{
    public function test_koneksi_mysql_dan_lingkungan_sekolah(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('id', app()->getLocale());
        $this->assertNotEmpty(config('school.name'));
        $this->get('/up')->assertOk();
    }
}
