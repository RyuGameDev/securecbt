<?php

namespace App\Http\Controllers;

use App\Support\Academics;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicController extends Controller
{
    private const TABLES = [
        'tahun' => 'academic_years', 'semester' => 'semesters', 'tingkat' => 'grade_levels',
        'kelas' => 'classrooms', 'mapel' => 'subjects', 'ruang' => 'exam_rooms', 'penugasan' => 'teaching_assignments',
    ];

    private const LABELS = [
        'tahun' => 'Tahun ajaran', 'semester' => 'Semester', 'tingkat' => 'Tingkat',
        'kelas' => 'Kelas', 'mapel' => 'Mata pelajaran', 'ruang' => 'Ruang ujian', 'penugasan' => 'Penugasan',
    ];

    public function teacher(Request $request)
    {
        return view('academic.teacher', ['assignments' => Academics::assignments($request->user()->id)->orderBy('c.code')->get()]);
    }

    public function index(string $section = 'tahun')
    {
        abort_unless(isset(self::TABLES[$section]), 404);
        $table = self::TABLES[$section];
        $items = match ($section) {
            'kelas' => Academics::classes(false)->orderByDesc('y.name')->orderBy('c.code'),
            'penugasan' => Academics::assignments(null, false)->orderByDesc('t.id'),
            'semester' => DB::table('semesters as s')->join('academic_years as y', 's.academic_year_id', '=', 'y.id')
                ->select('s.*', 'y.name as year')->orderByDesc('y.name'),
            default => DB::table($table)->orderBy($section === 'tahun' ? 'name' : 'id', $section === 'tahun' ? 'desc' : 'asc'),
        };
        $options = [];
        if (in_array($section, ['semester', 'kelas'])) {
            $options['academic_year_id'] = ['Tahun ajaran', DB::table('academic_years')->whereNull('archived_at')->latest('name')->pluck('name', 'id')];
        }
        if ($section === 'semester') {
            $options['name'] = ['Semester', ['Ganjil' => 'Ganjil', 'Genap' => 'Genap']];
        }
        if ($section === 'kelas') {
            $options['grade_level_id'] = ['Tingkat', DB::table('grade_levels')->whereNull('archived_at')->pluck('name', 'id')];
        }
        if ($section === 'penugasan') {
            $options = [
                'user_id' => ['Guru', Academics::people('guru')->get()->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.$u->teacher_code])],
                'subject_id' => ['Mata pelajaran', DB::table('subjects')->whereNull('archived_at')->orderBy('name')->pluck('name', 'id')],
                'classroom_id' => ['Kelas', Academics::classes()->orderByDesc('y.name')->orderBy('c.code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->year])],
                'semester_id' => ['Semester', DB::table('semesters as s')->join('academic_years as y', 's.academic_year_id', '=', 'y.id')
                    ->whereNull('s.archived_at')->whereNull('y.archived_at')->orderByDesc('y.name')->get(['s.id', 's.name', 'y.name as year'])
                    ->mapWithKeys(fn ($s) => [$s->id => $s->name.' · '.$s->year])],
            ];
        }

        return view('academic.index', ['items' => $items->paginate(30), 'sections' => self::LABELS, 'section' => $section, 'options' => $options]);
    }

    public function store(Request $r, string $section)
    {
        $table = self::TABLES[$section] ?? abort(404);
        $code = ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][a-zA-Z0-9 ._-]*$/D'];
        $rules = match ($section) {
            'tahun' => ['name' => ['required', 'regex:~^20[0-9]{2}/20[0-9]{2}$~D']],
            'semester' => ['academic_year_id' => 'required|integer', 'name' => 'required|in:Ganjil,Genap'],
            'kelas' => ['academic_year_id' => 'required|integer', 'grade_level_id' => 'required|integer', 'code' => $code],
            'mapel','ruang' => ['code' => $code, 'name' => 'required|string|max:100'],
            'penugasan' => array_fill_keys(['user_id', 'subject_id', 'classroom_id', 'semester_id'], 'required|integer'),
            default => abort(404),
        };
        $data = $r->validate($rules);
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        if ($section === 'tahun' && (int) substr($data['name'], 0, 4) + 1 !== (int) substr($data['name'], -4)) {
            throw ValidationException::withMessages(['name' => 'Tahun ajaran harus berurutan, misalnya 2026/2027.']);
        }
        try {
            DB::transaction(function () use ($data, $section, $table) {
                foreach (['academic_year_id' => 'academic_years', 'grade_level_id' => 'grade_levels', 'subject_id' => 'subjects', 'semester_id' => 'semesters'] as $field => $source) {
                    if (isset($data[$field]) && ! DB::table($source)->where('id', $data[$field])->whereNull('archived_at')->exists()) {
                        throw ValidationException::withMessages([$field => 'Pilihan tidak tersedia atau sudah diarsipkan.']);
                    }
                }
                if ($section === 'penugasan') {
                    if (! Academics::people('guru')->where('u.id', $data['user_id'])->exists()) {
                        throw ValidationException::withMessages(['user_id' => 'Pilih guru yang aktif.']);
                    }
                    $class = Academics::classes()->where('c.id', $data['classroom_id'])->first();
                    if (! $class || ! DB::table('semesters')->where('id', $data['semester_id'])->where('academic_year_id', $class->academic_year_id)->exists()) {
                        throw ValidationException::withMessages(['semester_id' => 'Tahun ajaran kelas dan semester harus sama.']);
                    }
                }
                $id = DB::table($table)->insertGetId($data);
                Audit::record($section.'.dibuat', $id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data' => 'Data sudah ada. Periksa juga entri yang diarsipkan.']);
        }

        return back()->with('success', 'Data berhasil ditambahkan.');
    }

    public function change(Request $r, string $section, int $id)
    {
        $table = self::TABLES[$section] ?? abort(404);
        $action = $r->validate(['action' => 'required|in:arsip,pulihkan,aktifkan,ubah'])['action'];
        DB::transaction(function () use ($r, $section, $table, $id, $action) {
            $item = DB::table($table)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($action === 'aktifkan') {
                abort_unless($section === 'tahun' && ! $item->archived_at, 422);
                DB::table($table)->where('active', 1)->update(['active' => null]);
                $values = ['active' => 1];
            } elseif ($action === 'ubah') {
                abort_unless(in_array($section, ['mapel', 'ruang']), 422);
                $values = $r->validate(['name' => 'required|string|max:100']);
            } else {
                if ($section === 'tahun' && $item->active) {
                    throw ValidationException::withMessages(['action' => 'Aktifkan tahun ajaran pengganti terlebih dahulu.']);
                }
                $values = ['archived_at' => $action === 'arsip' ? now() : null];
            }
            DB::table($table)->where('id', $id)->update($values);
            Audit::record($section.'.'.$action,$id);
        }, 3);

        return back()->with('success','Data diperbarui. Riwayat tetap tersimpan.');
    }
}
