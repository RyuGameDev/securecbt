<?php

namespace Tests\Feature;

use App\Services\Media\MediaMaintenance;
use App\Services\Media\MediaStore;
use App\Services\Media\TelegramMedia;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\ExamTestCase;
use ZipArchive;

final class OperationsTest extends ExamTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_health_and_portal_are_separated(): void
    {
        $s = $this->school();
        $secret = Str::random(40);
        config(['media.telegram.token' => $secret, 'app.url' => 'https://cbt.example.test']);
        $this->get('/aplikasi')->assertOk()->assertSee('Safe Exam Browser')->assertSee('data-qr')->assertDontSee($secret);
        $this->loginAs($s->student)->get('/admin/sistem')->assertForbidden();
        $this->loginAs($s->proctor)->post('/admin/sistem/media', ['action' => 'warm'])->assertForbidden();
        $this->loginAs($this->account('developer'))->get('/admin/sistem')->assertOk()->assertSee('MySQL')->assertSee('Cron terakhir')->assertDontSee($secret);
        $this->post('/admin/sistem/media', ['action' => 'warm'])->assertSessionHasNoErrors();
        $this->post('/admin/sistem/media', ['action' => 'cleanup'])->assertSessionHasNoErrors();
        $this->artisan('cbt:media check')->assertSuccessful();
    }

    public function test_apk_approved_digest_publication_and_integrity(): void
    {
        $admin = $this->account('developer');
        $zip = new ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'cbt-release-');
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('AndroidManifest.xml', 'test envelope');
        $zip->addFromString('classes.dex', random_bytes(2048));
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);
        $digest = hash('sha256', $bytes);
        $upload = fn () => ['version_code' => 42, 'version_name' => '1.2.0', 'approved' => true, 'notes' => 'Perbaikan layar kecil',
            'apk' => UploadedFile::fake()->createWithContent('release.apk', $bytes)];
        $this->loginAs($this->account('guru'))->post('/admin/aplikasi/android', $upload())->assertForbidden();
        $this->loginAs($admin)->post('/admin/aplikasi/android', $upload())->assertSessionHasErrors('apk');
        $this->assertDatabaseCount('apk_releases', 0);
        config(['exam.android.releases' => [$digest], 'exam.android.package' => 'id.schoolcbt.exam', 'exam.android.certificates' => [hash('sha256', 'test')]]);
        $this->post('/admin/aplikasi/android', $upload())->assertRedirect();
        $release = DB::table('apk_releases')->firstOrFail();
        $url = '/aplikasi/android/'.$release->id;
        $this->get($url)->assertNotFound();
        $this->post('/admin'.$url, ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->get('/aplikasi')->assertOk()->assertSee($digest)->assertSee('Perbaikan layar kecil');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        Storage::disk('local')->put($release->path, 'different');
        $this->get($url)->assertStatus(503);
        $this->post('/admin'.$url, ['action' => 'revoke'])->assertSessionHasNoErrors();
        $this->get($url)->assertNotFound();
    }

    private function settingsForProvider(): string
    {
        $token = '12345:'.Str::random(32);
        config(['media.disk' => 'telegram', 'media.cache' => true, 'media.telegram.approved' => true, 'media.telegram.chat' => '-9182', 'media.telegram.token' => $token]);

        return $token;
    }

    public function test_telegram_proxy_cache_migration_and_cleanup_with_offline_local_copy(): void
    {
        $token = $this->settingsForProvider();
        $s = $this->school();
        $image = null;
        $reads = 0;
        $requests = 0;
        Http::fake(function (Request $r) use (&$reads, &$image, &$requests) {
            $requests++;
            if (str_ends_with($r->url(), '/getMe')) {
                return Http::response(['ok' => true, 'result' => ['is_bot' => true]]);
            }
            if (str_ends_with($r->url(), '/getChat')) {
                return Http::response(['ok' => true, 'result' => ['type' => 'channel', 'id' => -9182]]);
            }
            if (str_ends_with($r->url(), '/sendDocument')) {
                return Http::response(['ok' => true, 'result' => ['document' => ['file_id' => 'reference01']]]);
            }
            if (str_ends_with($r->url(), '/getFile')) {
                $reads++;
                if ($reads === 1) {
                    return Http::response([], 503);
                }
                if ($reads >= 3) {
                    return Http::response([], 404);
                }

                return Http::response(['ok' => true, 'result' => ['file_path' => 'documents/file_1.bin', 'file_size' => strlen($image)]]);
            }
            if (str_ends_with($r->url(), '/documents/file_1.bin')) {
                return Http::response($image);
            }

            return Http::response([], 404);
        });
        $store = app(MediaStore::class);
        $file = $store->upload($s->teacher, UploadedFile::fake()->image('private.png', 52, 44));
        $this->assertSame('telegram', $file->disk);
        $image = $store->read($file);
        $this->assertSame(3, $requests);
        $cache = 'media-cache/'.$file->id;
        Storage::disk('local')->assertExists($cache);
        Storage::disk('local')->delete($cache);
        $this->assertSame($image, $store->read($file));
        $this->assertSame(2, $reads);
        $this->loginAs($s->teacher)->get('/media/'.$file->id)->assertOk()->assertContent($image)->assertDontSee($token);
        $this->loginAs($s->student)->get('/media/'.$file->id)->assertForbidden();
        $this->assertSame(2, $reads);
        $this->artisan('cbt:media backup')->assertSuccessful();
        Storage::disk('local')->assertExists('media/'.$file->id);
        $this->travel(9)->days();
        $this->assertEquals(1, app(MediaMaintenance::class)->cleanup(7));
        Storage::disk('local')->assertMissing($cache);
        $this->assertSame($image, $store->read($file));
        $this->assertEquals(3, $reads);
        $this->artisan('cbt:media migrate --to=local')->assertSuccessful();
        $this->assertDatabaseHas('media_files', ['id' => $file->id, 'disk' => 'telegram']);
        $this->artisan('cbt:media migrate --to=local --apply')->assertSuccessful();
        $this->assertDatabaseHas('media_files', ['id' => $file->id, 'disk' => 'local', 'remote_id' => null]);
        $this->assertStringNotContainsString($token, DB::table('audit_logs')->get()->toJson());
    }

    public function test_no_external_traffic_without_approval_and_no_token_in_failures(): void
    {
        $secret = $this->settingsForProvider();
        config(['media.telegram.approved' => false]);
        Http::fake(fn () => throw new RuntimeException('private '.$secret));
        $provider = app(TelegramMedia::class);
        $this->assertFalse($provider->healthy());
        Http::assertNothingSent();
        config(['media.telegram.approved' => true]);
        $this->assertFalse($provider->healthy());
        try {
            $provider->store((string) Str::uuid(), 'image');
            $this->fail('Unggahan harus ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($secret,$e->getMessage());
            $this->assertNull($e->getPrevious());
        }
    }
}
