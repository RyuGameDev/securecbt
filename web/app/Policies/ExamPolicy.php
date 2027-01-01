<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;
use App\Support\Academics;
use Illuminate\Support\Facades\DB;

final class ExamPolicy
{
    public function manage(User $user, Exam $exam): bool
    {
        return $user->has('guru') && $user->id === $exam->user_id &&
            Academics::assignments($user->id, false)->where('t.id', $exam->teaching_assignment_id)->whereNull('t.archived_at')->exists();
    }

    public function supervise(User $user, Exam $exam): bool
    {
        return $user->has('pengawas') &&
            DB::table('proctor_assignments')->where(['exam_id' => $exam->id, 'user_id' => $user->id])->exists();
    }

    public function monitor(User $user, Exam $exam): bool
    {
        return $user->has('developer') || $this->supervise($user, $exam);
    }

    public function participate(User $user, Exam $exam): bool
    {
        return $user->has('siswa') && ! in_array($exam->state, ['draft', 'archived']) &&
            DB::table('exam_participants as p')->join('student_enrollments as e', 'p.student_enrollment_id', '=', 'e.id')
                ->where(['p.exam_id' => $exam->id, 'p.user_id' => $user->id, 'e.user_id' => $user->id, 'e.current' => 1])->exists();
    }
}
