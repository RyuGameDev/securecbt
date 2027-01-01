<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Imports\ImportPlan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\SchoolTestCase;

class ImportTest extends SchoolTestCase
{
    private function upload(array $rows, string $kind = 'siswa', string $mode = 'create', bool $create = false): object
    {
        $csv = implode(',', ImportPlan::COLUMNS[$kind])."\n".implode("\n", $rows);
        $data = ['kind' => $kind, 'mode' => $mode, 'file' => UploadedFile::fake()->createWithContent('data.csv', $csv)];
        if ($create) {
            $data['create_classes'] = '1';
        }
        $this->post('/admin/impor', $data)->assertSessionHasNoErrors()->assertRedirect();

        return DB::table('import_batches')->where('user_id', auth()->id())->orderByDesc('created_at')->get()
            ->first(fn ($batch) => $batch->processed === 0 && $batch->mode === $mode && $batch->kind === $kind);
    }

    public function test_import_lima_ratus_siswa_dan_pengulangan_batch(): void
    {
        $s = $this->school();
        $admin = $this->account('developer');
        $this->loginAs($admin);
        $rows = [];
        for ($i = 1; $i <= 500; $i++) {
            $rows[] = sprintf('%06d,%010d,Siswa %03d,X,X-2,aktif', $i, $i, $i);
        }
        $batch = $this->upload($rows, create: true);
        $this->get('/admin/impor/'.$batch->id)->assertOk()->assertSee('0000000001');
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('classrooms', 1);
        $this->assertStringNotContainsString('Siswa 001', DB::table('import_rows')->first()->payload);
        $this->loginAs($this->account('developer'))->get('/admin/impor/'.$batch->id)->assertNotFound();
        $this->loginAs($admin);
        for ($offset = 0; $offset < 500; $offset += 25) {
            $response = $this->postJson('/admin/impor/'.$batch->id, ['confirm' => 1, 'offset' => $offset])
                ->assertOk()->assertJsonPath('succeeded', $offset + 25);
            $this->assertSame(25, substr_count($response->json('cards'), 'Kata sandi awal'));
        }
        $this->assertDatabaseCount('student_enrollments', 501);
        $this->assertDatabaseCount('classrooms', 2);
        $this->assertDatabaseHas('users', ['username' => '000001', 'nis' => '000001', 'nisn' => '0000000001', 'must_change' => 1]);
        $this->postJson('/admin/impor/'.$batch->id, ['confirm' => 1, 'offset' => 475])->assertConflict();
        $other = $this->upload([$rows[0]]);
        $this->assertNotNull(DB::table('import_rows')->where('batch_id', $other->id)->value('error'));
        $this->postJson('/admin/impor/'.$other->id, ['confirm' => 1, 'offset' => 0])->assertJsonPath('succeeded', 0);
        $update = $this->upload([$rows[0], $rows[0]], mode: 'upsert');
        $this->postJson('/admin/impor/'.$update->id, ['confirm' => 1, 'offset' => 0])->assertJsonPath('succeeded', 1)->assertJsonPath('cards', '');
        $this->assertSame(1, User::where('nis', '000001')->count());
    }

    public function test_xlsx_template_leading_zero_formula_protection_and_export(): void
    {
        $this->school();
        $this->loginAs($this->account('developer'));
        $this->get('/admin/impor')->assertOk();
        $response = $this->get('/admin/impor/template/siswa')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::load($path);
            $this->assertSame('nis', $book->getActiveSheet()->getCell('A1')->getValue());
            $sheet = $book->getActiveSheet();
            foreach (['00023', '0000023123', '=1+2', 'X', 'X-1', 'aktif'] as $col => $text) {
                $sheet->setCellValueExplicit([$col + 1, 2], $text, 's');
            }
            (new Xlsx($book))->save($path);
            $this->post('/admin/impor', ['kind' => 'siswa', 'mode' => 'create', 'file' => UploadedFile::fake()->createWithContent('siswa.xlsx', file_get_contents($path))])->assertSessionHasNoErrors();
            $id = DB::table('import_batches')->value('id');
            $this->postJson('/admin/impor/'.$id, ['confirm' => 1, 'offset' => 0])->assertJsonPath('succeeded', 1);
            $this->assertDatabaseHas('users', ['nis' => '00023', 'nisn' => '0000023123']);
            $bytes = $this->get('/admin/pengguna/ekspor')->assertOk()->streamedContent();
            file_put_contents($path, $bytes);
            $export = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('A4', $export->getFreezePane());
            $this->assertSame('s', $export->getCell('C4')->getDataType());
            $this->assertStringContainsString('0000023123', json_encode($export->toArray()));
            $sheet->setCellValue('C2', '=1+2');
            (new Xlsx($book))->save($path);
            $this->post('/admin/impor', ['kind' => 'siswa', 'mode' => 'create', 'file' => UploadedFile::fake()->createWithContent('sel.xlsx', file_get_contents($path))])->assertSessionHasErrors('file');
        } finally {
            unlink($path);
        }
    }

    public function test_staff_assignment_and_secure_cards(): void
    {
        $s = $this->school();
        $secret = Str::random(24);
        $admin = $this->account('developer', ['password' => $secret]);
        $this->loginAs($admin);
        $this->get('/admin/pengguna')->assertOk();
        $this->get('/admin/pengguna/baru')->assertOk();
        $this->get('/admin/pengguna/'.$s->student->id)->assertOk();
        foreach (['guru' => 'GG1,00022,Pengajar,guru1,guru1@example.test', 'pengawas' => 'PL2,Petugas,awas1,', 'penugasan' => 'GG1,MTK,X-1,2026/2027,Ganjil'] as $kind => $row) {
            $batch = $this->upload([$row], $kind);
            $this->postJson('/admin/impor/'.$batch->id, ['confirm' => 1, 'offset' => 0])->assertJsonPath('succeeded', 1);
        }
        $this->assertDatabaseCount('teaching_assignments', 2);
        $bad = $this->upload(['034,0000003214,Nama,X,X-3,aktif']);
        $this->get('/admin/impor/'.$bad->id)->assertSee('Kelas belum tersedia');
        $this->get('/admin/impor/'.$bad->id.'/kesalahan')->assertOk();
        $data = ['action' => 'reset', 'ids' => [$s->student->id]];
        $this->post('/admin/pengguna/operasi', $data)->assertSessionHasErrors('current_password');
        $result = $this->post('/admin/pengguna/operasi', $data + ['current_password' => $secret])->assertOk();
        preg_match('/<dd class="mono">([a-zA-Z0-9]{16})<\/dd>/', $result->getContent(), $matches);
        $this->assertTrue(Hash::check($matches[1], $s->student->refresh()->password));
        $this->assertStringNotContainsString($matches[1], json_encode(DB::table('audit_logs')->get()));
        $this->post('/admin/pengguna/operasi',['action' => 'kartu', 'ids' => [$s->student->id]])->assertDontSee($matches[1]);
        $this->post('/admin/pengguna/operasi',['action' => 'nonaktif', 'ids' => [$admin->id]])->assertForbidden();
    }
}
