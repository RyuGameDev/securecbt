<?php

namespace App\Services\Security;

use App\Models\ExamAttempt;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Incidents
{
    public const WEB = ['TAB_HIDDEN', 'TAB_RETURN', 'FULLSCREEN_EXIT', 'FOCUS_LOST', 'FOCUS_RESTORED', 'PAGE_HIDE', 'PAGE_FREEZE', 'NETWORK_DISCONNECTED', 'NETWORK_RESTORED', 'CLIPBOARD_BLOCKED'];

    public const NATIVE = ['APP_BACKGROUND', 'APP_SWITCH', 'MULTI_WINDOW', 'SCREEN_OFF', 'PICTURE_IN_PICTURE', 'OVERLAY_DETECTED'];

    public const LEVELS = ['info' => 'Informasi', 'suspicious' => 'Perlu tinjauan', 'high' => 'Risiko tinggi', 'violation' => 'Pelanggaran kebijakan'];

    public const EFFECTS = ['logged' => 'Dicatat', 'debounced' => 'Pengulangan', 'locked' => 'Dikunci', 'released' => 'Dibuka', 'denied' => 'Ditolak'];

    public const TYPES = [
        'TAB_HIDDEN' => 'Halaman disembunyikan', 'TAB_RETURN' => 'Kembali ke halaman', 'FULLSCREEN_EXIT' => 'Keluar dari layar penuh',
        'FOCUS_LOST' => 'Jendela kehilangan fokus', 'FOCUS_RESTORED' => 'Fokus kembali', 'PAGE_HIDE' => 'Meninggalkan halaman',
        'PAGE_FREEZE' => 'Halaman dibekukan', 'NETWORK_DISCONNECTED' => 'Jaringan terputus', 'NETWORK_RESTORED' => 'Jaringan tersambung',
        'CLIPBOARD_BLOCKED' => 'Salin atau tempel dibatasi', 'APP_BACKGROUND' => 'Aplikasi di latar belakang', 'APP_SWITCH' => 'Berpindah aplikasi',
        'MULTI_WINDOW' => 'Layar terbagi', 'SCREEN_OFF' => 'Layar padam', 'PICTURE_IN_PICTURE' => 'Gambar dalam gambar',
        'OVERLAY_DETECTED' => 'Sentuhan tertutup tampilan lain', 'MANUAL_LOCK' => 'Dikunci oleh pengawas', 'PROCTOR_UNLOCK' => 'Dibuka oleh pengawas',
        'CODE_UNLOCK' => 'Kode diterima', 'SESSION_RESET' => 'Pengalihan diminta', 'DEVICE_CHANGED' => 'Sesi dipindahkan',
        'SESSION_CONFLICT' => 'Sesi tidak cocok', 'HEARTBEAT_TIMEOUT' => 'Koneksi terlambat', 'REQUEST_REPLAY' => 'Permintaan berulang',
        'INVALID_SIGNATURE' => 'Tanda tangan tidak valid', 'CLIENT_VERIFICATION_FAILED' => 'Verifikasi klien gagal',
        'UNSUPPORTED_CLIENT' => 'Klien tidak diizinkan', 'APK_VERSION_REJECTED' => 'Versi aplikasi ditolak',
    ];

    /** Panggil saat baris percobaan sudah dikunci. Waktu kejadian selalu waktu penerimaan di server. */
    public function receive(ExamAttempt $a, string $type, string $id, ?int $ms): void
    {
        $native = in_array($type, self::NATIVE, true);
        abort_if($native && $a->client !== 'android', 422);
        abort_unless($native || in_array($type, self::WEB, true), 422);
        $events = DB::table('security_events')->where('exam_attempt_id', $a->id);
        $existing = (clone $events)->where('event_id', $id)->first();
        if ($existing) {
            abort_unless($existing->type === $type && $existing->duration_ms === $ms, 409);

            return;
        }
        $rules = $a->policy['rules'] ?? ['grace' => 5, 'repeat' => 2];
        $same = (clone $events)->where('type', $type)->where('lock_generation', $a->lock_generation);
        $debounced = ! $native && (clone $same)->where('created_at', '>=', now()->subSeconds(3))->where('effect', '!=', 'debounced')->exists();
        $severity = in_array($type, ['FULLSCREEN_EXIT', 'CLIPBOARD_BLOCKED'], true) ? 'suspicious' : 'info';
        $lock = false;
        if ($native) {
            $severity = in_array($type, ['MULTI_WINDOW', 'PICTURE_IN_PICTURE'], true) ? 'violation' : 'high';
            $lock = true;
        } elseif ($type === 'TAB_RETURN' && $a->client !== 'android' && (int) $ms >= $rules['grace'] * 1000) {
            $severity = 'suspicious';
            $previous = (clone $same)->where('severity', 'suspicious')->where('effect', 'logged')->count();
            $lock = $rules['repeat'] > 0 && $previous + 1 >= $rules['repeat'] && ! $debounced;
            if ($lock) {
                $severity = 'high';
            }
        }
        $effect = $debounced ? 'debounced' : 'logged';
        if ($lock && $a->status === 'IN_PROGRESS') {
            $this->lock($a);
            $effect = 'locked';
        }
        $this->record($a, $type, $severity, $effect, $a->client, $id, $ms);
    }

    public function lock(ExamAttempt $a): void
    {
        $a->update(['status' => 'LOCKED', 'lock_generation' => $a->lock_generation + 1]);
        $this->revoke($a);
        Audit::record('sesi.terkunci', $a->id, ['generation' => $a->lock_generation]);
    }

    public function release(ExamAttempt $a, string $type): void
    {
        abort_unless($a->status === 'LOCKED' && ! $a->transfer_pending, 409, 'Selesaikan pengalihan sesi dahulu.');
        $a->update(['status' => 'IN_PROGRESS']);
        $this->revoke($a);
        $this->record($a, $type, 'info', 'released');
        Audit::record('sesi.dibuka', $a->id, ['generation' => $a->lock_generation, 'kind' => $type]);
    }

    public function revoke(ExamAttempt $a): void
    {
        // Baris percobaan sudah dikunci. Hindari UPDATE rentang kosong untuk peserta lain.
        if ($a->current_unlock_id === null) {
            return;
        }
        DB::table('exam_unlock_codes')->where('id', $a->current_unlock_id)->where('exam_attempt_id', $a->id)
            ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $a->update(['current_unlock_id' => null]);
    }

    public function record(ExamAttempt $a, string $type, string $severity = 'info', string $effect = 'logged', string $source = 'server', ?string $id = null, ?int $ms = null): void
    {
        DB::table('security_events')->insert([
            'exam_attempt_id' => $a->id, 'event_id' => $id ?? (string) Str::uuid(), 'type' => $type, 'source' => $source,
            'severity' => $severity, 'effect' => $effect, 'lock_generation' => $a->lock_generation,
            'duration_ms' => $ms, 'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
    }
}
