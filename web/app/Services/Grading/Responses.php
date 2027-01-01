<?php

namespace App\Services\Grading;

use App\Models\ExamAttempt;
use Illuminate\Support\Facades\DB;

final class Responses
{
    public function query(array $attemptIds)
    {
        return DB::table('attempt_questions as q')
            ->join('exam_attempts as a', 'q.exam_attempt_id', '=', 'a.id')
            ->join('question_versions as v', 'q.question_version_id', '=', 'v.id')
            ->leftJoin('attempt_answers as r', 'r.attempt_question_id', '=', 'q.id')
            ->whereIn('q.exam_attempt_id', $attemptIds)->whereIn('a.status', ExamAttempt::FINISHED)
            ->select('q.id', 'a.exam_id', 'q.exam_attempt_id', 'q.position', 'q.weight', 'q.points', 'q.feedback', 'q.option_order', 'v.id as version_id', 'v.version',
                'v.question_id', 'v.kind', 'v.body', 'v.options', 'v.prompts', 'r.value')
            ->orderBy('q.exam_attempt_id')->orderBy('q.position');
    }

    public function forTeacher(ExamAttempt $attempt)
    {
        return $this->query([$attempt->id])->addSelect('v.key_data', 'v.explanation')->get()->map(function ($row) {
            $row = $this->decode($row);
            $key = json_decode($row->key_data, true, flags: JSON_THROW_ON_ERROR);
            $row->rubric = $key['rubric'] ?? null;
            $row->correct = match ($row->kind) {
                'numeric' => $key['number'].' ± '.$key['tolerance'],
                'short' => implode(' / ', $key['answers']),
                'essay' => 'Penilaian guru',
                default => $this->describe($row, $key['answers']),
            };

            return $row;
        });
    }

    public function decode(object $row): object
    {
        $row->options = json_decode($row->options, true, flags: JSON_THROW_ON_ERROR);
        $row->prompts = json_decode($row->prompts, true, flags: JSON_THROW_ON_ERROR);
        $row->option_order = json_decode($row->option_order, true, flags: JSON_THROW_ON_ERROR);
        $row->value = $row->value === null ? null : json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
        $row->display = $this->describe($row, $row->value);

        return $row;
    }

    private function describe(object $row, mixed $value): string
    {
        if ($value === null) {
            return 'Tidak dijawab';
        }
        $labels = [];
        foreach ($row->options as $idx => $opt) {
            $text = trim(html_entity_decode(strip_tags($opt['html']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $labels[$opt['id']] = chr(65 + $idx).' · '.($text !== '' ? $text : 'Gambar');
        }
        if (in_array($row->kind, ['single', 'multiple', 'boolean'])) {
            return implode(', ', array_map(fn ($id) => $labels[$id] ?? '—', (array) $value));
        }
        if ($row->kind === 'matching') {
            $pairs = [];
            foreach ($row->prompts as $idx => $prompt) {
                $pairs[] = ($idx + 1).' → '.($labels[$value[$prompt['id']] ?? ''] ?? '—');
            }

            return implode("\n",$pairs);
        }

        return (string) $value;
    }
}
