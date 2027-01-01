<?php

namespace Tests;

use App\Models\User;
use App\Support\Academics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class SchoolTestCase extends TestCase
{
    use RefreshDatabase;

    protected function account(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->setRoles([$role]);

        return $user->refresh();
    }

    protected array $sessionIds = [];

    protected function loginAs(User $user): static
    {
        $this->sessionIds[$user->id] ??= Str::random(40);
        session()->setId($this->sessionIds[$user->id]);

        return $this->actingAs($user)->withCredentials()->withCookie(config('session.cookie'), $this->sessionIds[$user->id])->withSession(['auth_version' => $user->auth_version]);
    }

    protected function school(): object
    {
        $year = DB::table('academic_years')->insertGetId(['name' => '2026/2027', 'active' => 1]);
        $semester = DB::table('semesters')->insertGetId(['academic_year_id' => $year, 'name' => 'Ganjil']);
        $class = DB::table('classrooms')->insertGetId(['academic_year_id' => $year, 'grade_level_id' => 1, 'code' => 'X-1']);
        $subject = DB::table('subjects')->insertGetId(['code' => 'MTK', 'name' => 'Matematika']);
        $room = DB::table('exam_rooms')->insertGetId(['code' => 'R1', 'name' => 'Ruang Utama']);
        $teacher = $this->account('guru', ['teacher_code' => 'G01']);
        $proctor = $this->account('pengawas', ['proctor_code' => 'P01']);
        $student = $this->account('siswa', ['username' => '00001', 'nis' => '00001', 'nisn' => '0012345678']);
        Academics::enroll($student, $class);
        $assignment = DB::table('teaching_assignments')->insertGetId(['classroom_id' => $class, 'semester_id' => $semester, 'subject_id' => $subject, 'user_id' => $teacher->id]);

        return (object) compact('year', 'semester', 'class', 'subject', 'room', 'teacher', 'proctor', 'student', 'assignment');
    }
}
