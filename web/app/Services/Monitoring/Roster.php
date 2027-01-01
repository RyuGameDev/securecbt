<?php

namespace App\Services\Monitoring;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Roster
{
    public const FILTERS = ['NOT_STARTED' => 'Belum mulai', 'IN_PROGRESS' => 'Mengerjakan', 'LOCKED' => 'Terkunci', 'STALE' => 'Koneksi terlambat',
        'FINISHED' => 'Selesai', 'SIGNED_OUT' => 'Belum login', 'ABSENT' => 'Belum hadir', 'FLAGGED' => 'Perlu tinjauan', 'INVALIDATED' => 'Dibatalkan'];

    public function exams(User $actor)
    {
        return Exam::query()->whereIn('exams.state', ['scheduled', 'closed', 'archived'])->whereNotNull('exams.published_at')
            ->join('exam_rooms as room', 'room.id', '=', 'exams.exam_room_id')
            ->join('teaching_assignments as t', 't.id', '=', 'exams.teaching_assignment_id')
            ->join('classrooms as c', 'c.id', '=', 't.classroom_id')->join('subjects as m', 'm.id', '=', 't.subject_id')
            ->when(! $actor->has('developer'), fn ($q) => $q->whereExists(fn ($s) => $s->from('proctor_assignments as pa')
                ->whereColumn('pa.exam_id', 'exams.id')->where('pa.user_id', $actor->id)))
            ->select('exams.id', 'exams.title', 'exams.state', 'exams.starts_at', 'exams.ends_at', 'exams.mode', 'room.name as room',
                'm.name as subject', 'c.code as classroom')
            ->selectSub(DB::table('exam_participants')->whereColumn('exam_id', 'exams.id')->selectRaw('COUNT(*)'), 'total')
            ->selectSub(DB::table('exam_attempts')->whereColumn('exam_id', 'exams.id')->where('active', 1)->selectRaw('COUNT(*)'), 'active_count')
            ->selectSub(DB::table('exam_attempts')->whereColumn('exam_id', 'exams.id')->where('status', 'LOCKED')->selectRaw('COUNT(*)'), 'locked_count')
            ->orderByRaw("CASE WHEN exams.state='scheduled' AND exams.starts_at<=? AND exams.ends_at>? THEN 0 WHEN exams.starts_at>? AND exams.state='scheduled' THEN 1 ELSE 2 END", [now(), now(), now()])
            ->orderByRaw('CASE WHEN exams.starts_at>? THEN exams.starts_at END ASC', [now()])->orderByDesc('exams.starts_at');
    }

    private function base(Exam $exam): Builder
    {
        $sessions = DB::table('sessions as s')->select('s.user_id')->where('s.last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
            ->whereIn('s.user_id', DB::table('exam_participants')->where('exam_id', $exam->id)->select('user_id'))->distinct();
        $events = DB::table('security_events as se')->join('exam_attempts as ea', 'ea.id', '=', 'se.exam_attempt_id')
            ->where('ea.exam_id', $exam->id)->whereIn('se.severity', ['high', 'violation'])->where('se.effect', '!=', 'debounced')
            ->selectRaw("ea.exam_participant_id,COUNT(*) as alerts, SUM(se.severity='violation') as violations")->groupBy('ea.exam_participant_id');
        $latest = DB::table('exam_attempts')->where('exam_id', $exam->id)->selectRaw('exam_participant_id,MAX(id) as last_id')->groupBy('exam_participant_id');

        return DB::table('exam_participants as p')->where('p.exam_id', $exam->id)
            ->join('users as u', 'u.id', '=', 'p.user_id')->leftJoinSub($latest, 'lt', 'lt.exam_participant_id', '=', 'p.id')
            ->leftJoin('exam_attempts as a', 'a.id', '=', 'lt.last_id')->leftJoinSub($sessions, 'login', 'login.user_id', '=', 'p.user_id')
            ->leftJoinSub($events, 'ev', 'ev.exam_participant_id', '=', 'p.id')
            ->leftJoin('client_sessions as cs', 'cs.id', '=', 'a.client_session_id');
    }

    private function stale(): string
    {
        return now()->subSeconds(max(30, config('exam.heartbeat') * 3))->toDateTimeString();
    }

    public function totals(Exam $exam): array
    {
        $v = $this->base($exam)->selectRaw("COUNT(*) AS total,COUNT(login.user_id) AS logged,COUNT(p.attendance_at) AS present,
            SUM(a.status='IN_PROGRESS') AS working, SUM(a.status='LOCKED') AS locked,
            SUM(a.status IN ('SUBMITTED','EXPIRED')) AS finished, SUM(a.active=1 AND a.last_seen_at<?) AS stale,
            SUM(ev.alerts) AS alerts,SUM(ev.violations) AS violations", [$this->stale()])->first();
        $data = array_map('intval', (array) $v);
        $data['absent'] = $data['total'] - $data['logged'];

        return $data;
    }

    /** Tidak pernah memilih kolom jawaban, poin, kunci, kredensial atau nilai. */
    private function rows(Exam $exam, array $filter = []): Builder
    {
        $query = $this->base($exam)->select('p.id', 'p.number', 'p.classroom', 'p.attendance_at', 'u.nis', 'u.name', 'a.id as attempt',
            'a.client', 'a.client_version', 'a.status', 'a.answered', 'a.last_seen_at', 'a.deadline', 'a.active', 'a.extra_minutes',
            'cs.kind', 'cs.expires_at', 'cs.revoked_at', 'a.transfer_pending', 'ev.alerts', 'ev.violations', 'login.user_id as logged')
            ->when($filter['q'] ?? null, fn ($q, $term) => $q->where(fn ($s) => $s->where('u.name', 'like', '%'.$term.'%')
                ->orWhere('u.nis', 'like', '%'.$term.'%')->orWhere('p.number', 'like', '%'.$term.'%')));
        $state = $filter['status'] ?? null;
        match ($state) {
            'NOT_STARTED' => $query->whereNull('a.id'),
            'STALE' => $query->where('a.active', 1)->where('a.last_seen_at', '<', $this->stale()),
            'SIGNED_OUT' => $query->whereNull('login.user_id'),
            'ABSENT' => $query->whereNull('p.attendance_at'),
            'FINISHED' => $query->whereIn('a.status', ExamAttempt::FINISHED),
            'FLAGGED' => $query->where('ev.alerts', '>', 0),
            null => $query,
            default => $query->where('a.status', $state),
        };

        return $query->orderBy('u.name')->orderBy('p.id');
    }

    public function page(Exam $exam, array $filter)
    {
        return $this->rows($exam, $filter)->paginate(30)->withQueryString()->through(fn ($r) => $this->map($r, $exam));
    }

    public function export(Exam $exam): Collection
    {
        return $this->rows($exam)->get()->map(fn ($r) => $this->map($r, $exam));
    }

    private function map(object $r, Exam $exam): object
    {
        $r->logged = (bool) $r->logged;
        $r->stale = $r->active && $r->last_seen_at < $this->stale();
        $r->status ??= 'NOT_STARTED';
        $r->label = ExamAttempt::LABELS[$r->status];
        $r->progress = (int) $r->answered.' / '.$exam->question_count;
        $r->until = $r->active ? strtotime($r->deadline) : null;
        $r->platform = match ($r->client) {
            'seb' => 'SEB','android' => 'Android','browser' => 'Peramban',default => '—'
        };
        $r->verified = match (true) {
            (bool) $r->transfer_pending => 'Menunggu pindah',
            $r->client === 'browser' => 'Latihan',
            $r->client === null => 'Belum diperiksa',
            $r->revoked_at !== null => 'Dicabut',
            $r->active && (! $r->expires_at || $r->expires_at <= now()->toDateTimeString()) => 'Kedaluwarsa',
            $r->kind === 'supervised' => 'Disetujui terbatas',
            $r->kind === 'attested' => 'Attestasi',
            in_array($r->kind, ['seb_headers', 'seb_js'], true) => 'BEK + CK',
            default => 'Riwayat berakhir',
        };

        return $r;
    }

    public function pending(Exam $exam): Collection
    {
        if ($exam->mode !== 'COMPATIBILITY' || ! config('exam.android.supervised')) {
            return collect();
        }

        return DB::table('client_sessions as cs')->join('users as u', 'u.id', '=', 'cs.user_id')
            ->where(['cs.exam_id' => $exam->id, 'cs.client' => 'android', 'cs.kind' => 'supervised'])
            ->whereNull('cs.approved_at')->whereNull('cs.revoked_at')->where('cs.expires_at', '>', now())
            ->orderByDesc('cs.created_at')->limit(30)->get(['cs.id', 'u.name', 'u.nis', 'cs.expires_at', 'cs.version']);
    }

    public function notes(Exam $exam): Builder
    {
        return DB::table('proctor_notes as n')->join('users as u','u.id','=','n.user_id')
            ->leftJoin('exam_participants as p','p.id','=','n.exam_participant_id')->where('n.exam_id',$exam->id)
            ->orderByDesc('n.id')->select('n.created_at','u.name','p.number','n.action','n.reason','n.minutes');
    }
}
