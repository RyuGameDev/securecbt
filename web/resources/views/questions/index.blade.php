@php
$states=['ready'=>'Siap','draft'=>'Draf','archived'=>'Diarsipkan'];
$available=$assignments->mapWithKeys(fn($a)=>[$a->id=>$a->subject.' · '.$a->classroom.' · '.$a->semester.' '.$a->year]);
@endphp
<x-layout title="Bank soal" subtitle="Kelola versi soal dan bahan ujian untuk kelas yang Anda ajar.">
    @if($assignments->isNotEmpty())
    <x-slot:actions>
        <a class="btn btn-light" href="{{ route('questions.exchange') }}"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>Impor dan ekspor</a>
        <a class="btn btn-primary" href="{{ route('questions.new') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Buat soal</a>
    </x-slot:actions>
    @endif
    <nav class="tabbar" aria-label="Koleksi soal">
        @foreach([''=>'Semua soal','mine'=>'Soal saya','shared'=>'Dibagikan kepada saya'] as $k=>$label)
        <a href="{{ route('questions.index',['scope'=>$k]) }}" @if((string)request('scope')===$k && request('state')!=='archived')aria-current="page"@endif>{{ $label }}</a>@endforeach
        <a href="{{ route('questions.index',['state'=>'archived']) }}" @if(request('state')==='archived')aria-current="page"@endif>Arsip</a>
    </nav>
    @if($assignments->isEmpty())<p class="alert alert-info">Hubungi administrator untuk menambahkan penugasan mengajar sebelum membuat soal.</p>@endif
    <section class="sheet">
        <form class="sheet-body border-bottom" method="get">
            <input type="hidden" name="scope" value="{{ request('scope') }}">
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-4"><x-field name="q" label="Cari soal" type="search" :value="request('q')" placeholder="Teks, materi, tag, atau pembuat"/></div>
                <div class="col-md-6 col-xl-5"><x-field name="assignment" label="Penugasan" :options="$available" :value="request('assignment')" empty="Semua penugasan"/></div>
                <div class="col-md-6 col-xl-3"><x-field name="kind" label="Jenis soal" :options="$types" :value="request('kind')" empty="Semua jenis"/></div>
                <div class="col-md-6 col-xl-4"><x-field name="difficulty" label="Kesulitan" :options="['mudah'=>'Mudah','sedang'=>'Sedang','sulit'=>'Sulit']" :value="request('difficulty')" empty="Semua tingkat kesulitan"/></div>
                <div class="col-md-6 col-xl-3"><x-field name="state" label="Status" :options="$states" :value="request('state')" empty="Siap dan draf"/></div>
                <div class="col-md-6 col-xl-5 actions"><button class="btn btn-primary"><i class="bi bi-funnel" aria-hidden="true"></i>Terapkan</button><a class="btn btn-light" href="{{ route('questions.index') }}">Atur ulang</a></div>
            </div>
        </form>
        <div class="sheet-heading">
            <h2>Daftar soal <span class="text-muted fw-normal fs-6">({{ $items->total() }})</span></h2>
            @if($items->count() && request('state')!=='archived' && request('scope')!=='shared')
            <form method="post" id="archive" action="{{ route('questions.archive') }}" data-confirm="Arsipkan soal terpilih? Ujian yang sudah menggunakannya tidak berubah.">@csrf
                <button class="btn btn-light btn-sm"><i class="bi bi-archive" aria-hidden="true"></i>Arsipkan pilihan</button>
            </form>@endif
        </div>
        <div class="table-responsive"><table class="table table-hover bank-table">
        <thead><tr><th>@if(request('state')!=='archived' && request('scope')!=='shared')<input type="checkbox" data-check-all="ids[]" class="form-check-input" aria-label="Pilih semua soal saya">@endif</th>
            <th>Soal dan materi</th><th>Jenis</th><th>Kesulitan</th><th>Status</th><th>Tindakan</th></tr></thead>
        <tbody>@forelse($items as $item)
            <tr>
                <td>@if($item->user_id===auth()->id() && $item->state!=='archived')<input class="form-check-input" form="archive" type="checkbox" name="ids[]" value="{{ $item->id }}" aria-label="Pilih soal {{ $item->id }}">@endif</td>
                <td class="bank-snippet">
                    <small class="text-muted">{{ $item->subject }} · {{ $item->level }} · {{ $item->topic }}</small>
                    <a class="d-block fw-semibold" href="{{ route('questions.show',$item) }}">{{ Str::limit(trim(html_entity_decode(strip_tags($item->current->body)))?:'Soal bergambar',110) }}</a>
                    <small class="text-muted">{{ $item->author }} · {{ $item->semester }} {{ $item->year }} · v{{ $item->version }}</small>
                </td>
                <td>{{ $types[$item->current->kind] }}</td><td>{{ ucfirst($item->difficulty) }}</td>
                <td><span class="tag {{ $item->state==='ready'?'ok':'quiet' }}">{{ $states[$item->state] }}</span></td>
                <td><div class="actions flex-nowrap">
                    <a class="btn btn-sm btn-light" aria-label="Pratinjau soal {{ $item->id }}" title="Pratinjau" href="{{ route('questions.show',$item) }}"><i class="bi bi-eye" aria-hidden="true"></i></a>
                    @if($item->user_id===auth()->id())<a class="btn btn-sm btn-light" aria-label="Ubah soal {{ $item->id }}" title="Ubah" href="{{ route('questions.edit',$item) }}"><i class="bi bi-pencil" aria-hidden="true"></i></a>@endif
                    <form method="post" action="{{ route('questions.copy',$item) }}">@csrf<button class="btn btn-sm btn-light" aria-label="Salin soal {{ $item->id }}" title="Salin"><i class="bi bi-copy" aria-hidden="true"></i></button></form>
                </div></td>
            </tr>
        @empty<x-empty cols="6" message="Tidak ada soal dalam koleksi ini. Periksa filter atau buat soal baru."/>@endforelse
        </tbody></table></div><div class="pager">{{ $items->links() }}</div>
    </section>
</x-layout>
