<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Administrator mengelola logistik sebelum buka. Naskah dan rubrik tetap milik guru. */
final class SessionSchedule
{
    public function __construct(private ExamBuilder $builder) {}

    public function proctors(Exam $exam): array
    {
        return DB::table('proctor_assignments')->where('exam_id', $exam->id)
            ->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public function revision(Exam $exam, array $proctors): string
    {
        return hash('sha256', json_encode([$exam->id, $exam->state, $exam->exam_room_id,
            $exam->starts_at->timestamp, $exam->ends_at->timestamp, $proctors], JSON_THROW_ON_ERROR));
    }

    private function description(Exam $exam, array $proctors): string
    {
        return $exam->starts_at->format('d/m/Y H:i:s').' – '.$exam->ends_at->format('d/m/Y H:i:s')
            .' · Ruang #'.$exam->exam_room_id.' · Pengawas #'.implode(', #', $proctors);
    }

    public function change(User $admin, Exam $exam, array $data): bool
    {
        Gate::forUser($admin)->authorize('developer');
        $ids = array_map('intval', $data['proctors']);
        sort($ids, SORT_NUMERIC);
        $start = Carbon::parse($data['starts_at']);
        $end = Carbon::parse($data['ends_at']);

        return DB::transaction(function () use ($exam, $data, $ids, $start, $end) {
            $item = Exam::lockForUpdate()->findOrFail($exam->id);
            abort_unless($item->phase() === 'scheduled' && $item->published_at && ! ExamAttempt::where('exam_id', $item->id)->exists(),
                409, 'Sesi sudah dimulai, ditutup, atau memiliki percobaan. Jadwal tidak dapat diubah.');
            $before = $this->proctors($item);
            abort_unless(hash_equals($this->revision($item, $before), $data['revision']), 409, 'Jadwal berubah. Buka kembali pengaturan sesi.');
            if ($start->lte(now()) || $start->copy()->addMinutes($item->duration)->gt($end)) {
                throw ValidationException::withMessages(['starts_at' => 'Pilih waktu mulai yang akan datang dan sediakan waktu sekurangnya sepanjang durasi ujian.']);
            }
            $this->builder->checkRoomAndProctors((int) $data['room_id'], $ids);
            $from = $this->description($item, $before);
            $item->fill(['exam_room_id' => (int) $data['room_id'], 'starts_at' => $start, 'ends_at' => $end]);
            if ($ids === $before && ! $item->isDirty()) {
                throw ValidationException::withMessages(['room_id' => 'Waktu, ruang dan penugasan masih sama. Belum ada perubahan untuk disimpan.']);
            }

            $collision = DB::table('exams as e')->where('e.id', '!=', $item->id)->where('e.state', 'scheduled')
                ->where('e.starts_at', '<', $end)->where('e.ends_at', '>', $start)
                ->where(fn ($q) => $q->where('e.exam_room_id', $item->exam_room_id)
                    ->orWhereIn('e.id', DB::table('proctor_assignments')->whereIn('user_id', $ids)->select('exam_id')))
                ->exists();
            if ($collision && empty($data['share'])) {
                throw ValidationException::withMessages(['share' => 'Ruang atau pengawas juga dipakai pada jadwal lain. Periksa sesi yang beririsan dan konfirmasikan bila memang dipakai bersama.']);
            }

            $replaceToken = $ids !== $before && $item->token_hash !== null;
            if ($ids !== $before) {
                DB::table('proctor_assignments')->where('exam_id', $item->id)->delete();
                DB::table('proctor_assignments')->insert(array_map(fn ($id) => ['exam_id' => $item->id, 'user_id' => $id], $ids));
                // Masih wajib token. Pengawas yang baru menerbitkan sendiri melalui menu pengawasan.
                if ($replaceToken) {
                    $item->token_hash = Hash::make(Str::random(48));
                }
            }
            DB::table('client_sessions')->where('exam_id', $item->id)->whereNull('exam_attempt_id')
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('client_challenges')->where('exam_id', $item->id)->whereNull('used_at')->update(['used_at' => now()]);
            if ($item->getOriginal('starts_at')->lte(now()) || $start->lte(now())) {
                throw ValidationException::withMessages(['starts_at' => 'Waktu buka telah tiba. Perubahan dibatalkan.']);
            }
            $item->save();
            Audit::record('sesi.diatur', $item->id, ['reason' => $data['reason'], 'from' => $from, 'to' => $this->description($item,$ids),
                'status' => $collision ? 'Pemakaian bersama disetujui' : 'Jadwal diperiksa']);

            return $replaceToken;
        }, 3);
    }
}
