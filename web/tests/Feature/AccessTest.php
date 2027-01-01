<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Academics;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\SchoolTestCase;

final class AccessTest extends SchoolTestCase
{
    public static function roles(): array
    {
        return array_map(fn ($role) => [$role], User::ROLES);
    }

    #[DataProvider('roles')]
    public function test_login_dan_batas_empat_peran(string $role): void
    {
        $secret = Str::random(20);
        $user = $this->account($role, ['password' => $secret]);
        $this->get('/masuk')->assertOk()->assertSee(config('school.name'))->assertHeader('X-Frame-Options', 'DENY');
        $this->post('/masuk', ['username' => $user->username, 'password' => $secret])->assertRedirect('/beranda');
        $this->assertAuthenticatedAs($user);
        $this->get('/beranda')->assertOk()->assertSee($user->name);
        $this->get('/admin/akademik')->assertStatus($role === 'developer' ? 200 : 403);
        $this->get('/admin/audit')->assertStatus($role === 'developer' ? 200 : 403);
        $this->get('/guru/kelas')->assertStatus($role === 'guru' ? 200 : 403);
        $this->post('/keluar')->assertRedirect('/masuk');
        $this->assertGuest();
    }

    public function test_audit_can_be_searched_by_visible_indonesian_label_and_internal_code(): void
    {
        $admin = $this->account('developer');
        $this->loginAs($admin);
        Audit::record('nilai.esai', 45, ['reason' => 'Penerapan rubrik']);
        Audit::record('pengawas.code', 46, ['generation' => 2]);
        $this->get('/beranda')->assertOk()->assertSee('Esai dikoreksi')->assertSee('Kode buka diterbitkan');
        $this->get('/admin/audit?q=DIKOREKSI')->assertOk()->assertSee('Esai dikoreksi')
            ->assertSee('Alasan · Penerapan rubrik')->assertDontSee('Kode buka diterbitkan');
        $this->get('/admin/audit?q=pengawas.code')->assertOk()->assertSee('Kode buka diterbitkan')
            ->assertSee('Generasi kunci · 2')->assertDontSee('Esai dikoreksi');
        $this->loginAs($this->account('guru'))->get('/admin/audit?q=dikoreksi')->assertForbidden();
    }

    public function test_no_public_signup_inactive_users_and_password_rotation(): void
    {
        $this->get('/register')->assertNotFound();
        $secret = Str::random(20);
        $next = Str::random(20);
        $user = $this->account('siswa', ['password' => $secret, 'must_change' => true]);
        $this->post('/masuk', ['username' => $user->username, 'password' => $secret])->assertRedirect('/profil');
        $this->get('/beranda')->assertRedirect('/profil');
        $this->post('/profil/sandi', ['current_password' => $secret, 'password' => $next, 'password_confirmation' => $next])->assertRedirect('/beranda');
        $this->get('/beranda')->assertOk();
        $user->refresh()->update(['status' => 'nonaktif']);
        $this->loginAs($user)->get('/beranda')->assertUnauthorized();
        $this->post('/masuk', ['username' => $user->username, 'password' => $next])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_kenaikan_kelas_menyimpan_histori_dan_penugasan_terbatas(): void
    {
        $s = $this->school();
        $year = DB::table('academic_years')->insertGetId(['name' => '2027/2028']);
        $next = DB::table('classrooms')->insertGetId(['academic_year_id' => $year, 'grade_level_id' => 2, 'code' => 'XI-1']);
        Academics::enroll($s->student, $next);
        Academics::enroll($s->student, $next);
        $this->assertDatabaseCount('student_enrollments', 2);
        $this->assertDatabaseHas('student_enrollments', ['user_id' => $s->student->id, 'classroom_id' => $s->class, 'current' => null]);
        $this->assertDatabaseHas('student_enrollments', ['user_id' => $s->student->id, 'classroom_id' => $next, 'current' => 1]);
        $this->loginAs($s->teacher)->get('/guru/kelas')->assertSee('Matematika');
        $this->loginAs($this->account('guru'))->get('/guru/kelas')->assertDontSee('Matematika');
        $admin = $this->account('developer');
        $this->loginAs($admin)->post('/admin/akademik/penugasan', [
            'user_id' => $s->teacher->id, 'classroom_id' => $next, 'subject_id' => $s->subject, 'semester_id' => $s->semester,
        ])->assertSessionHasErrors('semester_id');
        foreach (['tahun', 'semester', 'tingkat', 'kelas', 'mapel', 'ruang', 'penugasan'] as $section) {
            $this->get('/admin/akademik/'.$section)->assertOk();
        }
    }

    public function test_admin_command_does_not_accept_password_as_argument(): void
    {
        $secret = Str::random(24);
        $this->artisan('cbt:admin', ['username' => 'operasional', '--name' => 'Pengelola Ujian'])
            ->expectsQuestion('Kata sandi (minimal 14 karakter)', $secret)->expectsQuestion('Ulangi kata sandi', $secret)->assertSuccessful();
        $user = User::where('username', 'operasional')->firstOrFail();
        $this->assertTrue($user->has('developer'));
        $this->assertNotEquals($secret, $user->password);
        $this->assertStringNotContainsString($secret,json_encode(DB::table('audit_logs')->get()));
    }
}
