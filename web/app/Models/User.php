<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

#[Fillable(['username', 'name', 'email', 'nis', 'nisn', 'teacher_code', 'proctor_code', 'nip', 'password', 'status', 'must_change'])]
#[Hidden(['password', 'remember_token', 'auth_version'])]
class User extends Authenticatable
{
    use HasFactory;

    public const ROLES = ['developer', 'guru', 'pengawas', 'siswa'];

    private ?array $granted = null;

    protected function casts(): array
    {
        return ['password' => 'hashed', 'must_change' => 'boolean', 'last_login_at' => 'datetime'];
    }

    public function roles(): array
    {
        return $this->granted ??= DB::table('role_user')->where('user_id', $this->id)->pluck('role')->all();
    }

    public function has(string ...$roles): bool
    {
        return $this->status === 'aktif' && count(array_intersect($roles, $this->roles())) > 0;
    }

    public function setRoles(array $roles): void
    {
        if (! $roles || array_diff($roles, self::ROLES) || (in_array('siswa', $roles) && count($roles) > 1)) {
            throw new \InvalidArgumentException('Kombinasi peran tidak valid.');
        }
        DB::transaction(function () use ($roles) {
            DB::table('role_user')->where('user_id', $this->id)->delete();
            DB::table('role_user')->insert(array_map(fn ($role) => ['user_id' => $this->id, 'role' => $role], array_unique($roles)));
        });
        $this->granted = null;
    }

    public static function label(string $role): string
    {
        return $role === 'developer' ? config('school.admin_label') : ucfirst($role);
    }

    public function revokeSessions(): void
    {
        $this->increment('auth_version');
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }
}
