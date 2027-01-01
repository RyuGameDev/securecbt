<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Exams\SessionSchedule;
use App\Services\Monitoring\Roster;
use App\Support\Academics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SessionScheduleController extends Controller
{
    public function edit(Request $request, Exam $exam, Roster $roster, SessionSchedule $schedule)
    {
        abort_unless($exam->phase() === 'scheduled' && $exam->published_at, 409, 'Hanya jadwal yang belum dibuka yang dapat diatur.');
        $session = $roster->exams($request->user())->where('exams.id', $exam->id)->firstOrFail();
        $rooms = DB::table('exam_rooms')->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
        $proctors = Academics::people('pengawas')->get();
        $selected = $schedule->proctors($exam);
        $revision = $schedule->revision($exam, $selected);
        $teacher = DB::table('users')->where('id', $exam->user_id)->value('name');

        return view('admin.session', compact('exam', 'session', 'rooms', 'proctors', 'selected', 'revision', 'teacher'));
    }

    public function update(Request $request, Exam $exam, SessionSchedule $schedule)
    {
        $data = $request->validate([
            'revision' => 'required|string|size:64',
            'room_id' => 'required|integer|min:1',
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'after:starts_at'],
            'proctors' => 'required|array|min:1|max:20',
            'proctors.*' => 'required|integer|distinct|min:1',
            'reason' => 'required|string|min:5|max:500',
            'share' => 'sometimes|accepted', 'confirm' => 'required|accepted',
            'duration' => 'prohibited', 'mode' => 'prohibited', 'user_id' => 'prohibited', 'state' => 'prohibited', 'max_attempts' => 'prohibited',
        ]);
        $renew = $schedule->change($request->user(), $exam, $data);

        return redirect()->route('monitor.index')->with('notice', 'Sesi diperbarui. Sampaikan jadwal kepada guru, pengawas, dan peserta.'
            .($renew ? ' Token sebelumnya dicabut. Pengawas yang ditugaskan harus membuat token baru sebelum ujian.' : ''));
    }
}
