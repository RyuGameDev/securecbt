<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Batasi rute rutin per akun dan operasi, termasuk bila ratusan siswa berbagi alamat IP. */
final class LimitAttemptTraffic
{
    public const LIMITS = [
        'attempt.question' => 120,
        'attempt.save' => 150,
        'attempt.heartbeat' => 50,
        'attempt.media' => 240,
        'attempt.submit' => 10,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $operation = $request->route()->getName();
        abort_unless($user?->has('siswa') && isset(self::LIMITS[$operation]), 403);
        $limit = self::LIMITS[$operation];
        $now = now()->getTimestamp();

        // InnoDB mengurutkan kenaikan pada kunci primer tanpa transaksi cache bertingkat.
        // Baca dari koneksi tulis agar balasan tidak tertinggal dari kenaikan yang baru terjadi.
        DB::statement('INSERT INTO attempt_request_limits (user_id,operation,hits,expires_at) VALUES (?,?,1,?)
            ON DUPLICATE KEY UPDATE hits=IF(expires_at<=?,1,LEAST(hits+1,?)),
            expires_at=IF(expires_at<=?,?,expires_at)',
            [$user->id, $operation, $now + 60, $now, $limit + 1, $now, $now + 60]);
        $row = DB::table('attempt_request_limits')->useWritePdo()->where(['user_id' => $user->id, 'operation' => $operation])->first();
        if (! $row || $row->hits > $limit) {
            return response()->json(['message' => 'Permintaan terlalu sering. Tunggu sebentar sebelum mencoba lagi.'], 429, [
                'Retry-After' => (string) max(1, ($row?->expires_at ?? ($now + 1)) - $now), 'X-RateLimit-Limit' => $limit, 'X-RateLimit-Remaining' => '0',
            ]);
        }
        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) ($limit - $row->hits));

        return $response;
    }
}
