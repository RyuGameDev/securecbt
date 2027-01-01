<?php

namespace App\Services\Exams;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SecurityFloor
{
    public const LEVELS = ['PRACTICE' => 0, 'COMPATIBILITY' => 1, 'STRICT' => 2];

    public const LABELS = ['PRACTICE' => 'Latihan · peramban biasa', 'COMPATIBILITY' => 'Kompatibilitas terbatas', 'STRICT' => 'Ketat · klien terverifikasi'];

    public function minimum(): string
    {
        if (config('exam.strict')) {
            return 'STRICT';
        }
        $level = DB::table('system_settings')->where('name', 'minimum_mode')->value('value') ?? (config('exam.allow_browser') ? 'PRACTICE' : 'COMPATIBILITY');
        if ($level === 'PRACTICE' && ! config('exam.allow_browser')) {
            return 'COMPATIBILITY';
        }

        return isset(self::LEVELS[$level]) ? $level : 'STRICT';
    }

    public function rules(): array
    {
        $data = DB::table('system_settings')->whereIn('name', ['grace', 'repeat'])->pluck('value', 'name');

        return ['grace' => min(120, max(2, (int) ($data['grace'] ?? 5))), 'repeat' => min(10, max(0, (int) ($data['repeat'] ?? 2)))];
    }

    public function available(): array
    {
        if (config('exam.strict')) {
            return ['STRICT' => self::LABELS['STRICT']];
        }

        return config('exam.allow_browser') ? self::LABELS : array_diff_key(self::LABELS, ['PRACTICE' => true]);
    }

    public function choices(): array
    {
        $floor = self::LEVELS[$this->minimum()];

        return array_filter(self::LABELS, fn ($mode) => self::LEVELS[$mode] >= $floor && ($mode !== 'PRACTICE' || config('exam.allow_browser')), ARRAY_FILTER_USE_KEY);
    }

    public function validate(string $mode): void
    {
        if (! isset($this->choices()[$mode])) {
            throw ValidationException::withMessages(['mode' => 'Kebijakan sekolah tidak mengizinkan mode ini.']);
        }
    }
}
