<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MediaMaintenance
{
    public function __construct(private MediaStore $media, private TelegramMedia $telegram) {}

    public function warm(?int $exam = null, int $limit = 50): int
    {
        $scheduled = DB::table('exams')->select('id')->where('state', 'scheduled')
            ->when($exam, fn ($q) => $q->where('id', $exam), fn ($q) => $q->where('starts_at', '<=', now()->addHours(12))->where('ends_at', '>=', now()));
        $refs = DB::table('exam_questions')->whereIn('exam_id', $scheduled)->select('question_version_id');
        $files = DB::table('media_files as f')->whereIn('f.id', DB::table('question_media')->whereIn('question_version_id', $refs)->select('media_file_id'))
            ->where('f.disk', 'telegram')->orderBy('f.id')->cursor();
        $count = 0;
        foreach ($files as $file) {
            if ($exam === null && Storage::disk('local')->exists('media-cache/'.$file->id)) {
                continue;
            }
            $this->media->read($file);
            if (++$count >= $limit) {
                break;
            }
        }

        return $count;
    }

    public function cleanup(int $days): int
    {
        $disk = Storage::disk('local');
        $threshold = now()->subDays(max(1, $days))->timestamp;
        $active = DB::table('exam_attempts')->where('active', 1)->select('id');
        $frozen = DB::table('attempt_questions')->whereIn('exam_attempt_id', $active)->select('question_version_id');
        $scheduled = DB::table('exam_questions as eq')->join('exams as e', 'e.id', '=', 'eq.exam_id')
            ->where('e.state', 'scheduled')->where('e.ends_at', '>', now())->where('e.starts_at', '<=', now()->addDay())->select('eq.question_version_id');
        $keep = DB::table('question_media')->whereIn('question_version_id', $frozen)->orWhereIn('question_version_id', $scheduled)->pluck('media_file_id')->flip();
        $count = 0;
        foreach ($disk->files('media-cache') as $path) {
            $id = basename($path);
            if (! Str::isUuid($id) || $keep->has($id) || $disk->lastModified($path) >= $threshold) {
                continue;
            }
            if (Cache::lock('media:remote:'.$id, 15)->get(fn () => $disk->delete($path))) {
                $count++;
            }
        }

        return $count;
    }

    public function copy(object $file, string $target, bool $switch): void
    {
        if (! in_array($target, ['local', 'telegram'], true) || ($target === 'telegram' && ! $switch)) {
            throw new RuntimeException('Tujuan tidak valid.');
        }
        Cache::lock('media:copy:'.$file->id, 120)->block(5, function () use ($file, $target, $switch) {
            $bytes = $this->media->read($file);
            $remote = $this->media->driver($target)->store($file->id, $bytes);
            $candidate = clone $file;
            $candidate->disk = $target;
            $candidate->remote_id = $remote;
            $retrieved = $target === 'telegram' ? $this->telegram->remote($candidate) : $this->media->read($candidate);
            if (! hash_equals($file->sha256, hash('sha256', $retrieved))) {
                throw new RuntimeException('Salinan tidak sesuai.');
            }
            if ($switch) {
                $changed = DB::table('media_files')->where(['id' => $file->id, 'disk' => $file->disk, 'sha256' => $file->sha256])
                    ->update(['disk' => $target, 'remote_id' => $remote]);
                if ($changed !== 1) {
                    throw new RuntimeException('Sumber berubah selama migrasi.');
                }
            }
        });
    }
}
