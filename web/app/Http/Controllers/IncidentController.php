<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Exams\AttemptGateway;
use App\Services\Security\Incidents;
use App\Services\Security\Recovery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class IncidentController extends Controller
{
    public function event(Request $r, int $attempt, AttemptGateway $gateway, Incidents $incidents)
    {
        return $gateway->run($r, $attempt, 'event', function ($a) use ($r, $incidents, $gateway) {
            $v = $r->validate(['event_id' => 'required|uuid', 'type' => ['required', Rule::in([...Incidents::WEB, ...Incidents::NATIVE])],
                'duration_ms' => 'required_if:type,TAB_RETURN|nullable|integer|between:0,86400000']);
            $incidents->receive($a, $v['type'], $v['event_id'], $v['duration_ms'] ?? null);

            return response()->json($gateway->clock($a) + ['event_id' => $v['event_id']]);
        });
    }

    public function unlock(Request $r, int $attempt, AttemptGateway $gateway, Recovery $recovery)
    {
        return $gateway->run($r, $attempt, 'unlock', function ($a) use ($r, $recovery, $gateway) {
            $data = $r->validate(['code' => ['required', 'string', 'regex:/^[0-9]{8}$/D']]);
            $recovery->redeem($a, $data['code']);

            return response()->json($gateway->clock($a));
        });
    }

    public function transfer(Request $r, Exam $exam, Recovery $recovery)
    {
        $attempt = $recovery->transfer($r, $exam);

        return $r->expectsJson() ? response()->json(['url' => route('attempt.shell', $attempt->id), 'attempt' => $attempt->id, 'now' => now()->timestamp]) : redirect()->route('attempt.shell',$attempt->id);
    }
}
