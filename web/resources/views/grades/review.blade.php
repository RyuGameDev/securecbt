<x-layout :title="$student->name.' · '.$student->nis" :parent="$exam->title" :parent-url="route('grades.show',$exam->id)" :subtitle="'Percobaan '.$attempt->sequence.' · '.\App\Models\ExamAttempt::GRADES[$attempt->grade_status]">
<x-stats :items="['Poin objektif'=>[(float)$attempt->objective_points,'check-circle'],'Poin esai'=>[$attempt->grade_status==='pending'?'—':(float)$attempt->essay_points,'pen'],'Nilai akhir'=>[$attempt->score??'—','award']]"/>
@foreach($items as $item)
<section class="sheet mb-4">
    <div class="sheet-heading"><h2>Soal {{ $item->position }} · {{ \App\Services\Questions\QuestionBank::TYPES[$item->kind] }}</h2>
        <span class="tag {{ $item->points===null?'warn':'quiet' }}">{{ $item->points===null?'Menunggu koreksi':(float)$item->points.' / '.(float)$item->weight.' poin' }}</span>
    </div>
    <div class="sheet-body">
        <div class="rich-content mb-3" data-math>{!! $item->body !!}</div>
        @if($item->prompts)@foreach($item->prompts as $p)<div class="rich-content" data-math>{{ $loop->iteration }}. {!! $p['html'] !!}</div>@endforeach @endif
        @if($item->options)<details class="mb-3"><summary>Pilihan dalam urutan bank soal</summary>
            @foreach($item->options as $option)<div class="rich-content" data-math>{{ chr($loop->index+65) }}. {!! $option['html'] !!}</div>@endforeach
        </details>@endif
        <h3>Jawaban siswa</h3><div class="bg-light p-3 border rounded preserve-lines">{{ $item->display }}</div>
        @if($item->kind==='essay')
            <h3 class="mt-3">Rubrik penilaian</h3><p class="preserve-lines">{{ $item->rubric }}</p>
            <form method="post" action="{{ route('grades.score',[$exam,$attempt->id]) }}" class="row g-3">@csrf
                <input type="hidden" name="item" value="{{ $item->id }}"><input type="hidden" name="revision" value="{{ $attempt->grade_revision }}">
                <div class="col-md-3"><label for="score{{ $item->id }}" class="form-label">Poin dari {{ (float)$item->weight }}</label>
                <input id="score{{ $item->id }}" class="form-control" name="score" type="number" min="0" max="{{ $item->weight }}" step="0.0001" value="{{ $item->points }}" required></div>
                <div class="col-md-9"><label for="reason{{ $item->id }}" class="form-label">Alasan penilaian atau revisi</label><input class="form-control" id="reason{{ $item->id }}" name="reason" minlength="5" maxlength="500" required></div>
                <div class="col-12"><label for="feedback{{ $item->id }}" class="form-label">Umpan balik untuk siswa</label><textarea class="form-control" id="feedback{{ $item->id }}" name="feedback" rows="2">{{ $item->feedback }}</textarea></div>
                <div class="col-12"><button class="btn btn-primary">Simpan nilai esai</button></div>
            </form>
        @else<p class="mt-3 mb-0">Kunci jawaban · <strong>{{ $item->correct }}</strong></p>@endif
    </div>
</section>
@endforeach
<section class="sheet sheet-body mb-4"><h2>Hitung ulang nilai objektif</h2>
    <p>Gunakan versi soal yang diterima peserta. Nilai esai dipertahankan dan hasil perlu dipublikasikan ulang.</p>
    <form class="actions" method="post" action="{{ route('grades.regrade',[$exam,$attempt->id]) }}" data-confirm="Hitung ulang dan tahan publikasi untuk percobaan ini?">@csrf
        <input type="hidden" name="revision" value="{{ $attempt->grade_revision }}">
        <label for="regrade" class="form-label mb-0">Alasan</label><input type="text" class="form-control w-auto flex-grow-1" id="regrade" name="reason" minlength="5" maxlength="500" required>
        <button class="btn btn-light">Hitung ulang</button>
    </form>
</section>
<section class="sheet"><div class="sheet-heading"><h2>Riwayat perubahan</h2></div>
    <div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Guru</th><th>Tindakan</th><th>Poin lama → baru</th><th>Nilai lama → baru</th><th>Alasan</th></tr></thead>
    <tbody>@forelse($changes as $change)<tr><td>{{ $change->created_at }}</td><td>{{ $change->name }}</td><td>{{ ucfirst($change->action) }}</td><td>{{ $change->before_points??'—' }} → {{ $change->after_points??'—' }}</td><td>{{ $change->before_score??'—' }} → {{ $change->after_score??'—' }}</td><td>{{ $change->reason }}</td></tr>
    @empty<x-empty cols="6" message="Belum ada perubahan manual."/>@endforelse</tbody></table></div>
</section>
</x-layout>
