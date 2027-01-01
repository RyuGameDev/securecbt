<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Services\Questions\QuestionBank;
use App\Services\Questions\QuestionExchange;
use App\Support\Academics;
use App\Support\Audit;
use App\Support\Workbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QuestionExchangeController extends Controller
{
    public function show(Request $r)
    {
        $assignments = Academics::assignments($r->user()->id)->get()->mapWithKeys(fn ($a) => [$a->id => $a->subject.' · '.$a->classroom.' · '.$a->semester.' '.$a->year]);

        return view('questions.exchange', compact('assignments'));
    }

    public function export(Request $r, Workbook $book, QuestionExchange $exchange)
    {
        $header = QuestionExchange::HEADERS;
        if ($r->boolean('template')) {
            return $book->export('templat-soal', ['Soal' => [$header, [], array_keys($header)]]);
        }
        $rows = Question::availableTo($r->user())->where('user_id', $r->user()->id)->where('state', '!=', 'archived')->with('current')
            ->lazyById(100)->map(fn ($question) => $exchange->row($question));
        Audit::record('soal.ekspor', auth()->id(), ['format' => 'xlsx']);

        return $book->export('bank-soal', ['Soal' => [$header, $rows, [15]]]);
    }

    public function import(Request $r, Workbook $book, QuestionExchange $exchange, QuestionBank $bank)
    {
        $v = $r->validate(['assignment_id' => 'required|integer', 'file' => 'required|file|max:2048', 'topic' => 'required|string|max:120', 'rubric' => 'nullable|string|max:5000']);
        abort_unless(Academics::assignments($r->user()->id)->where('t.id', $v['assignment_id'])->exists(), 403);
        $file = $r->file('file');
        $items = match (strtolower($file->getClientOriginalExtension())) {
            'xlsx','csv' => array_map(fn ($row) => $exchange->spreadsheet($row), $book->read($file, QuestionExchange::HEADERS, 200)),
            'gift','txt' => $exchange->gift($file->get()),
            'xml' => $exchange->xml($file->get()),
            default => throw ValidationException::withMessages(['file' => 'Gunakan XLSX, CSV, GIFT UTF-8, atau Moodle XML.']),
        };
        if (! $items || count($items) > 200) {
            throw ValidationException::withMessages(['file' => 'Impor harus memuat 1–200 soal.']);
        }
        DB::transaction(function () use ($items, $bank, $v, $r) {
            foreach (array_values($items) as $i => $data) {
                if (empty($data['topic'])) {
                    $data['topic'] = $v['topic'];
                }
                if (empty($data['rubric'])) {
                    $data['rubric'] = $v['rubric'] ?? null;
                }
                try {
                    $bank->save($r->user(), $data + ['assignment_id' => $v['assignment_id'], 'difficulty' => 'sedang', 'weight' => 1, 'state' => 'draft']);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['file' => 'Soal ke-'.($i + 1).' gagal. '.collect($e->errors())->flatten()->first()]);
                }
            }
            Audit::record('soal.impor', $v['assignment_id'], ['count' => count($items)]);
        });

        return redirect()->route('questions.index', ['state' => 'draft'])->with('success',count($items).' soal diimpor sebagai draf. Periksa isinya sebelum digunakan.');
    }
}
