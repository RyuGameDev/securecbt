<x-layout title="Jadwal ujian" :subtitle="'Waktu sekolah · '.now()->translatedFormat('l, j F Y').' · '.config('app.timezone')">
<x-slot:actions><a href="{{ route('student.index') }}" class="btn btn-light"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>Perbarui</a></x-slot:actions>
<section class="sheet">
    <div class="sheet-heading"><h2>Ujian aktif dan mendatang</h2><span class="text-muted">{{ $items->total() }} ujian</span></div>
    <div class="table-responsive">
    <table class="table table-hover mobile-table">
        <thead><tr><th>Ujian</th><th>Jadwal</th><th>Durasi</th><th>Ruang</th><th>Status</th><th>Tindakan</th></tr></thead>
        <tbody>@forelse($items as $item)
        @php
            $state=match(true) {
                $item->attempt_status==='LOCKED'=>'Terkunci',
                (bool)$item->attempt_id=>'Sedang dikerjakan',
                $item->used>=$item->max_attempts=>'Selesai',
                $item->phase()==='scheduled'=>'Terjadwal',
                $item->late()=>'Batas mulai lewat',
                default=>'Dapat dimulai',
            };
        @endphp
        <tr>
            <td data-label="Ujian"><strong>{{ $item->title }}</strong><small class="d-block text-muted">{{ $item->subject }} · {{ $item->classroom }}</small></td>
            <td data-label="Jadwal">{{ $item->starts_at->translatedFormat('j M Y, H:i') }}<small class="d-block text-muted">s.d. {{ $item->ends_at->translatedFormat('j M Y, H:i') }}</small></td>
            <td data-label="Durasi">{{ $item->duration }} menit</td><td data-label="Ruang">{{ $item->room }}</td>
            <td data-label="Status"><span class="tag {{ $state==='Terkunci'?'bad':($state==='Dapat dimulai'?'ok':'') }}">{{ $state }}</span><small class="d-block text-muted mt-1">{{ \App\Services\Exams\SecurityFloor::LABELS[$item->mode] }}</small></td>
            <td data-label="Tindakan"><a class="btn btn-sm btn-primary" href="{{ route('student.exam',$item->id) }}">{{ $item->attempt_id?'Lanjutkan':'Lihat detail' }}</a></td>
        </tr>
        @empty<x-empty cols="6" message="Belum ada jadwal untuk Anda. Periksa kembali menjelang waktu ujian."/>@endforelse</tbody>
    </table></div><div class="pager">{{ $items->links() }}</div>
</section>
<p class="mt-3 text-muted">Gunakan perangkat yang sama sampai ujian dikumpulkan. <a href="{{ route('download') }}">Lihat panduan aplikasi ujian</a></p>
</x-layout>
