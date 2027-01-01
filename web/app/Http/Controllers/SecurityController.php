<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Services\Exams\SecurityFloor;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SecurityController extends Controller
{
    public function index(SecurityFloor $floor)
    {
        return view('admin.security', ['minimum' => $floor->minimum(), 'rules' => $floor->rules(), 'options' => $floor->available()]);
    }

    public function save(Request $request, SecurityFloor $floor)
    {
        $data = $request->validate([
            'minimum_mode' => ['required', Rule::in(array_keys($floor->available()))],
            'grace' => 'required|integer|min:2|max:120', 'repeat' => 'required|integer|min:0|max:10',
        ]);
        DB::transaction(function () use ($floor, $data) {
            $minimum = $data['minimum_mode'];
            $disallowed = array_keys(array_filter(SecurityFloor::LEVELS, fn ($i) => $i < SecurityFloor::LEVELS[$minimum]));
            if (Exam::whereIn('mode', $disallowed)->where('state', 'scheduled')
                ->where(fn ($q) => $q->where('ends_at', '>', now())->orWhereExists(fn ($s) => $s->from('exam_attempts')->whereColumn('exam_id', 'exams.id')->where('active', 1)))->exists()) {
                throw ValidationException::withMessages(['minimum_mode' => 'Masih ada ujian terjadwal dengan mode lebih rendah. Selesaikan atau tutup sesi tersebut terlebih dahulu.']);
            }
            $previous = $floor->minimum();
            foreach ($data as $key => $value) {
                DB::table('system_settings')->updateOrInsert(['name' => $key], ['value' => (string) $value, 'updated_at' => now()]);
            }
            Audit::record('kebijakan.ubah', null, ['from' => $previous, 'to' => $minimum, 'count' => (int) $data['repeat'], 'grace' => (int) $data['grace']]);
        });

        return back()->with('notice','Kebijakan disimpan. Aturan pemantauan berlaku untuk percobaan baru.');
    }
}
