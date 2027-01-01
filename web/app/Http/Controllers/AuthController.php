<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(Request $request)
    {
        $input = $request->validate(['username' => ['required', 'string', 'max:64'], 'password' => ['required', 'string', 'max:128']]);
        if (! Auth::attempt($input + ['status' => 'aktif'])) {
            throw ValidationException::withMessages(['username' => 'Nama pengguna atau kata sandi tidak sesuai, atau akun belum aktif.']);
        }
        $request->session()->regenerate();
        $user = $request->user();
        $request->session()->put('auth_version', $user->auth_version);
        $user->forceFill(['last_login_at' => now()])->save();
        if ($user->has('developer')) {
            Audit::record('administrator.masuk', $user->id);
        }

        return redirect()->route($user->must_change ? 'profile' : 'dashboard');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'string', 'confirmed', 'min:12', 'max:72', 'different:current_password',
                static function ($attribute, $value, $fail) {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('Kata sandi maksimal 72 bita.');
                    }
                }],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($user, $data) {
            $user->update(['password' => Hash::make($data['password']), 'must_change' => false]);
            $user->revokeSessions();
            Audit::record('akun.sandi_diubah', $user->id);
        });
        $request->session()->regenerate(true);
        $request->session()->put('auth_version', $user->auth_version);

        return redirect()->route('dashboard')->with('success', 'Kata sandi telah diperbarui.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
