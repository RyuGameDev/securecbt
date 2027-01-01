<x-layout :title="$exam->title" parent="Pengawasan" :parent-url="route('monitor.index')" :subtitle="$room.' · '.$exam->starts_at->translatedFormat('l, j F Y, H:i').' – '.$exam->ends_at->translatedFormat($exam->starts_at->isSameDay($exam->ends_at)?'H:i':'j F Y, H:i').' · '.\App\Services\Exams\SecurityFloor::LABELS[$exam->mode]">
<x-slot:actions>
    <div class="dropdown">
        <button type="button" class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Berita acara</button>
        <div class="dropdown-menu dropdown-menu-end">
            <a class="dropdown-item" href="{{ route('monitor.export',[$exam,'xlsx']) }}">Unduh Excel (.xlsx)</a>
            <a class="dropdown-item" href="{{ route('monitor.export',[$exam,'pdf']) }}">Unduh PDF</a>
        </div>
    </div>
    @if($actions && $exam->token_hash && $exam->state==='scheduled' && now()->lt($exam->ends_at))
        <form method="post" action="{{ route('monitor.token',$exam) }}" data-confirm="Terbitkan token masuk baru dan cabut token lama?">@csrf
        <input type="hidden" name="confirm" value="1"><button class="btn btn-light"><i class="bi bi-key" aria-hidden="true"></i>Ganti token</button></form>
    @endif
</x-slot:actions>
<div id="monitor" data-now="{{ $now }}" data-tag="{{ $tag }}" data-zone="{{ config('app.timezone') }}">
    <div class="actions justify-content-between mb-3">
        <div class="small" role="status" id="last-poll">Diperbarui pukul {{ now()->format('H:i:s') }}</div>
        <div class="actions"><button type="button" id="pause-watch" class="btn btn-sm btn-light">Jeda otomatis</button><button class="btn btn-sm btn-light" type="button" id="poll"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>Perbarui</button></div>
    </div>
    <form method="get" class="row g-2 align-items-end mb-3">
        <div class="col-sm-5"><x-field name="q" label="Cari peserta" :value="request('q')" placeholder="Nama, NIS, atau nomor peserta"/></div>
        <div class="col-sm-4"><x-field name="status" label="Status peserta" :value="request('status')" :options="\App\Services\Monitoring\Roster::FILTERS" empty="Semua status"/></div>
        <div class="col-sm-3 actions"><button class="btn btn-primary">Terapkan</button><a class="btn btn-light" href="{{ route('monitor.show',$exam) }}">Atur ulang</a></div>
    </form>
    <div id="monitor-data">@include('monitor.table')</div>
</div>
@if($actions)
<section class="sheet">
    <div class="sheet-heading"><h2>Catat kejadian sesi</h2></div>
    <form method="post" action="{{ route('monitor.note',$exam) }}" class="sheet-body">@csrf
        <x-field name="reason" type="textarea" label="Keterangan" required rows="3" minlength="5" maxlength="500" help="Tulis waktu, kondisi, dan penanganan. Jangan mencantumkan sandi, kode, atau jawaban."/>
        <button class="btn btn-primary mt-3">Tambahkan ke berita acara</button>
    </form>
</section>
@endif
</x-layout>
