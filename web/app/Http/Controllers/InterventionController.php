<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\Security\Incidents;
use App\Services\Security\Recovery;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterventionController extends Controller
{
    public const ACTIONS = [
        'lock' => 'Kunci pengerjaan', 'code' => 'Terbitkan kode buka', 'release' => 'Buka langsung',
        'transfer' => 'Alihkan sesi ke perangkat baru', 'extend' => 'Tambahkan waktu', 'note' => 'Catat kejadian',
        'invalidate' => 'Batalkan percobaan',
    ];

    public function show(Exam $exam, int $attempt)
    {
        Gate::authorize('monitor', $exam);
        $item = ExamAttempt::where('exam_id', $exam->id)->findOrFail($attempt);
        $participant = DB::table('exam_participants as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.id', $item->exam_participant_id)->first(['p.*', 'u.name']);
        $events = DB::table('security_events')->where('exam_attempt_id', $attempt)->orderByDesc('id')->simplePaginate(30);
        $notes = DB::table('proctor_notes as n')->join('users as u', 'n.user_id', '=', 'u.id')
            ->where('n.exam_attempt_id', $attempt)->orderByDesc('n.id')->limit(50)->get(['n.*', 'u.name']);
        $actions = ['note' => self::ACTIONS['note']];
        if ($item->active && now()->lt($item->deadline)) {
            $allowed = $item->status === 'IN_PROGRESS' ? ['lock'] : ($item->transfer_pending ? [] : ['code', 'release']);
            if ($exam->allow_extra_time && $item->extra_minutes < 60) {
                $allowed[] = 'extend';
            }
            $actions = array_intersect_key(self::ACTIONS, array_flip([...$allowed, 'transfer', 'note', ...($item->status === 'LOCKED' ? ['invalidate'] : [])]));
        }

        return view('monitor.attempt', compact('item', 'exam', 'participant', 'events', 'notes', 'actions'));
    }

    public function act(Request $r, Exam $exam, int $attempt, Incidents $incidents, Recovery $recovery)
    {
        Gate::authorize('supervise', $exam);
        $data = $r->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'generation' => 'required|integer|min:0', 'confirm' => 'accepted', 'reason' => 'required|string|min:5|max:500',
            'minutes' => 'required_if:action,extend|nullable|integer|min:1|max:30',
        ]);
        $output = DB::transaction(function () use ($r, $exam, $attempt, $incidents, $recovery, $data) {
            $actor = $r->user()->id;
            $exam = Exam::sharedLock()->findOrFail($exam->id);
            Gate::authorize('supervise', $exam);
            $a = ExamAttempt::where('exam_id', $exam->id)->lockForUpdate()->findOrFail($attempt);
            $action = $data['action'];
            $issued = null;
            $minutes = null;
            if ($action !== 'note') {
                abort_unless($a->active && now()->lt($a->deadline) && $exam->state === 'scheduled' &&
                    $a->lock_generation === (int) $data['generation'], 409, 'Status peserta sudah berubah. Perbarui halaman.');
            }
            switch ($action) {
                case 'lock':
                    abort_unless($a->status === 'IN_PROGRESS', 409);
                    $incidents->lock($a);
                    $incidents->record($a, 'MANUAL_LOCK', 'suspicious', 'locked');
                    break;
                case 'code':
                    $issued = $recovery->issue($a, $actor, 'unlock');
                    break;
                case 'release':
                    $incidents->release($a, 'PROCTOR_UNLOCK');
                    break;
                case 'transfer':
                    if ($a->client_session_id) {
                        DB::table('client_sessions')->where('id', $a->client_session_id)->update(['revoked_at' => now()]);
                    }
                    $incidents->lock($a);
                    $a->update(['binding' => bin2hex(random_bytes(32)), 'client_session_id' => null, 'transfer_pending' => true]);
                    $incidents->record($a, 'SESSION_RESET', 'suspicious', 'locked');
                    $issued = $recovery->issue($a, $actor, 'transfer');
                    break;
                case 'extend':
                    abort_unless($exam->allow_extra_time, 403);
                    $minutes = (int) $data['minutes'];
                    if ($minutes + $a->extra_minutes > 60) {
                        throw ValidationException::withMessages(['minutes' => 'Akumulasi tambahan waktu maksimal 60 menit.']);
                    }
                    $a->update(['deadline' => $a->deadline->copy()->addMinutes($minutes), 'extra_minutes' => $a->extra_minutes + $minutes]);
                    break;
                case 'invalidate':
                    abort_unless($a->status === 'LOCKED' && $r->input('confirmation_number') === DB::table('exam_participants')->where('id', $a->exam_participant_id)->value('number'), 409, 'Kunci dahulu dan masukkan nomor peserta dengan tepat.');
                    $incidents->revoke($a);
                    $a->update(['active' => null, 'status' => 'INVALIDATED', 'transfer_pending' => false]);
                    break;
            }
            DB::table('proctor_notes')->insert(['exam_id' => $exam->id, 'exam_participant_id' => $a->exam_participant_id,
                'exam_attempt_id' => $a->id, 'user_id' => $actor, 'action' => $action, 'reason' => $data['reason'], 'minutes' => $minutes, 'created_at' => now()]);
            Audit::record('pengawas.'.$action, $a->id, ['exam' => $exam->id, 'generation' => $a->lock_generation, 'minutes' => $minutes]);

            return $issued;
        }, 3);
        if ($output) {
            return $r->expectsJson() ? response()->json($output) : view('monitor.code', $output + compact('exam', 'attempt'));
        }

        return $r->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('monitor.attempt',[$exam, $attempt])->with('notice','Tindakan pengawas dicatat.');
    }
}
