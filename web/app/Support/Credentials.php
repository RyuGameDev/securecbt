<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Credentials
{
    public static function fresh(): string
    {
        // Satu-satunya salinan terbaca dikirim langsung pada respons pembuatan atau reset.
        return Str::password(16, letters: true, numbers: true, symbols: false, spaces: false);
    }

    public static function card(User $user, ?string $initial = null): array
    {
        $class = DB::table('student_enrollments as e')->join('classrooms as c', 'e.classroom_id', '=', 'c.id')
            ->where(['e.user_id' => $user->id, 'e.current' => 1])->value('c.code');

        return [
            'name' => $user->name, 'username' => $user->username, 'number' => $user->nis ?? $user->teacher_code ?? $user->proctor_code,
            'classroom' => $class, 'initial' => $initial,
        ];
    }
}
