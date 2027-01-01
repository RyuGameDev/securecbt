<?php

namespace App\Console\Commands;

use App\Models\SebProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class VerifyArchive extends Command
{
    protected $signature = 'cbt:integrity {--json : Ringkasan tanpa data perorangan}';

    protected $description = 'Verifikasi berkas privat, versi soal dan percobaan secara lokal tanpa menghubungi layanan luar';

    public function handle(): int
    {
        $counts = [];
        $failures = 0;
        foreach (['users', 'student_enrollments', 'teaching_assignments', 'questions', 'question_versions', 'question_media',
            'exams', 'exam_participants', 'exam_attempts', 'attempt_questions', 'attempt_answers', 'grade_revisions', 'media_files',
            'seb_profiles', 'apk_releases'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }
        $manifest = hash_init('sha256');
        foreach (['media_files', 'seb_profiles', 'apk_releases'] as $table) {
            $query = $table === 'seb_profiles' ? SebProfile::query() : DB::table($table);
            foreach ($query->orderBy('id')->lazyById(100) as $item) {
                try {
                    $relative = $table === 'media_files' ? 'media/'.$item->id : $item->path;
                    $expected = $table === 'seb_profiles' ? $item->digest : $item->sha256;
                    $valid = $this->validFile($relative, $expected, $item->size ?? null);
                    if ($table === 'seb_profiles') {
                        $valid = $valid && preg_match('/^[a-f0-9]{64}$/iD', $item->bek) && preg_match('/^[a-f0-9]{64}$/iD', $item->ck)
                            && Str::isUuid($item->quit_key);
                    }
                    if ($valid) {
                        hash_update($manifest, $relative."\0".$expected."\n");
                    }
                } catch (Throwable) {
                    $valid = false;
                }
                if (! $valid) {
                    $failures++;
                    if (! $this->option('json')) {
                        $this->error("Tidak sesuai atau tidak terbaca · $table #".$item->id);
                    }
                }
            }
        }
        $missing = DB::table('questions as q')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('question_versions as v')
            ->whereColumn('v.question_id', 'q.id')->whereColumn('v.version', 'q.version'))->count();
        $invalid = DB::table('exam_attempts as a')->where(function ($q) {
            $q->whereRaw("(SELECT COUNT(*) FROM attempt_questions q WHERE q.exam_attempt_id=a.id) <> CAST(JSON_UNQUOTE(JSON_EXTRACT(a.policy,'$.question_count')) AS UNSIGNED)")
                ->orWhereRaw("JSON_EXTRACT(a.policy,'$.question_count') IS NULL")
                ->orWhereRaw('(SELECT COUNT(*) FROM attempt_questions q JOIN attempt_answers b ON b.attempt_question_id=q.id WHERE q.exam_attempt_id=a.id AND b.value IS NOT NULL) <> a.answered')
                ->orWhere(fn ($q) => $q->whereIn('a.status', ['SUBMITTED', 'EXPIRED'])->whereNull('a.submitted_at'))
                ->orWhere(fn ($q) => $q->where('a.grade_status', 'published')->whereNull('a.score'));
        })->count();
        $ok = $failures === 0 && $missing === 0 && $invalid === 0;
        $result = ['valid' => $ok, 'counts' => $counts, 'invalid_files' => $failures, 'missing_versions' => $missing, 'invalid_attempts' => $invalid, 'files_sha256' => hash_final($manifest)];
        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Tabel', 'Jumlah'], collect($counts)->map(fn ($n, $table) => [$table, $n])->values()->all());
            $this->line("Berkas bermasalah $failures · Versi hilang $missing · Percobaan bermasalah $invalid");
            $this->line('SHA-256 daftar berkas terverifikasi · '.$result['files_sha256']);
            if ($ok) {
                $this->info('Pemeriksaan lokal lulus. Cocokkan jumlah dan sidik berkas dengan catatan sumber.');
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function validFile(string $relative, string $expected, ?int $size): bool
    {
        if (! preg_match('~^(media/[a-f0-9-]{36}|seb/[a-f0-9-]{36}\.seb|apk/[a-f0-9-]{36}\.apk)$~D', $relative)) {
            return false;
        }
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $file = realpath($disk->path($relative));
        if (! $root || ! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file) || ! is_readable($file)) {
            return false;
        }

        return ($size === null || filesize($file) === $size) && hash_equals($expected,hash_file('sha256',$file));
    }
}
