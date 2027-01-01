<?php

namespace Tests\Unit;

use App\Services\Grading\Scorer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScorerTest extends TestCase
{
    public static function cases(): array
    {
        return [
            ['single', ['answers' => ['b']], 'b', 4.0],
            ['boolean', ['answers' => ['false']], 'true', 0.0],
            ['single', ['answers' => ['a'], 'penalty' => 25], 'b', -1.0],
            ['single', ['answers' => ['a'], 'penalty' => 25], null, 0.0],
            ['multiple', ['answers' => ['a', 'b'], 'partial' => true, 'option_count' => 4], ['a'], 2.0],
            ['multiple', ['answers' => ['a', 'b'], 'partial' => true, 'option_count' => 4], ['a', 'b', 'c', 'd'], 0.0],
            ['multiple', ['answers' => ['a', 'b'], 'partial' => false], ['b', 'a'], 4.0],
            ['matching', ['answers' => ['x' => 'A', 'y' => 'B'], 'partial' => true], ['x' => 'A', 'y' => 'A'], 2.0],
            ['short', ['answers' => ['kota', 'desa']], ' DESA ', 4.0],
            ['short', ['answers' => ['0']], '0', 4.0],
            ['short', ['answers' => ['satu'], 'case_sensitive' => true], 'SATU', 0.0],
            ['numeric', ['number' => 0.3, 'tolerance' => 0.1], '0,4', 4.0],
            ['numeric', ['number' => 1.2, 'tolerance' => 0.1], '1.301', 0.0],
            ['numeric', ['number' => 0, 'tolerance' => 0], '0', 4.0],
            ['essay', [], 'Sebuah jawaban', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_koreksi_terbobot(string $kind, array $key, mixed $answer, ?float $expected): void
    {
        $this->assertSame($expected, (new Scorer)->points($kind, $key, $answer, 4));
    }
}
