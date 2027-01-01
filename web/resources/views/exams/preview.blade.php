<x-layout title="Pratinjau siswa" parent="Ujian" :parent-url="route('exams.show',$exam)" :subtitle="$exam->title">
<x-slot:actions><a class="btn btn-light" href="{{ route('exams.preview',[$exam,'redraw'=>1]) }}">Acak ulang pratinjau</a><a class="btn btn-primary" href="{{ route('exams.show',$exam) }}">Kembali ke ujian</a></x-slot:actions>
<p class="alert alert-info">Pratinjau guru tidak membuat percobaan dan tidak menyimpan nilai.</p>
<div class="row g-4">
    <section class="col-lg-9">
        <div class="sheet"><div class="sheet-heading"><h2>Soal {{ $position }} dari {{ $exam->question_count }}</h2><span>{{ (float)$row['weight'] }} poin</span></div>
            <div class="sheet-body">
                <div class="rich-content question-body mb-4" data-math>{!! $version->body !!}</div>
                @if($version->kind==='matching')
                    @foreach($version->prompts as $p)<div class="rich-content" data-math>{!! $p['html'] !!}</div>
                    <select class="form-select mb-3" aria-label="Pasangan {{ $loop->iteration }}"><option value="">Pilih pasangan</option>@foreach($ordered as $o)<option>{{ chr($loop->index+65) }} · {{ strip_tags($o['html']) }}</option>@endforeach</select>@endforeach
                    @foreach($ordered as $o)<div class="rich-content" data-math>{{ chr($loop->index+65) }}. {!! $o['html'] !!}</div>@endforeach
                @elseif(count($ordered))
                @foreach($ordered as $opt)<label class="exam-option"><input class="form-check-input" type="{{ $version->kind==='multiple'?'checkbox':'radio' }}" name="pilihan" value="{{ $opt['id'] }}"><span class="fw-semibold">{{ chr(65+$loop->index) }}.</span><span class="rich-content" data-math>{!! $opt['html'] !!}</span></label>@endforeach
                @elseif($version->kind==='essay')<textarea aria-label="Jawaban esai" rows="7" class="form-control"></textarea>
                @else<input aria-label="Jawaban" class="form-control" type="text">@endif
            </div>
        </div>
    </section>
    <aside class="col-lg-3">
        <div class="sheet sheet-body"><h2>Navigasi soal</h2><div class="exam-numbers">@for($i=1;$i<=$exam->question_count;$i++)<a href="{{ route('exams.preview',[$exam,'position'=>$i]) }}" class="btn {{ $position===$i?'btn-primary':'btn-light' }}">{{ $i }}</a>@endfor</div></div>
    </aside>
</div></x-layout>
