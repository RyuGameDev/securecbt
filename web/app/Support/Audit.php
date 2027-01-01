<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function record(string $action, string|int|null $target = null, array $context = []): void
    {
        $context = Arr::only($context, ['count', 'reason', 'from', 'to', 'mode', 'format', 'kind', 'status', 'version', 'minutes', 'role', 'generation', 'client', 'classroom', 'exam', 'score', 'action', 'grace']);
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(), 'action' => $action, 'target' => $target,
            'context' => $context ? json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
        ]);
    }
}
