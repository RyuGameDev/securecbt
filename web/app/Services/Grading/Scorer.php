<?php

namespace App\Services\Grading;

use InvalidArgumentException;

final class Scorer
{
    public function points(string $kind, array $key, mixed $answer, float $weight): ?float
    {
        if ($kind === 'essay') {
            return null;
        }
        if ($answer === null || $answer === '' || $answer === []) {
            return 0.0;
        }
        $right = $key['answers'] ?? [];
        $credit = match ($kind) {
            'single','boolean' => (float) in_array($answer, $right, true),
            'multiple' => $this->multiple($right, $answer, $key),
            'matching' => $this->matching($right, $answer, $key['partial'] ?? false),
            'short' => $this->short($right, (string) $answer, $key['case_sensitive'] ?? false),
            'numeric' => $this->numeric((string) $answer, (float) $key['number'], (float) $key['tolerance']),
            default => throw new InvalidArgumentException('Jenis soal tidak dikenal.'),
        };
        if ($credit === 0.0) {
            $credit = -min(100, max(0, (float) ($key['penalty'] ?? 0))) / 100;
        }

        return round($credit * $weight, 4, PHP_ROUND_HALF_UP);
    }

    private function multiple(array $right, array $answer, array $key): float
    {
        $correct = count(array_intersect($right, array_unique($answer)));
        $wrong = count(array_diff(array_unique($answer), $right));
        if (! $wrong && $correct === count($right)) {
            return 1;
        }
        if (empty($key['partial'])) {
            return 0;
        }
        $distractors = max(1, ($key['option_count'] ?? count($right) + 1) - count($right));

        return max(0, $correct / max(1, count($right)) - $wrong / $distractors);
    }

    private function matching(array $right, array $answer, bool $partial): float
    {
        $correct = 0;
        foreach ($right as $prompt => $id) {
            if (($answer[$prompt] ?? null) === $id) {
                $correct++;
            }
        }

        return $partial ? $correct / count($right) : (float) ($correct === count($right));
    }

    private function short(array $right, string $answer, bool $case): float
    {
        $normalize = static function (string $text) use ($case) {
            $text = \Normalizer::normalize(trim($text), \Normalizer::FORM_C) ?: trim($text);

            return $case ? $text : mb_strtolower($text, 'UTF-8');
        };

        return (float) in_array($normalize($answer), array_map($normalize, $right), true);
    }

    private function numeric(string $answer, float $target, float $tolerance): float
    {
        $value = str_replace(',', '.', trim($answer));
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return 0;
        }
        if ($tolerance === 0.0) {
            return (float) ((float) $value === $target);
        }
        $difference = abs((float) $value - $target);
        $epsilon = PHP_FLOAT_EPSILON * max(abs($target),abs((float) $value),$tolerance) * 4;

        return (float) ($difference <= $tolerance + $epsilon);
    }
}
