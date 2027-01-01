<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Academics;
use App\Support\Audit;
use App\Support\Credentials;
use App\Support\Workbook;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    private function query(Request $r)
    {
        $filter = $r->validate(['role' => 'nullable|in:guru,siswa,pengawas,developer', 'q' => 'nullable|string|max:80', 'classroom' => 'nullable|integer', 'status' => 'nullable|in:aktif,nonaktif,lulus,mutasi']);

        return DB::table('users as u')->leftJoin('student_enrollments as e', fn ($j) => $j->on('e.user_id', '=', 'u.id')->where('e.current', 1))
            ->leftJoin('classrooms as c', 'c.id', '=', 'e.classroom_id')
            ->when($filter['role'] ?? null, fn ($q, $role) => $q->whereIn('u.id', DB::table('role_user')->select('user_id')->where('role', $role)))
            ->when($filter['classroom'] ?? null, fn ($q, $class) => $q->where('c.id', $class))
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('u.status', $status))
            ->when($filter['q'] ?? null, fn ($q, $text) => $q->where(fn ($w) => $w->where('u.name', 'like', "%$text%")->orWhere('u.username', 'like', "%$text%")->orWhere('u.nis', 'like', "%$text%")))
            ->select('u.id', 'u.name', 'u.username', 'u.teacher_code', 'u.proctor_code', 'u.nis', 'u.nisn', 'u.status', 'c.code as classroom')
            ->selectSub(DB::table('role_user')->whereColumn('user_id', 'u.id')->selectRaw("GROUP_CONCAT(role ORDER BY role SEPARATOR ',')"), 'roles')
            ->orderBy('c.code')->orderBy('u.name')->orderBy('u.id');
    }

    private function classes()
    {
        return Academics::classes()->orderByDesc('y.name')->orderBy('c.code')->get()->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->year]);
    }

    public function index(Request $request)
    {
        return view('accounts.index', ['people' => $this->query($request)->paginate(50)->withQueryString(), 'classes' => $this->classes()]);
    }

    public function export(Request $request, Workbook $workbook)
    {
        $query = $this->query($request);
        Audit::record('pengguna.ekspor', null, ['count' => $query->count(), 'format' => 'xlsx']);
        $rows = $query->lazy(200)->map(fn ($u) => [$u->nis, $u->nisn, $u->name, $u->username, $u->classroom, $u->teacher_code, $u->proctor_code, $u->roles, $u->status]);

        return $workbook->export('daftar-pengguna', ['Pengguna' => [['NIS', 'NISN', 'Nama lengkap', 'Nama pengguna', 'Kelas', 'Kode guru', 'Kode pengawas', 'Peran', 'Status'], $rows, [0, 1, 3, 5, 6]]], 'Daftar pengguna');
    }

    public function form(?int $id = null)
    {
        $user = $id ? User::findOrFail($id) : new User;
        abort_if($id && in_array('developer', $user->roles()), 403, 'Administrator dikelola melalui terminal.');
        $history = $id ? DB::table('student_enrollments as e')->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
            ->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')->where('e.user_id', $id)->orderByDesc('e.id')
            ->get(['e.*', 'c.code', 'y.name as year']) : collect();

        return view('accounts.form', ['account' => $user, 'classes' => $this->classes(), 'history' => $history]);
    }

    public function save(Request $r, ?int $id = null)
    {
        $roles = $r->validate(['roles' => 'required|array|min:1|max:2', 'roles.*' => 'required|distinct|in:guru,pengawas,siswa'])['roles'];
        $student = in_array('siswa', $roles, true);
        if ($student && count($roles) > 1) {
            throw ValidationException::withMessages(['roles' => 'Akun siswa harus terpisah dari staf.']);
        }
        if ($student) {
            $r->merge(['username' => $r->input('nis')]);
        }
        $data = $r->validate([
            'username' => ['required', 'string', 'regex:/^[a-zA-Z0-9._-]{2,64}$/D', Rule::unique('users')->ignore($id)],
            'name' => 'required|string|max:150',
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users')->ignore($id)],
            'nis' => [$student ? 'required' : 'nullable', 'regex:/^[0-9]{2,32}$/D', Rule::unique('users')->ignore($id)],
            'nisn' => ['nullable', 'digits:10', Rule::unique('users')->ignore($id)],
            'teacher_code' => [in_array('guru', $roles) ? 'required' : 'nullable', 'alpha_dash:ascii', 'max:32', Rule::unique('users')->ignore($id)],
            'proctor_code' => [in_array('pengawas', $roles) ? 'required' : 'nullable', 'alpha_dash:ascii', 'max:32', Rule::unique('users')->ignore($id)],
            'nip' => ['nullable', 'regex:/^[0-9]{4,32}$/D', Rule::unique('users')->ignore($id)],
            'status' => $student ? 'required|in:aktif,nonaktif,lulus,mutasi' : 'required|in:aktif,nonaktif',
            'classroom_id' => [$student && $r->status === 'aktif' ? 'required' : 'nullable', 'integer'],
        ]);

        return DB::transaction(function () use ($id, $data, $roles, $student) {
            $user = $id ? User::lockForUpdate()->findOrFail($id) : new User;
            if ($id) {
                abort_if(in_array('developer', $user->roles()), 403);
                if ($student !== in_array('siswa', $user->roles())) {
                    throw ValidationException::withMessages(['roles' => 'Identitas siswa tidak dapat dialihkan menjadi staf atau sebaliknya.']);
                }
            }
            $values = Arr::only($data, ['username', 'name', 'email', 'status']);
            $values['username'] = strtolower($values['username']);
            foreach (['nis' => 'siswa', 'nisn' => 'siswa', 'teacher_code' => 'guru', 'nip' => 'guru', 'proctor_code' => 'pengawas'] as $key => $role) {
                $values[$key] = in_array($role, $roles) ? ($data[$key] ?? null) : null;
            }
            $initial = $id ? null : Credentials::fresh();
            if (! $id) {
                $values['password'] = $initial;
            }
            $user->fill($values)->save();
            $user->setRoles($roles);
            if ($id) {
                $user->revokeSessions();
            }
            if ($student) {
                Academics::enroll($user, in_array($user->status, ['lulus', 'mutasi']) ? null : ($data['classroom_id'] ?? null));
            }
            Audit::record($id ? 'akun.diubah' : 'akun.dibuat', $user->id, ['status' => $user->status, 'role' => implode(',', $roles)]);
            if ($id) {
                return redirect()->route('accounts.index')->with('success', 'Perubahan akun disimpan.');
            }
            Audit::record('akun.kartu_awal', $user->id);

            return response()->view('accounts.cards', ['cards' => [Credentials::card($user, $initial)]]);
        });
    }

    public function bulk(Request $r)
    {
        $data = $r->validate([
            'action' => 'required|in:aktif,nonaktif,lulus,mutasi,pindah,reset,kartu',
            'ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer|distinct',
            'classroom_id' => 'nullable|required_if:action,pindah|integer',
            'current_password' => [$r->action === 'reset' ? 'required' : 'nullable', 'current_password'],
        ]);

        return DB::transaction(function () use ($data) {
            $action = $data['action'];
            $users = User::whereIn('id', $data['ids'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($users->count() === count($data['ids']), 404);
            $cards = [];
            foreach ($users as $user) {
                $roles = $user->roles();
                abort_if(in_array('developer', $roles), 403);
                $student = in_array('siswa', $roles);
                if (in_array($action, ['pindah', 'mutasi', 'lulus']) && ! $student) {
                    throw ValidationException::withMessages(['ids' => 'Pilih hanya akun siswa untuk tindakan ini.']);
                }
                if ($action === 'kartu' || $action === 'reset') {
                    $initial = null;
                    if ($action === 'reset') {
                        $initial = Credentials::fresh();
                        $user->update(['password' => $initial, 'must_change' => true]);
                        $user->revokeSessions();
                    }
                    $cards[] = Credentials::card($user, $initial);
                } elseif ($action === 'pindah') {
                    if ($user->status !== 'aktif') {
                        throw ValidationException::withMessages(['ids' => 'Perpindahan kelas memerlukan akun aktif.']);
                    }
                    Academics::enroll($user, $data['classroom_id']);
                } else {
                    if ($action === 'aktif' && $student && ! DB::table('student_enrollments')->where(['user_id' => $user->id, 'current' => 1])->exists()) {
                        throw ValidationException::withMessages(['ids' => 'Buka profil siswa untuk memilih kelas sebelum mengaktifkan akun ini.']);
                    }
                    $user->update(['status' => $action]);
                    $user->revokeSessions();
                    if (in_array($action, ['lulus', 'mutasi'])) {
                        Academics::enroll($user,null);
                    }
                }
                Audit::record('akun.'.$action,$user->id);
            }
            if ($cards) {
                return response()->view('accounts.cards',compact('cards'));
            }

            return back()->with('success',$users->count().' akun berhasil diperbarui.');
        }, 3);
    }
}
