<?php

namespace App\Services\Imports;

use App\Models\User;
use App\Support\Academics;
use App\Support\Audit;
use App\Support\Credentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ImportPlan
{
    public const COLUMNS = [
        'siswa' => ['nis', 'nisn', 'nama_lengkap', 'tingkat', 'kelas', 'status'],
        'guru' => ['kode_guru', 'nip_opsional', 'nama_lengkap', 'username', 'email_opsional'],
        'pengawas' => ['kode_pengawas', 'nama_lengkap', 'username', 'email_opsional'],
        'penugasan' => ['kode_guru', 'kode_mapel', 'kode_kelas', 'tahun_ajaran', 'semester'],
    ];

    private array $matches = [];

    private array $classes = [];

    private array $levels = [];

    private array $seen = [];

    private array $subjects = [];

    private array $semesters = [];

    private array $assignments = [];

    public function __construct(private readonly object $batch, array $rows, bool $locking = false)
    {
        $this->classes = Academics::classes(false)->get()->keyBy(fn ($c) => $c->academic_year_id.'|'.strtoupper($c->code))->all();
        $this->levels = DB::table('grade_levels')->whereNull('archived_at')->pluck('id', 'name')->all();
        $ids = [];
        foreach ($rows as $row) {
            foreach ($this->identifiers($row) as $field => $value) {
                if ($value !== '') {
                    $ids[$field][] = $value;
                }
            }
        }
        if ($ids) {
            $people = DB::table('users as u')->where(function ($q) use ($ids) {
                foreach ($ids as $field => $values) {
                    $q->orWhereIn('u.'.$field, array_unique($values));
                }
            })->select('u.id', 'u.username', 'u.nis', 'u.nisn', 'u.teacher_code', 'u.proctor_code', 'u.nip', 'u.email', 'u.status', 'u.auth_version')
                ->selectSub(DB::table('role_user')->whereColumn('user_id', 'u.id')->selectRaw('GROUP_CONCAT(role)'), 'roles')
                ->orderBy('u.id')->when($locking, fn ($q) => $q->lockForUpdate())->get();
            foreach ($people as $person) {
                foreach (array_keys($ids) as $key) {
                    if ($person->$key !== null) {
                        $this->matches[$key][strtolower($person->$key)] = $person;
                    }
                }
            }
        }
        if ($batch->kind === 'penugasan') {
            $this->subjects = DB::table('subjects')->whereNull('archived_at')->pluck('id', 'code')->all();
            $this->semesters = DB::table('semesters as s')->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
                ->whereNull('s.archived_at')->whereNull('y.archived_at')->get(['s.id', 's.name', 's.academic_year_id', 'y.name as year'])
                ->keyBy(fn ($s) => $s->year.'|'.strtolower($s->name))->all();
            $this->assignments = DB::table('teaching_assignments')->get()->keyBy(fn ($t) => implode('|', [$t->user_id, $t->subject_id, $t->classroom_id, $t->semester_id]))->all();
        }
    }

    private function identifiers(array $row): array
    {
        return match ($this->batch->kind) {
            'siswa' => ['nis' => $row['nis'], 'nisn' => $row['nisn'], 'username' => $row['nis']],
            'guru' => ['teacher_code' => $row['kode_guru'], 'nip' => $row['nip_opsional'], 'username' => $row['username'], 'email' => $row['email_opsional']],
            'pengawas' => ['proctor_code' => $row['kode_pengawas'], 'username' => $row['username'], 'email' => $row['email_opsional']],
            'penugasan' => ['teacher_code' => $row['kode_guru']],
        };
    }

    public function inspect(array $row): array
    {
        $rules = [
            'nis' => ['required', 'regex:/^[0-9]{2,32}$/D'], 'nisn' => 'nullable|digits:10',
            'nama_lengkap' => 'required|string|max:150', 'tingkat' => 'required|in:X,XI,XII',
            'kelas' => ['required', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,31}$/D'],
            'status' => 'required|in:aktif,nonaktif,lulus,mutasi',
            'username' => ['required', 'regex:/^[a-zA-Z0-9._-]{2,64}$/D'],
            'nip_opsional' => ['nullable', 'regex:/^[0-9]{4,32}$/D'], 'email_opsional' => 'nullable|email|max:190',
            'kode_guru' => 'required|alpha_dash:ascii|max:32', 'kode_pengawas' => 'required|alpha_dash:ascii|max:32',
            'kode_kelas' => 'required|string|max:32', 'kode_mapel' => 'required|string|max:32',
            'semester' => 'required|in:Ganjil,Genap', 'tahun_ajaran' => ['required', 'regex:~^20\d\d/20\d\d$~D'],
        ];
        $validator = Validator::make($row, array_intersect_key($rules, $row));
        if ($validator->fails()) {
            $this->invalid($validator->errors()->first());
        }
        if ($this->batch->kind === 'penugasan') {
            return $this->assignment($row);
        }

        $ids = $this->identifiers($row);
        $primary = array_key_first($ids);
        $person = $this->matches[$primary][strtolower($ids[$primary])] ?? null;
        if ($person) {
            $roles = explode(',', (string) $person->roles);
            if (! in_array($this->batch->kind, $roles, true) || in_array('developer', $roles, true)) {
                $this->invalid('Peran akun tidak sesuai jenis impor.');
            }
        }
        $this->checkMode($person);
        $keys = [];
        foreach ($ids as $field => $value) {
            if ($value === '') {
                continue;
            }
            $key = strtolower($value);
            $other = $this->matches[$field][$key] ?? null;
            if ($other && $other->id !== $person?->id) {
                $this->invalid('Identitas '.$field.' sudah digunakan akun lain.');
            }
            if (isset($this->seen[$field][$key])) {
                $this->invalid('Duplikasi '.$field.' di dalam berkas.');
            }
            $keys[$field] = $key;
        }
        $classId = null;
        $operation = $person ? 'ubah' : 'buat';
        if ($this->batch->kind === 'siswa') {
            $code = strtoupper($row['kelas']);
            $class = $this->classes[$this->batch->academic_year_id.'|'.$code] ?? null;
            if (! isset($this->levels[$row['tingkat']])) {
                $this->invalid('Tingkat tidak tersedia.');
            }
            if (! $class && ! $this->batch->create_classes) {
                $this->invalid('Kelas belum tersedia pada tahun aktif.');
            }
            if ($class && ($class->archived_at || $class->level !== $row['tingkat'])) {
                $this->invalid('Tingkat tidak sesuai atau kelas telah diarsipkan.');
            }
            if (! $class && ($this->seen['class'][$code] ?? $row['tingkat']) !== $row['tingkat']) {
                $this->invalid('Kode kelas dipakai untuk dua tingkat.');
            }
            $this->seen['class'][$code] = $row['tingkat'];
            $classId = $class?->id;
            if (! $class) {
                $operation .= '+kelas';
            }
        }
        foreach ($keys as $field => $key) {
            $this->seen[$field][$key] = true;
        }

        return ['target' => $person?->id, 'revision' => $person?->auth_version, 'class_id' => $classId, 'operation' => $operation];
    }

    private function assignment(array $row): array
    {
        $teacher = $this->matches['teacher_code'][strtolower($row['kode_guru'])] ?? null;
        $subject = $this->subjects[strtoupper($row['kode_mapel'])] ?? null;
        $semester = $this->semesters[$row['tahun_ajaran'].'|'.strtolower($row['semester'])] ?? null;
        $class = $semester ? ($this->classes[$semester->academic_year_id.'|'.strtoupper($row['kode_kelas'])] ?? null) : null;
        if (! $teacher || $teacher->status !== 'aktif' || ! in_array('guru', explode(',', $teacher->roles))) {
            $this->invalid('Guru tidak tersedia.');
        }
        if (! $subject || ! $semester || ! $class || $class->archived_at || ! isset($this->levels[$class->level])) {
            $this->invalid('Periksa mata pelajaran, kelas, tahun ajaran, dan semester.');
        }
        $data = ['user_id' => $teacher->id, 'subject_id' => $subject, 'classroom_id' => $class->id, 'semester_id' => $semester->id];
        $key = implode('|', $data);
        $existing = $this->assignments[$key] ?? null;
        $this->checkMode($existing);
        if (isset($this->seen['assign'][$key])) {
            $this->invalid('Penugasan ganda di dalam berkas.');
        }
        $this->seen['assign'][$key] = true;

        return ['target' => $existing?->id, 'revision' => $existing?->archived_at, 'values' => $data, 'operation' => $existing ? 'aktifkan' : 'buat'];
    }

    public function save(array $row, array $expected): ?array
    {
        $plan = $this->inspect($row);
        if ($plan['target'] !== $expected['target'] || $plan['revision'] !== $expected['revision'] ||
            ($plan['values'] ?? null) !== ($expected['values'] ?? null) ||
            (isset($expected['class_id']) && $plan['class_id'] !== $expected['class_id'])) {
            $this->invalid('Data berubah setelah pratinjau. Unggah ulang untuk memeriksa perubahan.');
        }
        if ($this->batch->kind === 'penugasan') {
            if ($plan['target']) {
                DB::table('teaching_assignments')->where('id', $plan['target'])->update(['archived_at' => null]);
            } else {
                DB::table('teaching_assignments')->insert($plan['values']);
            }

            return null;
        }
        $data = array_map(fn ($v) => $v === '' ? null : $v, $this->identifiers($row));
        $data['name'] = $row['nama_lengkap'];
        $data['username'] = strtolower($data['username']);
        if (isset($row['status'])) {
            $data['status'] = $row['status'];
        }
        $initial = null;
        if ($plan['target']) {
            $user = User::findOrFail($plan['target']);
            $user->update($data);
            $user->revokeSessions();
        } else {
            $initial = Credentials::fresh();
            $user = User::create($data + ['password' => $initial]);
            $user->setRoles([$this->batch->kind]);
        }
        if ($this->batch->kind === 'siswa') {
            $classId = $plan['class_id'];
            if (! $classId) {
                $code = strtoupper($row['kelas']);
                $classId = DB::table('classrooms')->insertGetId([
                    'code' => $code, 'academic_year_id' => $this->batch->academic_year_id, 'grade_level_id' => $this->levels[$row['tingkat']],
                ]);
                $this->classes[$this->batch->academic_year_id.'|'.$code] = (object) ['id' => $classId, 'level' => $row['tingkat'], 'archived_at' => null];
                Audit::record('kelas.impor', $classId);
            }
            Academics::enroll($user, in_array($row['status'], ['mutasi', 'lulus']) ? null : $classId);
        }
        Audit::record('impor.'.$plan['operation'], $user->id, ['kind' => $this->batch->kind]);

        return $initial ? ['name' => $user->name, 'username' => $user->username, 'number' => $user->nis ?? $user->teacher_code ?? $user->proctor_code,
            'classroom' => $row['kelas'] ?? null, 'initial' => $initial] : null;
    }

    private function checkMode(?object $existing): void
    {
        if ($existing && $this->batch->mode === 'create') {
            $this->invalid('Data sudah ada. Mode hanya membuat data baru.');
        }
        if (! $existing && $this->batch->mode === 'update') {
            $this->invalid('Data tidak ditemukan untuk diperbarui.');
        }
    }

    private function invalid(string $error): never
    {
        throw ValidationException::withMessages(['row' => $error]);
    }
}
