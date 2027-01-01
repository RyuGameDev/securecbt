<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Services\Media\MediaStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Randomizer;

final class Blueprint
{
    public function __construct(private MediaStore $media, private Randomizer $random = new Randomizer) {}

    public function bank(User $teacher, object $assignment)
    {
        return Question::availableTo($teacher)->where('questions.subject_id', $assignment->subject_id)
            ->where('questions.grade_level_id', $assignment->grade_level_id)->where('questions.state', 'ready')
            ->join('question_versions as v', fn ($j) => $j->on('v.question_id', '=', 'questions.id')->on('v.version', '=', 'questions.version'))
            ->select('questions.id', 'questions.topic', 'questions.difficulty', 'v.id as version_id', 'v.weight', 'v.kind', 'v.body', 'v.version')
            ->orderBy('questions.id')->get();
    }

    public function define(Exam $exam, User $teacher, object $assignment, array $data): int
    {
        $bank = $this->bank($teacher, $assignment)->keyBy('id');
        $total = 0;
        $seen = [];
        if ($data['selection'] === 'manual') {
            $ids = $data['question_ids'] ?? [];
            if (! $ids || count(array_unique($ids)) !== count($ids)) {
                $this->invalid('Pilih soal yang berbeda untuk ujian ini.');
            }
            $section = DB::table('exam_sections')->insertGetId(['exam_id' => $exam->id, 'quota' => count($ids)]);
            $rows = [];
            foreach ($ids as $id) {
                $item = $bank->get($id) ?? $this->invalid('Soal tidak tersedia, tidak siap, atau di luar penugasan.');
                $rows[] = ['exam_id' => $exam->id, 'exam_section_id' => $section, 'question_version_id' => $item->version_id,
                    'weight' => $data['weights'][$id] ?? $item->weight];
            }
            DB::table('exam_questions')->insert($rows);
            $total = count($ids);
        } else {
            foreach ($data['rules'] ?? [] as $rule) {
                if (empty($rule['quota'])) {
                    continue;
                }
                $topic = $rule['topic'] ?? '';
                $difficulty = $rule['difficulty'] ?? '';
                $pool = $bank->filter(fn ($question) => $question->topic === $topic && $question->difficulty === $difficulty);
                if ($rule['quota'] > $pool->count() || array_intersect($seen, $pool->keys()->all())) {
                    $this->invalid('Kuota melebihi stok atau kelompok kisi-kisi digunakan dua kali.');
                }
                $seen = [...$seen, ...$pool->keys()];
                $weight = $rule['weight'] ?? null;
                if (! $weight && $pool->pluck('weight')->unique()->count() > 1) {
                    $this->invalid('Isi bobot seragam agar setiap siswa memperoleh total poin yang sebanding.');
                }
                $section = DB::table('exam_sections')->insertGetId(['exam_id' => $exam->id, 'topic' => $topic, 'difficulty' => $difficulty,
                    'quota' => $rule['quota'], 'override_weight' => $weight]);
                $pool->chunk(200)->each(fn ($chunk) => DB::table('exam_questions')->insert($chunk->map(fn ($q) => [
                    'exam_id' => $exam->id, 'exam_section_id' => $section, 'question_version_id' => $q->version_id, 'weight' => $weight ?? $q->weight,
                ])->values()->all()));
                $total += (int) $rule['quota'];
            }
        }
        if ($total < 1 || $total > 200) {
            $this->invalid('Jumlah soal per peserta harus antara 1 dan 200.');
        }

        return $total;
    }

    public function preflight(Exam $exam, User $teacher): void
    {
        $rows = DB::table('exam_questions as eq')->join('question_versions as v', 'eq.question_version_id', '=', 'v.id')
            ->where('eq.exam_id', $exam->id)->get(['eq.*', 'v.kind', 'v.question_id', 'v.body', 'v.options', 'v.key_data', 'v.prompts']);
        $allowed = Question::availableTo($teacher)->whereIn('questions.id', $rows->pluck('question_id'))->where('state', 'ready')->count();
        if (! $allowed || $allowed !== $rows->count()) {
            $this->invalid('Sebagian soal telah diarsipkan atau izin penggunaannya telah dicabut.');
        }
        foreach ($rows as $row) {
            $key = json_decode($row->key_data, true, flags: JSON_THROW_ON_ERROR);
            $options = json_decode($row->options, true, flags: JSON_THROW_ON_ERROR);
            $ids = array_column($options, 'id');
            $answers = $key['answers'] ?? [];
            $valid = match ($row->kind) {
                'single','boolean' => count($answers) === 1 && count($ids) >= 2 && ! array_diff($answers, $ids),
                'multiple' => count($answers) >= 2 && count($answers) < count($ids) && ! array_diff($answers, $ids),
                'matching' => count($answers) === count($ids) && count($ids) >= 2 && ! array_diff(array_values($answers), $ids)
                    && ! array_diff(array_keys($answers), array_column(json_decode($row->prompts, true, flags: JSON_THROW_ON_ERROR), 'id')),
                'numeric' => isset($key['number'],$key['tolerance']) && $key['tolerance'] >= 0,
                'short' => count($answers) > 0,
                'essay' => ! empty($key['rubric']),
                default => false,
            };
            if (! $valid || ! $row->body || $row->weight <= 0 || count(array_unique($ids)) !== count($ids)) {
                $this->invalid('Periksa isi, kunci dan bobot soal nomor '.$row->question_id.'.');
            }
        }
        $sections = DB::table('exam_sections')->where('exam_id', $exam->id)->get();
        foreach ($sections as $section) {
            if ($rows->where('exam_section_id', $section->id)->count() < $section->quota) {
                $this->invalid('Kuota kelompok soal tidak terpenuhi.');
            }
        }
        if ($sections->sum('quota') !== $exam->question_count) {
            $this->invalid('Jumlah soal tidak sesuai kisi-kisi.');
        }
        $this->media->assertAvailable($rows->pluck('question_version_id')->all());
    }

    /** Mengambil kuota setiap kelompok lebih dahulu, kemudian menentukan urutan pengerjaan. */
    public function draw(Exam $exam): array
    {
        $pools = DB::table('exam_questions as eq')->join('exam_sections as s', 's.id', '=', 'eq.exam_section_id')
            ->where('eq.exam_id', $exam->id)->orderBy('eq.id')->get(['eq.*', 's.quota', 's.topic'])->groupBy('exam_section_id');
        $selected = [];
        foreach ($pools as $items) {
            $first = $items->first();
            $sample = $first->topic === null ? $items->all() : $this->random->shuffleArray($items->all());
            $selected = [...$selected, ...array_slice($sample, 0, $first->quota)];
        }
        if (count($selected) !== $exam->question_count) {
            $this->invalid('Kisi-kisi tidak lengkap. Hubungi guru.');
        }
        if ($exam->shuffle_questions) {
            $selected = $this->random->shuffleArray($selected);
        }
        $versions = DB::table('question_versions')->whereIn('id', array_column($selected, 'question_version_id'))
            ->get(['id', 'kind', 'options', 'shuffle'])->keyBy('id');
        $result = [];
        foreach ($selected as $idx => $question) {
            $version = $versions[$question->question_version_id];
            $options = json_decode($version->options, true, flags: JSON_THROW_ON_ERROR);
            $order = array_column($options, 'id');
            if ($version->kind === 'matching' || ($exam->shuffle_options && $version->shuffle)) {
                $movable = array_filter($options, fn ($item) => ! $item['fixed']);
                $shuffled = $this->random->shuffleArray(array_column($movable, 'id'));
                foreach (array_keys($movable) as $position) {
                    $order[$position] = array_pop($shuffled);
                }
            }
            $result[] = ['question_version_id' => $version->id, 'weight' => $question->weight, 'position' => $idx + 1,
                'option_order' => json_encode($order,JSON_THROW_ON_ERROR)];
        }

        return $result;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['question_ids' => $message]);
    }
}
