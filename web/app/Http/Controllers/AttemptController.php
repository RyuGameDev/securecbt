<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Exams\AnswerStore;
use App\Services\Exams\AttemptGateway;
use App\Services\Exams\Finalizer;
use App\Services\Media\MediaStore;
use App\Services\Security\Incidents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AttemptController extends Controller
{
    public function __construct(private AttemptGateway $gateway, private AnswerStore $answers) {}

    public function shell(Request $r, int $attempt)
    {
        $result = $this->gateway->run($r, $attempt, 'shell', function ($a) use ($r) {
            $sebPage = $r->attributes->get('seb_page');
            if ($sebPage && $sebPage !== $r->fullUrl()) {
                return redirect()->to($sebPage);
            }
            $exam = Exam::findOrFail($a->exam_id);
            $number = DB::table('exam_participants')->where('id', $a->exam_participant_id)->value('number');

            return view('student.attempt', ['exam' => $exam, 'attempt' => $a, 'number' => $number]);
        });
        if ($result instanceof JsonResponse && $result->getStatusCode() === 410) {
            // Tetap pada URL yang diizinkan WebView walaupun respons submit pertama hilang.
            $data = $result->getData(true);

            return view('student.receipt', [
                'attempt' => $attempt, 'status' => $data['status'], 'receipt' => $data['receipt'], 'quit' => $data['quit'],
            ]);
        }

        return $result;
    }

    public function question(Request $r, int $attempt)
    {
        return $this->gateway->run($r, $attempt, 'question', function ($a) use ($r) {
            $v = $r->validate(['position' => 'nullable|integer|min:1', 'advance' => 'nullable|boolean', 'from' => 'nullable|integer|min:1']);
            $position = (int) ($v['position'] ?? $a->position);
            if ($a->policy['navigation'] === 'sequential' && $position !== $a->position) {
                abort_unless(! empty($v['advance']) && (int) ($v['from'] ?? 0) === $a->position && $position === $a->position + 1, 403, 'Mode berurutan tidak mengizinkan kembali atau melompati soal.');
                abort_if($position > $a->policy['question_count'], 404);
                $a->update(['position' => $position]);
            }
            $row = $this->answers->question($a, $position);
            if ($a->position !== $position) {
                $a->update(['position' => $position]);
            }

            return response()->json($this->gateway->clock($a) + ['question' => $this->answers->present($row), 'nav' => $this->answers->navigator($a)]);
        });
    }

    public function save(Request $r, int $attempt)
    {
        return $this->gateway->run($r, $attempt, 'save', function ($a) use ($r) {
            $input = $r->validate(['position' => 'required|integer|min:1', 'question_id' => 'required|integer',
                'flagged' => 'required|boolean', 'revision' => 'required|integer|min:0', 'request_id' => 'required|uuid', 'answer' => 'present|nullable']);

            return response()->json($this->gateway->clock($a) + $this->answers->save($a, $input));
        });
    }

    public function heartbeat(Request $r, int $attempt)
    {
        return $this->gateway->run($r, $attempt, 'heartbeat', function ($a) {
            if ($a->last_seen_at && $a->last_seen_at->lt(now()->subSeconds(max(30, 3 * $a->policy['heartbeat'])))) {
                app(Incidents::class)->record($a, 'HEARTBEAT_TIMEOUT');
            }
            if (! $a->last_seen_at || $a->last_seen_at->lte(now()->subSeconds(max(3, $a->policy['heartbeat'] - 2)))) {
                $a->update(['last_seen_at' => now()]);
            }

            return response()->json($this->gateway->clock($a));
        });
    }

    public function submit(Request $r, int $attempt, Finalizer $finalizer)
    {
        return $this->gateway->run($r, $attempt, 'submit', function ($a) use ($r, $finalizer) {
            $r->validate(['confirm' => 'accepted']);
            $finalizer->finish($a, false);

            return response()->json($this->gateway->clock($a) + ['receipt' => $a->submitted_at->toDateTimeString()]);
        });
    }

    public function media(Request $r, int $attempt, MediaStore $store)
    {
        $file = $this->gateway->run($r, $attempt, 'media', function ($a) use ($r) {
            $data = $r->validate(['id' => 'required|uuid', 'position' => 'required|integer']);
            $row = $this->answers->question($a, (int) $data['position'], true);
            $content = $this->answers->present($row);
            $html = implode('', [$content['body'], ...array_column($content['options'], 'html'), ...array_column($content['prompts'], 'html')]);
            abort_unless(str_contains($html, 'data-media="'.$data['id'].'"'), 404);

            return DB::table('media_files as f')->join('question_media as qm', 'qm.media_file_id', '=', 'f.id')
                ->where(['qm.question_version_id' => $row->question_version_id, 'f.id' => $data['id']])->first(['f.*']) ?? abort(404);
        });

        return $file instanceof \stdClass ? $store->response($file) : $file;
    }
}
