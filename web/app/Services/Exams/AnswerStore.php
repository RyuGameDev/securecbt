<?php

namespace App\Services\Exams;

use App\Models\ExamAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AnswerStore
{
    public function question(ExamAttempt $attempt, int $position, bool $currentOnly = false): object
    {
        if ($attempt->policy['navigation'] === 'sequential' || $currentOnly) {
            abort_unless($position === $attempt->position, 409, 'Nomor ini tidak dapat diakses. Muat ulang posisi ujian.');
        }

        return DB::table('attempt_questions as aq')->join('question_versions as v', 'v.id', '=', 'aq.question_version_id')
            ->leftJoin('attempt_answers as a', 'a.attempt_question_id', '=', 'aq.id')
            ->where(['aq.exam_attempt_id' => $attempt->id, 'aq.position' => $position])
            ->first(['aq.id', 'aq.weight', 'aq.position', 'aq.option_order', 'aq.question_version_id', 'v.body', 'v.kind', 'v.options', 'v.prompts',
                'a.value', 'a.flagged', 'a.revision', 'a.request_id']) ?? abort(404);
    }

    public function present(object $row): array
    {
        $options = collect(json_decode($row->options, true, flags: JSON_THROW_ON_ERROR))->keyBy('id');
        $prompts = json_decode($row->prompts, true, flags: JSON_THROW_ON_ERROR);
        $order = json_decode($row->option_order, true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => $row->id, 'kind' => $row->kind, 'position' => $row->position, 'weight' => (float) $row->weight,
            'body' => $this->content($row->body),
            'options' => array_map(fn ($id) => ['id' => $id, 'html' => $this->content($options[$id]['html'])], $order),
            'prompts' => array_map(fn ($p) => ['id' => $p['id'], 'html' => $this->content($p['html'])], $prompts),
            'value' => $row->value === null ? null : json_decode($row->value, true, flags: JSON_THROW_ON_ERROR),
            'flagged' => (bool) $row->flagged, 'revision' => $row->revision ?? 0,
        ];
    }

    private function content(string $html): string
    {
        return preg_replace('~src="/media/([a-f0-9-]{36})"~', 'data-media="$1"', $html);
    }

    public function navigator(ExamAttempt $attempt): array
    {
        return DB::table('attempt_questions as q')->leftJoin('attempt_answers as a', 'a.attempt_question_id', '=', 'q.id')
            ->where('q.exam_attempt_id', $attempt->id)->orderBy('q.position')
            ->selectRaw('q.position, a.flagged, a.value IS NOT NULL as answered')->get()
            ->map(fn ($row) => ['position' => $row->position, 'flagged' => (bool) $row->flagged, 'answered' => (bool) $row->answered])->all();
    }

    public function save(ExamAttempt $attempt, array $input): array
    {
        $row = $this->question($attempt, (int) $input['position'], true);
        abort_unless($row->id === (int) $input['question_id'], 404);
        $revision = (int) ($row->revision ?? 0);
        $value = $this->normalize($row, $input['answer'] ?? null);
        $encoded = $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $flag = (bool) $input['flagged'];
        if ($input['request_id'] === $row->request_id) {
            $saved = $row->value === null ? null : json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            if (is_array($saved) && $row->kind === 'matching') {
                ksort($saved);
            }
            abort_unless($saved === $value && (bool) $row->flagged === $flag && (int) $input['revision'] === $revision - 1, 409, 'Permintaan ulang tidak identik.');

            return ['revision' => $revision, 'answered' => $saved !== null, 'flagged' => $flag, 'duplicate' => true];
        }
        abort_unless((int) $input['revision'] === $revision, 409, 'Versi jawaban sudah berubah. Muat ulang agar jawaban terbaru tidak tertimpa.');
        DB::table('attempt_answers')->updateOrInsert(['attempt_question_id' => $row->id], [
            'value' => $encoded, 'flagged' => $flag, 'request_id' => $input['request_id'], 'saved_at' => now(), 'revision' => $revision + 1,
        ]);
        $count = $attempt->answered + (int) ($value !== null) - (int) ($row->value !== null);
        $attempt->update(['answered' => $count, 'last_seen_at' => now()]);

        return ['revision' => $revision + 1, 'answered' => $value !== null, 'flagged' => $flag, 'duplicate' => false];
    }

    private function normalize(object $row, mixed $value): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        $ids = json_decode($row->option_order, true, flags: JSON_THROW_ON_ERROR);
        if (in_array($row->kind, ['single', 'boolean'])) {
            if (! is_string($value) || ! in_array($value, $ids, true)) {
                $this->invalid();
            }

            return $value;
        }
        if ($row->kind === 'multiple') {
            if (! is_array($value) || ! array_is_list($value) || count($value) > count($ids)) {
                $this->invalid();
            }
            foreach ($value as $id) {
                if (! is_string($id) || ! in_array($id, $ids, true)) {
                    $this->invalid();
                }
            }
            if (count(array_unique($value)) !== count($value)) {
                $this->invalid();
            }
            sort($value);

            return $value;
        }
        if ($row->kind === 'matching') {
            $prompts = array_column(json_decode($row->prompts, true, flags: JSON_THROW_ON_ERROR), 'id');
            if (! is_array($value) || array_diff(array_keys($value), $prompts)) {
                $this->invalid();
            }
            foreach ($value as $match) {
                if (! is_string($match) || ! in_array($match, $ids, true)) {
                    $this->invalid();
                }
            }
            ksort($value);

            return $value;
        }
        if (! is_string($value) || mb_strlen($value) > ($row->kind === 'essay' ? 12000 : 500)) {
            $this->invalid();
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if ($row->kind === 'numeric') {
            $value = str_replace(',', '.', $value);
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                $this->invalid();
            }
        }

        return $value;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['answer' => 'Jawaban tidak sesuai jenis atau pilihan soal. Periksa kembali isian Anda.']);
    }
}
