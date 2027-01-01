<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ActiveUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user->status !== 'aktif' || $request->session()->get('auth_version') !== $user->auth_version || ! $user->roles()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(401, 'Sesi telah berakhir. Silakan masuk kembali.');
        }
        if ($user->must_change && ! $request->routeIs('profile', 'password.update', 'logout')) {
            if ($request->expectsJson()) {
                abort(403, 'Ganti kata sandi awal terlebih dahulu.');
            }

            return redirect()->route('profile')->with('notice', 'Ganti kata sandi awal sebelum menggunakan aplikasi.');
        }

        return $next($request);
    }
}
