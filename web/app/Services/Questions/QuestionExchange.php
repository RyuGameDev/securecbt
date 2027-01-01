<?php

namespace App\Services\Questions;

use App\Models\Question;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;

final class QuestionExchange
{
    public const HEADERS = ['jenis', 'pertanyaan', 'materi', 'kesulitan', 'bobot', 'pilihan_a', 'pilihan_b', 'pilihan_c', 'pilihan_d', 'pilihan_e',
        'pilihan_f', 'pilihan_g', 'pilihan_h', 'pilihan_i', 'pilihan_j', 'kunci', 'toleransi', 'pembahasan', 'kompetensi', 'tag', 'acak', 'tetap', 'parsial', 'penalti', 'peka_huruf'];

    public function spreadsheet(array $row): array
    {
        $kind = strtolower($row['jenis']);
        $data = ['kind' => $kind, 'body' => $row['pertanyaan'], 'weight' => $row['bobot'] ?: 1, 'topic' => $row['materi'], 'difficulty' => $row['kesulitan'] ?: 'sedang',
            'competency' => $row['kompetensi'], 'tags' => $row['tag'], 'explanation' => $row['pembahasan'], 'shuffle' => $row['acak'] ?: 0,
            'partial' => $row['parsial'] ?: 0, 'penalty' => $row['penalti'] ?: 0];
        $key = $row['kunci'];
        if (in_array($kind, ['single', 'multiple', 'matching'])) {
            $answers = $this->letters($key);
            $fixed = $this->letters($row['tetap']);
            $available = [];
            foreach (range('a', 'j') as $letter) {
                $text = $row['pilihan_'.$letter];
                if ($text === '') {
                    continue;
                }
                $available[] = $letter;
                if ($kind === 'matching') {
                    $pair = explode('=>', $text, 2);
                    if (count($pair) !== 2) {
                        $this->fail('Pisahkan pernyataan dan pasangan dengan tanda =>.');
                    }
                    $data['options'][] = ['left' => $pair[0], 'html' => $pair[1]];
                } else {
                    $data['options'][] = ['html' => $text, 'correct' => in_array($letter, $answers, true), 'fixed' => in_array($letter, $fixed, true)];
                }
            }
            if (array_diff([...$answers, ...$fixed], $available)) {
                $this->fail('Kunci atau posisi tetap merujuk pilihan yang kosong.');
            }
        } elseif ($kind === 'boolean') {
            $data['truth'] = match (strtolower($key)) {
                'benar','true' => 'true','salah','false' => 'false',default => null
            };
        } elseif ($kind === 'numeric') {
            $data['number'] = $key;
            $data['tolerance'] = $row['toleransi'] ?: 0;
        } elseif ($kind === 'short') {
            $data['accepted'] = str_replace('|', "\n", $key);
            $data['case_sensitive'] = $row['peka_huruf'] ?: 0;
        } elseif ($kind === 'essay') {
            $data['rubric'] = $key;
        }

        return $data;
    }

    private function letters(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode(',', strtolower($text))), fn ($v) => $v !== ''));
    }

    public function row(Question $question): array
    {
        $v = $question->current;
        $k = $v->key_data;
        $answer = [];
        $fixed = [];
        $options = [];
        foreach ($v->options as $i => $item) {
            if ($v->kind === 'boolean') {
                break;
            }
            $options[] = ($v->kind === 'matching' ? $v->prompts[$i]['html'].' => ' : '').$item['html'];
            if ($v->kind !== 'matching' && in_array($item['id'], $k['answers'], true)) {
                $answer[] = chr(65 + $i);
            }
            if ($item['fixed']) {
                $fixed[] = chr(65 + $i);
            }
        }
        $text = match ($v->kind) {
            'short' => implode('|', $k['answers']),'boolean' => $k['answers'][0],'numeric' => $k['number'],'essay' => $k['rubric'],
            default => implode(',', $answer),
        };

        return [$v->kind, $v->body, $question->topic, $question->difficulty, $v->weight, ...array_pad($options, 10, ''), $text, $k['tolerance'] ?? '',
            $v->explanation, $question->competency, $question->tags, (int) $v->shuffle, implode(',', $fixed), (int) $k['partial'], $k['penalty'], (int) ($k['case_sensitive'] ?? 0)];
    }

    public function gift(string $content): array
    {
        $this->plain($content);
        $clean = preg_replace('~^\s*//[^\r\n]*~m', '', str_replace("\r", '', $content));
        $items = [];
        foreach (preg_split('/\n[ \t]*\n+/', trim($clean), -1, PREG_SPLIT_NO_EMPTY) as $block) {
            if (! preg_match('/^(?:::[^:]*::)?\s*([^{}]+)\{([^{}]*)\}\s*$/sD', trim($block), $match)) {
                $this->fail('Blok GIFT tidak didukung. Pisahkan setiap soal dengan baris kosong dan gunakan teks biasa.');
            }
            $body = trim($match[1]);
            $key = trim($match[2]);
            if (str_contains($key, '%') || str_contains($key, '\\') || preg_match('/^\[(html|markdown|moodle)\]/i', $body)) {
                $this->fail('GIFT berbobot, karakter escape dan penanda format belum didukung.');
            }
            $data = ['body' => e($body)];
            if (in_array(strtoupper($key), ['TRUE', 'T', 'FALSE', 'F'])) {
                $data += ['kind' => 'boolean', 'truth' => in_array(strtoupper($key), ['TRUE', 'T']) ? 'true' : 'false'];
            } elseif (preg_match('/^#\s*(-?\d+(?:\.\d+)?)(?:\s*:\s*(\d+(?:\.\d+)?))?$/D', $key, $number)) {
                $data += ['kind' => 'numeric', 'number' => $number[1], 'tolerance' => $number[2] ?? 0];
            } elseif ($key === '') {
                $data['kind'] = 'essay';
            } elseif (! str_contains($key, '#') && preg_match('/^[=~]/', $key)) {
                $parts = preg_split('/(?=[=~])/', $key, -1, PREG_SPLIT_NO_EMPTY);
                if (str_contains($key, '->')) {
                    $data['kind'] = 'matching';
                    foreach ($parts as $part) {
                        $pair = explode('->', substr($part, 1), 2);
                        if (count($pair) !== 2 || $part[0] !== '=') {
                            $this->fail('Pasangan GIFT tidak valid.');
                        }
                        $data['options'][] = ['left' => e(trim($pair[0])), 'html' => e(trim($pair[1]))];
                    }
                } elseif (str_contains($key, '~')) {
                    $data['kind'] = 'single';
                    foreach ($parts as $part) {
                        $data['options'][] = ['html' => e(trim(substr($part, 1))), 'correct' => $part[0] === '='];
                    }
                } else {
                    $data += ['kind' => 'short', 'accepted' => implode("\n", array_map(fn ($p) => trim(substr($p, 1)), $parts))];
                }
            } else {
                $this->fail('Kunci GIFT tidak didukung, termasuk umpan balik per pilihan.');
            }
            $items[] = $data;
        }

        return $items;
    }

    public function xml(string $content): array
    {
        $this->plain($content);
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)|<file\b|@PLUGINFILE@|<\?xml[^>]*encoding\s*=\s*["\'](?!utf-8)/i', $content)) {
            $this->fail('XML harus UTF-8 tanpa entitas, DTD atau berkas tersemat.');
        }
        $xml = @simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || $xml->getName() !== 'quiz') {
            $this->fail('Struktur XML Moodle tidak valid.');
        }
        $items = [];
        foreach ($xml->question as $q) {
            $kind = (string) $q['type'];
            if ($kind === 'category') {
                continue;
            }
            $data = ['body' => (string) $q->questiontext->text, 'explanation' => (string) ($q->generalfeedback->text ?? ''),
                'weight' => (string) ($q->defaultgrade ?? 1), 'shuffle' => in_array(strtolower((string) $q->shuffleanswers), ['true', '1'])];
            $answers = [];
            foreach ($q->answer as $answer) {
                $fraction = (float) $answer['fraction'];
                $answers[] = ['text' => trim((string) $answer->text), 'fraction' => $fraction, 'tolerance' => (string) ($answer->tolerance ?? 0)];
            }
            $right = array_values(array_filter($answers, fn ($a) => $a['fraction'] > 0));
            if ($kind === 'multichoice') {
                $data['kind'] = in_array(strtolower((string) $q->single), ['false', '0']) ? 'multiple' : 'single';
                foreach ($answers as $a) {
                    if ($a['fraction'] < 0 || ($a['fraction'] > 0 && abs($a['fraction'] - 100 / max(1, count($right))) > 0.01)) {
                        $this->fail('Bobot tidak seragam pada opsi XML belum didukung.');
                    }
                    $data['options'][] = ['html' => $a['text'], 'correct' => $a['fraction'] > 0];
                }
            } elseif ($kind === 'matching') {
                $data['kind'] = 'matching';
                foreach ($q->subquestion as $sub) {
                    $data['options'][] = ['left' => (string) $sub->text, 'html' => (string) $sub->answer->text];
                }
            } elseif ($kind === 'essay') {
                $data['kind'] = 'essay';
                $rubric = trim(strip_tags((string) ($q->graderinfo->text ?? '')));
                if ($rubric !== '') {
                    $data['rubric'] = $rubric;
                }
            } elseif ($kind === 'shortanswer') {
                if (array_filter($right, fn ($a) => $a['fraction'] !== 100.0 || str_contains($a['text'], '*'))) {
                    $this->fail('Isian XML dengan wildcard atau kredit pecahan belum didukung.');
                }
                $data += ['kind' => 'short', 'accepted' => implode("\n", array_column($right, 'text')), 'case_sensitive' => (int) $q->usecase === 1];
            } elseif (in_array($kind, ['truefalse', 'numerical'], true) && count($right) === 1 && $right[0]['fraction'] === 100.0) {
                if (isset($q->units->unit)) {
                    $this->fail('Konversi satuan numerik belum tersedia.');
                }
                $data += $kind === 'truefalse' ? ['kind' => 'boolean', 'truth' => strtolower($right[0]['text'])] :
                    ['kind' => 'numeric', 'number' => $right[0]['text'], 'tolerance' => $right[0]['tolerance']];
            } else {
                $this->fail('Jenis soal atau aturan jawaban XML belum didukung.');
            }
            $items[] = $data;
        }

        return $items;
    }

    private function plain(string $content): void
    {
        if (! mb_check_encoding($content, 'UTF-8') || str_contains($content,"\0") || strlen($content) > 2097152) {
            $this->fail('Gunakan teks UTF-8 hingga 2 MB.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
