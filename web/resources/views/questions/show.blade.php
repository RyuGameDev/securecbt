<x-layout :title="'Pratinjau soal #'.$question->id" parent="Bank soal" :parent-url="route('questions.index')" :subtitle="$version->category['topic'].' · '.\App\Services\Questions\QuestionBank::TYPES[$version->kind].' · Versi '.$version->version">
<x-slot:actions>
    @can('update',$question)<a class="btn btn-primary" href="{{ route('questions.edit',$question) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Ubah soal</a>@endcan
    <form method="post" action="{{ route('questions.copy',$question) }}">@csrf<button class="btn btn-light"><i class="bi bi-copy" aria-hidden="true"></i>Duplikasi</button></form>
</x-slot:actions>
<div class="row g-4">
    <div class="col-xl-8">
        <section class="sheet sheet-body mb-4">
            <div class="rich-content mb-3" data-math>{!! $version->body !!}</div>
            @if($version->kind==='matching')
                @foreach($version->prompts as $idx=>$row)
                <div class="row g-3 border-top py-2"><div class="col-6 rich-content" data-math>{!! $row['html'] !!}</div><div class="col-6 rich-content" data-math>{!! $version->options[$idx]['html'] !!}</div></div>
                @endforeach
            @else
                @foreach($version->options as $option)
                <div class="d-flex gap-3 border-top py-3">
                    <span class="fw-semibold">{{ chr(65+$loop->index) }}.</span><div class="rich-content" data-math>{!! $option['html'] !!}</div>
                    @if(in_array($option['id'],$version->key_data['answers'],true))<span class="tag ok ms-auto align-self-start"><i class="bi bi-check2" aria-hidden="true"></i>Benar</span>@endif
                </div>
                @endforeach
            @endif
        </section>
        <section class="sheet sheet-body mb-4">
            <h2>Pedoman penilaian</h2>
            <p>Bobot {{ $version->weight }} poin · Penalti {{ $version->key_data['penalty'] }}% · {{ $version->key_data['partial']?'Kredit parsial':'Tanpa kredit parsial' }}</p>
            @if($version->kind==='numeric')<p>Nilai acuan {{ $version->key_data['number'] }} ± {{ $version->key_data['tolerance'] }}</p>@endif
            @if($version->kind==='short')<p>Jawaban yang diterima · {{ implode(' / ',$version->key_data['answers']) }}</p>@endif
            @if($version->kind==='essay')<div class="preserve-lines">{{ $version->key_data['rubric'] }}</div>@endif
            @if($version->explanation)<h3 class="mt-3">Pembahasan</h3><div class="rich-content" data-math>{!! $version->explanation !!}</div>@endif
        </section>
    </div>
    <div class="col-xl-4">
        <section class="sheet sheet-body mb-4">
            <h2>Riwayat versi</h2>
            @foreach($versions as $rev)
                <div class="py-2 border-top"><a href="{{ route('questions.show',[$question,'version'=>$rev->version]) }}">Versi {{ $rev->version }}</a> · {{ $rev->created_at }}</div>
            @endforeach
        </section>
        <section class="sheet sheet-body"><h2>Penggunaan di ujian saya</h2>
            @forelse($usage as $exam)<div class="py-2 border-top">{{ $exam->title }} · v{{ $exam->version }}<div class="small text-muted">{{ $exam->starts_at }}</div></div>
            @empty<p class="text-muted mb-0">Belum digunakan dalam ujian Anda.</p>@endforelse
        </section>
    </div>
</div>
</x-layout>
