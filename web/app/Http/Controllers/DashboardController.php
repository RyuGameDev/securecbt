<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Monitoring\Roster;
use App\Support\Academics;
use App\Support\AuditLabels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $stats = [];
        $recent = [];
        $assignments = [];
        $year = DB::table('academic_years')->where('active', 1)->value('name');
        if ($user->has('developer')) {
            $counts = DB::table('role_user')->join('users', 'users.id', '=', 'role_user.user_id')
                ->where('status', 'aktif')->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
            $stats = ['Siswa aktif' => [$counts['siswa'] ?? 0, 'people'], 'Guru' => [$counts['guru'] ?? 0, 'person-video3'],
                'Kelas aktif' => [Academics::classes()->where('y.active', 1)->count(), 'door-open'],
                'Pengawas' => [$counts['pengawas'] ?? 0, 'person-badge']];
            $recent = DB::table('audit_logs as a')->leftJoin('users as u', 'a.user_id', '=', 'u.id')->latest('a.id')->limit(7)
                ->get(['a.created_at', 'a.action', 'a.target', 'u.name']);
        }
        if ($user->has('guru')) {
            $assignments = Academics::assignments($user->id)->orderByDesc('y.name')->orderBy('c.code')->get();
        }
        $sessions = $user->has('pengawas', 'developer') ? app(Roster::class)->exams($user)->limit(5)->get() : collect();
        $upcoming = $user->has('siswa') ? DB::table('exam_participants as p')->join('exams as e', 'p.exam_id', '=', 'e.id')
            ->join('exam_rooms as room', 'room.id', '=', 'e.exam_room_id')->join('student_enrollments as se', 'p.student_enrollment_id', '=', 'se.id')
            ->leftJoin('exam_attempts as a', fn ($j) => $j->on('a.exam_participant_id', '=', 'p.id')->where('a.active', 1))
            ->where(['p.user_id' => $user->id, 'se.current' => 1, 'e.state' => 'scheduled'])
            ->where(fn ($q) => $q->where('e.ends_at', '>', now())->orWhereNotNull('a.id'))
            ->orderBy('e.starts_at')->limit(6)->get(['e.id', 'e.title', 'e.starts_at', 'e.ends_at', 'e.mode', 'room.name as room', 'a.status']) : collect();
        $teacherExams = $user->has('guru') ? Exam::where('user_id', $user->id)->whereIn('state', ['draft', 'scheduled'])->orderByDesc('updated_at')->limit(5)->get() : collect();

        return view('dashboard', compact('sessions', 'upcoming', 'teacherExams', 'stats', 'recent', 'assignments', 'year', 'user'));
    }

    public function audit(Request $request)
    {
        $filter = $request->validate(['q' => 'nullable|string|max:80']);
        $logs = DB::table('audit_logs as a')->leftJoin('users as u', 'a.user_id', '=', 'u.id')
            ->when($filter['q'] ?? null, fn ($q, $key) => $q->where(fn ($where) => $where
                ->where('a.action', 'like', '%'.$key.'%')->orWhereIn('a.action', AuditLabels::matching($key))))
            ->select('a.*','u.name')->latest('a.id')->paginate(40)->withQueryString();

        return view('admin.audit',compact('logs'));
    }
}
