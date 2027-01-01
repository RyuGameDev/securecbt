<?php

namespace App\Http\Controllers;

use App\Services\Imports\ImportPlan;
use App\Support\Audit;
use App\Support\Workbook;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ImportController extends Controller
{
    public function index()
    {
        $history = DB::table('import_batches')->where('user_id', auth()->id())->where('expires_at', '>', now())->latest('created_at')->limit(8)->get();

        return view('imports.index', ['columns' => ImportPlan::COLUMNS, 'history' => $history, 'year' => DB::table('academic_years')->where('active', 1)->value('name')]);
    }

    public function template(string $kind, Workbook $book)
    {
        $headers = ImportPlan::COLUMNS[$kind] ?? abort(404);

        return $book->export('templat-'.$kind, [ucfirst($kind) => [$headers, [], array_keys($headers)]]);
    }

    public function preview(Request $r, Workbook $book)
    {
        $data = $r->validate(['kind' => 'required|in:siswa,guru,pengawas,penugasan', 'mode' => 'required|in:create,update,upsert',
            'create_classes' => 'sometimes|accepted', 'file' => 'required|file|max:5120']);
        $year = DB::table('academic_years')->where('active', 1)->whereNull('archived_at')->value('id');
        if ($data['kind'] === 'siswa' && ! $year) {
            throw ValidationException::withMessages(['kind' => 'Aktifkan tahun ajaran sebelum mengimpor siswa.']);
        }
        $rows = $book->read($r->file('file'), ImportPlan::COLUMNS[$data['kind']]);
        $batch = (object) [
            'id' => (string) Str::uuid(), 'user_id' => auth()->id(), 'kind' => $data['kind'], 'mode' => $data['mode'],
            'academic_year_id' => $data['kind'] === 'siswa' ? $year : null,
            'create_classes' => $data['kind'] === 'siswa' && $r->boolean('create_classes'),
            'total' => count($rows), 'expires_at' => now()->addHours(2), 'created_at' => now(),
        ];
        $plan = new ImportPlan($batch, $rows);
        DB::transaction(function () use ($batch, $rows, $plan) {
            DB::table('import_batches')->insert((array) $batch);
            foreach (array_chunk($rows, 100, true) as $chunk) {
                $records = [];
                foreach ($chunk as $line => $row) {
                    $error = null;
                    $expected = null;
                    try {
                        $expected = $plan->inspect($row);
                    } catch (ValidationException $exception) {
                        $error = collect($exception->errors())->flatten()->first();
                    }
                    $records[] = ['batch_id' => $batch->id, 'line' => $line, 'payload' => Crypt::encryptString(json_encode([$row, $expected], JSON_THROW_ON_ERROR)),
                        'error' => $error, 'operation' => $expected['operation'] ?? null];
                }
                DB::table('import_rows')->insert($records);
            }
            Audit::record('impor.pratinjau', $batch->id, ['count' => $batch->total, 'mode' => $batch->mode, 'kind' => $batch->kind]);
        });

        return redirect()->route('imports.show', $batch->id);
    }

    private function batch(string $id, bool $lock = false): object
    {
        return DB::table('import_batches')->where(['id' => $id, 'user_id' => auth()->id()])->where('expires_at', '>', now())
            ->when($lock, fn ($q) => $q->lockForUpdate())->first() ?? abort(404);
    }

    public function show(string $batch)
    {
        $batch = $this->batch($batch);
        $query = DB::table('import_rows')->where('batch_id', $batch->id);
        $errors = (clone $query)->whereNotNull('error')->count();
        $records = $query->orderBy('line')->paginate(40);
        $records->through(function ($record) {
            [$record->values] = json_decode(Crypt::decryptString($record->payload), true, flags: JSON_THROW_ON_ERROR);

            return $record;
        });

        return view('imports.show', ['batch' => $batch, 'errors' => $errors, 'records' => $records, 'headers' => ImportPlan::COLUMNS[$batch->kind]]);
    }

    public function apply(Request $r, string $batch)
    {
        $data = $r->validate(['confirm' => 'accepted', 'offset' => 'required|integer|min:0']);

        return DB::transaction(function () use ($batch, $data) {
            $job = $this->batch($batch, true);
            abort_if((int) $data['offset'] !== $job->processed || $job->total === $job->processed, 409, 'Batch ini sudah diproses. Periksa laporan terbaru.');
            if ($job->academic_year_id && ! DB::table('academic_years')->where(['id' => $job->academic_year_id, 'active' => 1])->sharedLock()->first()) {
                abort(409, 'Tahun ajaran aktif berubah.');
            }
            $records = DB::table('import_rows')->where('batch_id', $job->id)->orderBy('line')->offset($job->processed)->limit(25)->get();
            $rows = $records->map(fn ($item) => json_decode(Crypt::decryptString($item->payload), true, flags: JSON_THROW_ON_ERROR));
            $plan = new ImportPlan($job, $rows->pluck(0)->all(), true);
            $cards = [];
            foreach ($records as $i => $record) {
                $job->processed++;
                if ($record->error) {
                    continue;
                }
                try {
                    $card = DB::transaction(fn () => $plan->save(...$rows[$i]));
                    if ($card) {
                        $cards[] = $card;
                    }
                    $job->succeeded++;
                } catch (ValidationException|UniqueConstraintViolationException $e) {
                    $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : 'Data ganda saat diproses. Periksa kembali berkas.';
                    DB::table('import_rows')->where('id', $record->id)->update(['error' => $message]);
                }
            }
            DB::table('import_batches')->where('id', $job->id)->update(['processed' => $job->processed, 'succeeded' => $job->succeeded]);
            Audit::record('impor.proses', $job->id, ['count' => $records->count(), 'kind' => $job->kind]);
            if ($cards) {
                Audit::record('akun.kartu_awal', $job->id, ['count' => count($cards)]);
            }

            return response()->json(['processed' => $job->processed, 'succeeded' => $job->succeeded, 'total' => $job->total,
                'cards' => view('accounts.card-list', compact('cards'))->render()]);
        }, 3);
    }

    public function errors(string $batch, Workbook $book)
    {
        $job = $this->batch($batch);
        $rows = DB::table('import_rows')->where('batch_id', $job->id)->whereNotNull('error')->orderBy('line')->cursor()->map(function ($row) {
            [$data] = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);

            return [$row->line, ...array_values($data), $row->error];
        });
        Audit::record('impor.ekspor_kesalahan', $job->id);

        return $book->export('kesalahan-'.$job->kind,['Kesalahan' => [['Baris', ...ImportPlan::COLUMNS[$job->kind], 'Kesalahan'], $rows]],'Laporan kesalahan impor');
    }
}
