<?php

namespace App\Services\Security;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\Exams\ClientAccess;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class Recovery
{
    public function __construct(private Incidents $incidents, private ClientAccess $clients) {}

    /** Kedua jenis kode memakai kunci baris yang sama dengan penyimpanan jawaban. */
    public function issue(ExamAttempt $a, int $actor, string $purpose): array
    {
        abort_unless($a->status === 'LOCKED' && ($purpose === 'transfer') === (bool) $a->transfer_pending, 409);
        $this->incidents->revoke($a);
        $code = sprintf('%08d', random_int(0, 99999999));
        $expires = now()->addMinutes(5)->min($a->deadline);
        $codeId = DB::table('exam_unlock_codes')->insertGetId([
            'user_id' => $a->user_id, 'exam_attempt_id' => $a->id, 'lock_generation' => $a->lock_generation,
            'issued_by' => $actor, 'purpose' => $purpose, 'verifier' => Hash::make($this->material($a, $purpose, $code)),
            'created_at' => now(), 'expires_at' => $expires,
        ]);
        $a->update(['current_unlock_id' => $codeId]);

        return ['code' => $code, 'expires' => $expires->format('H:i:s'), 'purpose' => $purpose];
    }

    public function redeem(ExamAttempt $a, string $code, string $purpose = 'unlock'): void
    {
        $row = $a->current_unlock_id ? DB::table('exam_unlock_codes')->where('id', $a->current_unlock_id)->where(['user_id' => $a->user_id, 'exam_attempt_id' => $a->id,
            'lock_generation' => $a->lock_generation, 'purpose' => $purpose])->whereNull('revoked_at')->whereNull('used_at')
            ->where('expires_at', '>', now())->lockForUpdate()->first() : null;
        if (! $row || $a->status !== 'LOCKED' || ($purpose === 'transfer') !== (bool) $a->transfer_pending ||
            ! Hash::check($this->material($a, $purpose, $code), $row->verifier) || now()->gte($row->expires_at)) {
            throw ValidationException::withMessages(['code' => 'Kode tidak valid atau kedaluwarsa. Hubungi pengawas.']);
        }
        DB::table('exam_unlock_codes')->where('id', $row->id)->update(['used_at' => now()]);
        $a->update(['current_unlock_id' => null]);
        if ($purpose === 'unlock') {
            $this->incidents->release($a, 'CODE_UNLOCK');
        }
    }

    public function transfer(Request $r, Exam $exam): ExamAttempt
    {
        $data = $r->validate(['code' => ['required', 'string', 'regex:/^[0-9]{8}$/D']]);
        Gate::authorize('participate', $exam);

        return DB::transaction(function () use ($r, $data, $exam) {
            $item = Exam::sharedLock()->findOrFail($exam->id);
            $a = ExamAttempt::where(['exam_id' => $exam->id, 'user_id' => $r->user()->id, 'active' => 1])->lockForUpdate()->firstOrFail();
            abort_unless($a->status === 'LOCKED' && $a->transfer_pending && $item->state === 'scheduled' && now()->lt($a->deadline), 409);
            $this->redeem($a, $data['code'], 'transfer');
            $client = $this->clients->start($r, $item);
            $a->update($client + ['transfer_pending' => false, 'last_seen_at' => now()]);
            $this->clients->bind($a);
            $this->incidents->record($a, 'DEVICE_CHANGED', 'suspicious');
            Audit::record('sesi.dialihkan', $a->id, ['client' => $a->client, 'generation' => $a->lock_generation]);

            return $a;
        }, 3);
    }

    private function material(ExamAttempt $a, string $purpose, string $code): string
    {
        return hash_hmac('sha256', implode('|', ['recovery', $a->id, $a->user_id, $a->lock_generation, $purpose, $code]), config('app.key'));
    }
}
