<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Exams\Finalizer;
use App\Services\Monitoring\Roster;
use App\Services\Security\Incidents;
use App\Support\Audit;
use App\Support\Printable;
use App\Support\Workbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

final class MonitorController extends Controller
{
    public function __construct(private Roster $roster) {}

    public function index(Request $r)
    {
        abort_unless($r->user()->has('pengawas', 'developer'), 403);
        $v = $r->validate(['q' => 'nullable|string|max:100', 'date' => 'nullable|date_format:Y-m-d']);
        $items = $this->roster->exams($r->user())
            ->when($v['q'] ?? null, fn ($q, $term) => $q->where(fn ($s) => $s->where('exams.title', 'like', '%'.$term.'%')->orWhere('room.name', 'like', '%'.$term.'%')
                ->orWhere('c.code', 'like', '%'.$term.'%')))
            ->when($v['date'] ?? null, fn ($q, $day) => $q->whereDate('exams.starts_at', $day))->paginate(20)->withQueryString();

        return view('monitor.index', compact('items'));
    }

    public function show(Request $r, Exam $exam, Finalizer $finalizer)
    {
        Gate::authorize('monitor', $exam);
        $filter = $r->validate(['status' => ['nullable', Rule::in(array_keys(Roster::FILTERS))], 'q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000']);
        $finalizer->due(null, $exam->id, 8);
        $totals = $this->roster->totals($exam);
        $items = $this->roster->page($exam, $filter);
        $actions = Gate::allows('supervise', $exam);
        $pending = $actions ? $this->roster->pending($exam) : collect();
        $notes = $this->roster->notes($exam)->limit(12)->get();
        $now = now()->timestamp;
        $tag = '"'.hash('sha256', json_encode([$items->items(), $items->total(), $totals, $notes, $pending, $actions], JSON_THROW_ON_ERROR)).'"';
        $head = ['ETag' => $tag, 'X-CBT-Now' => (string) $now];
        if ($r->expectsJson()) {
            if ($tag === $r->header('If-None-Match')) {
                return response('', 304, $head);
            }

            return response()->json(['html' => view('monitor.table', compact('exam', 'totals', 'items', 'actions', 'pending', 'notes'))->render()], 200, $head);
        }
        $room = DB::table('exam_rooms')->where('id', $exam->exam_room_id)->value('name');

        return response()->view('monitor.show', compact('exam', 'totals', 'items', 'actions', 'pending', 'notes', 'room', 'tag', 'now'), 200, $head);
    }

    public function attendance(Request $r, Exam $exam, int $participant)
    {
        Gate::authorize('supervise', $exam);
        $v = $r->validate(['present' => 'required|boolean']);
        DB::transaction(function () use ($exam, $r, $participant, $v) {
            $exam = Exam::sharedLock()->findOrFail($exam->id);
            Gate::authorize('supervise', $exam);
            $p = DB::table('exam_participants')->where(['exam_id' => $exam->id, 'id' => $participant])->lockForUpdate()->firstOrFail();
            abort_unless($exam->state === 'scheduled', 409);
            if (! $v['present']) {
                abort_if(DB::table('exam_attempts')->where('exam_participant_id', $p->id)->exists(), 409, 'Peserta sudah memiliki percobaan.');
            }
            DB::table('exam_participants')->where('id', $p->id)->update(['attendance_at' => $v['present'] ? now() : null, 'attendance_by' => $r->user()->id]);
            Audit::record('pengawas.kehadiran', $p->id, ['status' => $v['present'] ? 'hadir' : 'belum', 'exam' => $exam->id]);
        }, 3);

        return back()->with('notice', 'Kehadiran peserta diperbarui.');
    }

    public function note(Request $r, Exam $exam)
    {
        Gate::authorize('supervise', $exam);
        $v = $r->validate(['reason' => 'required|string|min:5|max:500', 'participant' => 'nullable|integer']);
        DB::transaction(function () use ($exam, $v, $r) {
            $exam = Exam::sharedLock()->findOrFail($exam->id);
            Gate::authorize('supervise', $exam);
            if (isset($v['participant'])) {
                DB::table('exam_participants')->where(['exam_id' => $exam->id, 'id' => $v['participant']])->firstOrFail();
            }
            DB::table('proctor_notes')->insert(['exam_id' => $exam->id, 'exam_participant_id' => $v['participant'] ?? null,
                'action' => 'note', 'reason' => $v['reason'], 'user_id' => $r->user()->id, 'created_at' => now()]);
            Audit::record('pengawas.catatan', $exam->id);
        });

        return back()->with('notice', 'Catatan dimasukkan ke berita acara.');
    }

    public function token(Request $r, Exam $exam)
    {
        Gate::authorize('supervise', $exam);
        $r->validate(['confirm' => 'accepted']);
        $token = DB::transaction(function () use ($exam) {
            $item = Exam::lockForUpdate()->findOrFail($exam->id);
            Gate::authorize('supervise', $item);
            abort_unless($item->token_hash && $item->state === 'scheduled' && now()->lt($item->ends_at), 409);
            $secret = sprintf('%08d', random_int(0, 99999999));
            $item->update(['token_hash' => Hash::make($secret)]);
            Audit::record('pengawas.token_diganti', $item->id);

            return $secret;
        });

        return view('monitor.token', compact('exam', 'token'));
    }

    public function export(Exam $exam, string $format, Workbook $book, Printable $print, Finalizer $finalizer)
    {
        Gate::authorize('monitor', $exam);
        $finalizer->due(null, $exam->id);
        $summary = $this->roster->totals($exam);
        $items = $this->roster->export($exam);
        $rows = $items->map(fn ($p) => [$p->nis, $p->name, $p->classroom, $p->number, $p->attendance_at ?? 'Belum hadir',
            $p->platform.' '.$p->client_version, $p->verified, $p->label, $p->progress, $p->extra_minutes ?? 0, (int) $p->violations]);
        $room = DB::table('exam_rooms')->where('id', $exam->exam_room_id)->value('name');
        $heading = 'Berita acara · '.$exam->title.' · '.$room.' · '.$exam->starts_at->format('d/m/Y H:i').' – '.$exam->ends_at->format('d/m/Y H:i');
        $labels = ['NIS', 'Nama', 'Kelas', 'No. peserta', 'Hadir', 'Klien', 'Verifikasi', 'Status', 'Progres', 'Tambahan (menit)', 'Pelanggaran'];
        $supervisors = DB::table('proctor_assignments as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('p.exam_id', $exam->id)->pluck('u.name')->implode(', ');
        $notes = $this->roster->notes($exam)->get()->map(fn ($v) => [$v->created_at, $v->name, $v->number ?? 'Sesi', self::description($v->action), $v->reason, $v->minutes]);
        $stats = ['Peserta' => $summary['total'], 'Hadir' => $summary['present'], 'Selesai' => $summary['finished'],
            'Terkunci' => $summary['locked'], 'Pelanggaran' => $summary['violations'], 'Pengawas' => $supervisors];
        Audit::record('pengawas.ekspor', $exam->id, ['format' => $format, 'count' => $items->count()]);
        if ($format === 'pdf') {
            $log = $notes->map(fn ($row) => implode(' · ', array_filter($row, fn ($s) => $s !== null)))->implode("\n");

            return $print->report('berita-acara', $heading, $labels, $rows, $stats,
                "Catatan pengawas\n".($log ?: 'Tidak ada catatan.')."\n\nTanda tangan pengawas _______________________     Penanggung jawab _______________________");
        }
        $events = DB::table('security_events as e')->join('exam_attempts as a', 'a.id', '=', 'e.exam_attempt_id')
            ->join('exam_participants as p', 'p.id', '=', 'a.exam_participant_id')->where('a.exam_id', $exam->id)
            ->orderBy('e.id')->get(['p.number', 'e.created_at', 'e.type', 'e.severity', 'e.effect', 'a.sequence'])
            ->map(fn ($v) => [$v->number, $v->sequence, $v->created_at, Incidents::TYPES[$v->type] ?? $v->type, Incidents::LEVELS[$v->severity], Incidents::EFFECTS[$v->effect]]);

        return $book->export('berita-acara', [
            'Ringkasan' => [array_keys($stats), [array_values($stats)]],
            'Daftar hadir' => [$labels, $rows, [0, 3]],
            'Catatan' => [['Waktu', 'Pengawas', 'Peserta', 'Tindakan', 'Alasan', 'Menit'], $notes, [2]],
            'Kejadian' => [['Peserta', 'Percobaan', 'Waktu', 'Kejadian', 'Klasifikasi', 'Hasil'], $events, [0]],
        ], $heading);
    }

    public static function description(string $action): string
    {
        return InterventionController::ACTIONS[$action] ?? ($action === 'supervised' ? 'Setujui kunci terbatas' : 'Catatan sesi');
    }
}
