<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Academics
{
    public static function classes(bool $available = true): Builder
    {
        return DB::table('classrooms as c')->join('academic_years as y', 'c.academic_year_id', '=', 'y.id')
            ->join('grade_levels as l', 'l.id', '=', 'c.grade_level_id')
            ->when($available, fn ($q) => $q->whereNull('c.archived_at')->whereNull('l.archived_at')->whereNull('y.archived_at'))
            ->select('c.*', 'l.name as level', 'y.name as year', 'y.active as active_year');
    }

    public static function assignments(?int $teacher = null, bool $available = true): Builder
    {
        return DB::table('teaching_assignments as t')->join('classrooms as c', 'c.id', '=', 't.classroom_id')
            ->join('academic_years as y', 'c.academic_year_id', '=', 'y.id')->join('semesters as s', 's.id', '=', 't.semester_id')
            ->join('grade_levels as l', 'l.id', '=', 'c.grade_level_id')
            ->join('subjects as m', 'm.id', '=', 't.subject_id')->join('users as u', 'u.id', '=', 't.user_id')
            ->whereColumn('s.academic_year_id', 'c.academic_year_id')
            ->when($teacher, fn ($q) => $q->where('t.user_id', $teacher))
            ->when($available, fn ($q) => $q->whereNull('t.archived_at')->whereNull('m.archived_at')->whereNull('s.archived_at')
                ->whereNull('c.archived_at')->whereNull('y.archived_at')->whereNull('l.archived_at')->where('u.status', 'aktif')
                ->whereIn('u.id', DB::table('role_user')->select('user_id')->where('role', 'guru')))
            ->select('t.*', 'u.name as teacher', 'c.code as classroom', 'm.name as subject', 'm.code as subject_code',
                'y.name as year', 's.name as semester', 'c.academic_year_id', 'l.name as level');
    }

    public static function people(string $role): Builder
    {
        return DB::table('users as u')->join('role_user as r', 'u.id', '=', 'r.user_id')->where('r.role', $role)
            ->where('u.status', 'aktif')->orderBy('u.name')->select('u.id', 'u.name', 'u.username', 'u.teacher_code', 'u.proctor_code');
    }

    public static function enroll(User $student, ?int $classroom): void
    {
        DB::transaction(function () use ($student, $classroom) {
            $user = User::lockForUpdate()->findOrFail($student->id);
            if (! in_array('siswa', $user->roles(), true)) {
                throw ValidationException::withMessages(['classroom_id' => 'Pilih akun siswa.']);
            }
            if ($classroom !== null && ! self::classes()->where('c.id', $classroom)->exists()) {
                throw ValidationException::withMessages(['classroom_id' => 'Kelas tidak tersedia.']);
            }
            $query = DB::table('student_enrollments')->where(['user_id' => $user->id, 'current' => 1]);
            $current = $query->lockForUpdate()->first();
            if ($current && $current->classroom_id === $classroom) {
                return;
            }
            $query->update(['current' => null, 'ended_at' => now()]);
            if ($classroom) {
                DB::table('student_enrollments')->insert(['user_id' => $user->id, 'classroom_id' => $classroom, 'current' => 1, 'started_at' => now()]);
            }
            Audit::record('pendaftaran.ubah',$user->id,['from' => $current?->classroom_id, 'to' => $classroom]);
        }, 3);
    }
}
