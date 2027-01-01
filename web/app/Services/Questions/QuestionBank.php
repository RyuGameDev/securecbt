<?php

namespace App\Services\Questions;

use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Support\Academics;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class QuestionBank
{
    public const TYPES = [
        'single' => 'Pilihan ganda', 'multiple' => 'Pilihan ganda kompleks', 'boolean' => 'Benar atau salah',
        'matching' => 'Menjodohkan', 'short' => 'Isian singkat', 'numeric' => 'Numerik', 'essay' => 'Esai',
    ];

    public function __construct(private RichText $text) {}

    public function save(User $teacher, array $input, ?Question $question = null): Question
    {
        abort_unless($teacher->has('guru'), 403);
        if ($question) {
            Gate::forUser($teacher)->authorize('update', $question);
        }
        $values = Validator::make($input, [
            'assignment_id' => 'required|integer', 'version' => 'nullable|integer|min:1',
            'kind' => ['required', Rule::in(array_keys(self::TYPES))],
            'topic' => 'required|string|max:120', 'difficulty' => 'required|in:mudah,sedang,sulit',
            'competency' => 'nullable|string|max:180', 'tags' => 'nullable|string|max:255',
            'state' => 'required|in:draft,ready', 'body' => 'required|string|max:50000', 'explanation' => 'nullable|string|max:30000',
            'weight' => 'required|numeric|min:0.01|max:1000', 'shuffle' => 'nullable|boolean',
            'options' => 'nullable|array|max:10', 'options.*' => 'array', 'options.*.id' => 'nullable|uuid',
            'options.*.prompt_id' => 'nullable|uuid', 'options.*.html' => 'nullable|string|max:8000',
            'options.*.left' => 'nullable|string|max:8000', 'options.*.correct' => 'nullable|boolean', 'options.*.fixed' => 'nullable|boolean',
            'truth' => 'nullable|in:true,false', 'accepted' => 'nullable|string|max:4000', 'case_sensitive' => 'nullable|boolean',
            'number' => 'nullable|numeric|between:-1000000000000,1000000000000', 'tolerance' => 'nullable|numeric|min:0|max:1000000000000',
            'partial' => 'nullable|boolean', 'penalty' => 'nullable|numeric|between:0,100', 'rubric' => 'nullable|string|max:5000',
            'shares' => 'nullable|array|max:100', 'shares.*' => 'integer|distinct',
        ])->validate();
        $assignment = Academics::assignments($teacher->id)->where('t.id', $values['assignment_id'])->addSelect('c.grade_level_id')->first();
        abort_unless($assignment, 403);
        if ($question && ($question->subject_id !== $assignment->subject_id || $question->grade_level_id !== $assignment->grade_level_id)) {
            $this->invalid('Gunakan duplikasi untuk memindahkan soal ke mata pelajaran atau tingkat lain.');
        }
        $media = [];
        $body = $this->text->clean($values['body'], $media);
        $explanation = $this->text->clean($values['explanation'] ?? '', $media, false);
        [$options,$prompts,$key] = $this->definition($values, $media);
        RichText::checkMedia($teacher, $media);
        $category = [
            'subject_id' => $assignment->subject_id, 'semester_id' => $assignment->semester_id, 'grade_level_id' => $assignment->grade_level_id,
            'topic' => trim($values['topic']), 'difficulty' => $values['difficulty'], 'competency' => $values['competency'] ?? null, 'tags' => $values['tags'] ?? null,
        ];
        $shares = array_values(array_diff(array_map('intval', $values['shares'] ?? []), [$teacher->id]));
        if ($shares && Academics::assignments()->whereIn('t.user_id', $shares)->where('t.subject_id', $assignment->subject_id)
            ->where('c.grade_level_id', $assignment->grade_level_id)->distinct()->count('t.user_id') !== count($shares)) {
            $this->invalid('Guru penerima harus mengajar mata pelajaran dan tingkat yang sama.');
        }

        return DB::transaction(function () use ($question, $values, $teacher, $media, $body, $explanation, $category, $shares, $options, $prompts, $key) {
            $record = $question ? Question::lockForUpdate()->findOrFail($question->id) : new Question;
            if ($question && $record->version !== (int) ($values['version'] ?? 0)) {
                $this->invalid('Versi soal sudah berubah. Buka ulang soal sebelum menyimpan.');
            }
            $record->fill($category + ['user_id' => $teacher->id, 'state' => $values['state'], 'version' => ($record->version ?? 0) + 1])->save();
            $version = QuestionVersion::create([
                'question_id' => $record->id, 'version' => $record->version, 'kind' => $values['kind'], 'category' => $category,
                'body' => $body, 'options' => $options, 'prompts' => $prompts, 'key_data' => $key, 'weight' => round((float) $values['weight'], 2),
                'shuffle' => (bool) ($values['shuffle'] ?? false), 'explanation' => $explanation, 'created_at' => now(),
            ]);
            if ($media) {
                DB::table('question_media')->insert(array_values(array_map(fn ($id) => ['question_version_id' => $version->id, 'media_file_id' => $id], $media)));
            }
            DB::table('question_shares')->where('question_id', $record->id)->delete();
            if ($shares) {
                DB::table('question_shares')->insert(array_map(fn ($id) => ['question_id' => $record->id, 'user_id' => $id], $shares));
            }
            Audit::record($question ? 'soal.versi_baru' : 'soal.dibuat', $record->id, ['version' => $record->version, 'count' => count($shares)]);

            return $record;
        }, 3);
    }

    private function definition(array $v, array &$media): array
    {
        $kind = $v['kind'];
        $options = [];
        $prompts = [];
        $key = ['partial' => in_array($kind, ['multiple', 'matching'], true) && ! empty($v['partial']), 'penalty' => (float) ($v['penalty'] ?? 0)];
        if (in_array($kind, ['single', 'multiple', 'matching'], true)) {
            $answers = [];
            $used = [];
            foreach ($v['options'] ?? [] as $option) {
                $html = $this->text->clean($option['html'] ?? '', $media, false);
                $left = $kind === 'matching' ? $this->text->clean($option['left'] ?? '', $media, false) : '';
                if (! $this->visible($html) && ! $this->visible($left) && empty($option['correct'])) {
                    continue;
                }
                if (! $this->visible($html) || ($kind === 'matching' && ! $this->visible($left))) {
                    $this->invalid('Lengkapi seluruh isi pilihan dan pasangan.');
                }
                $id = $option['id'] ?? (string) Str::uuid();
                if (isset($used[$id]) || in_array($html, array_column($options, 'html'), true)) {
                    $this->invalid('Isi dan identitas pilihan harus unik.');
                }
                $used[$id] = true;
                $options[] = ['id' => $id, 'html' => $html, 'fixed' => $kind !== 'matching' && ! empty($option['fixed'])];
                if ($kind === 'matching') {
                    $promptId = $option['prompt_id'] ?? (string) Str::uuid();
                    if (isset($used[$promptId]) || in_array($left, array_column($prompts, 'html'), true)) {
                        $this->invalid('Pernyataan untuk menjodohkan harus unik.');
                    }
                    $used[$promptId] = true;
                    $prompts[] = ['id' => $promptId, 'html' => $left];
                    $answers[$promptId] = $id;
                } elseif (! empty($option['correct'])) {
                    $answers[] = $id;
                }
            }
            if (count($options) < 2) {
                $this->invalid('Tambahkan minimal dua pilihan.');
            }
            if ($kind === 'single' && count($answers) !== 1) {
                $this->invalid('Pilih tepat satu jawaban benar.');
            }
            if ($kind === 'multiple' && (count($answers) < 2 || count($answers) === count($options))) {
                $this->invalid('Pilih minimal dua jawaban benar dan sisakan satu pengecoh.');
            }
            $key['answers'] = $answers;
        } elseif ($kind === 'boolean') {
            if (! isset($v['truth'])) {
                $this->invalid('Pilih kunci benar atau salah.');
            }
            $options = [['id' => 'true', 'html' => 'Benar', 'fixed' => true], ['id' => 'false', 'html' => 'Salah', 'fixed' => true]];
            $key['answers'] = [$v['truth']];
        } elseif ($kind === 'short') {
            $accepted = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $v['accepted'] ?? '')), fn ($t) => $t !== '')));
            if (! $accepted || count($accepted) > 50) {
                $this->invalid('Isi 1–50 jawaban yang diterima, satu per baris.');
            }
            $key['answers'] = $accepted;
            $key['case_sensitive'] = ! empty($v['case_sensitive']);
        } elseif ($kind === 'numeric') {
            if (! isset($v['number'])) {
                $this->invalid('Nilai acuan numerik wajib diisi.');
            }
            $key['number'] = (float) $v['number'];
            $key['tolerance'] = (float) ($v['tolerance'] ?? 0);
        } else {
            $key['rubric'] = trim($v['rubric'] ?? '');
            if ($key['rubric'] === '') {
                $this->invalid('Tuliskan rubrik penilaian esai.');
            }
            $key['penalty'] = 0;
        }

        return [$options, $prompts, $key];
    }

    private function visible(string $html): bool
    {
        return str_contains($html, '<img') || (bool) preg_match('/[^\s\p{Z}\p{C}]/u', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function duplicate(User $teacher, Question $source): Question
    {
        Gate::forUser($teacher)->authorize('view', $source);

        return DB::transaction(function () use ($source, $teacher) {
            $source = Question::lockForUpdate()->findOrFail($source->id);
            $copy = $source->replicate();
            $copy->fill(['state' => 'draft', 'version' => 1, 'user_id' => $teacher->id])->save();
            $original = $source->current;
            $version = $original->replicate();
            $version->fill(['question_id' => $copy->id, 'version' => 1, 'created_at' => now()])->save();
            $media = DB::table('question_media')->where('question_version_id', $original->id)->pluck('media_file_id');
            foreach ($media as $id) {
                DB::table('question_media')->insert(['question_version_id' => $version->id, 'media_file_id' => $id]);
            }
            Audit::record('soal.duplikasi', $copy->id, ['from' => $source->id]);

            return $copy;
        });
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['body' => $message]);
    }
}
