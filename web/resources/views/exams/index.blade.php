<x-layout title="Ujian" subtitle="Susun kisi-kisi, atur jadwal, dan pantau kemajuan peserta.">
<x-slot:actions><a href="{{ route('exams.new') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Buat ujian</a></x-slot:actions>
<nav class="tabbar" aria-label="Daftar ujian"><a href="{{ route('exams.index') }}" @unless(request()->boolean('archive')) aria-current="page" @endunless>Ujian saya</a><a href="{{ route('exams.index',['archive'=>1]) }}" @if(request()->boolean('archive')) aria-current="page" @endif>Arsip</a></nav>
<section class="sheet">
<div class="sheet-heading"><h2>{{ $items->total() }} ujian</h2><span class="text-muted">Waktu {{ config('app.timezone') }}</span></div>
<div class="table-responsive">
<table class="table table-hover"><thead><tr><th>Nama ujian</th><th>Kelas</th><th>Jadwal mulai</th><th>Durasi</th><th>Soal</th><th>Status</th><th>Tindakan</th></tr></thead>
<tbody>@forelse($items as $e)
<tr>
    <td><a class="fw-semibold" href="{{ route('exams.show',$e) }}">{{ $e->title }}</a><small class="d-block text-muted">{{ $e->subject }} · {{ \App\Models\Exam::KINDS[$e->kind] }}</small></td>
    <td>{{ $e->classroom }}</td><td>{{ $e->starts_at->translatedFormat('j M Y, H:i') }}</td><td>{{ $e->duration }} menit</td><td>{{ $e->question_count }}</td>
    <td><span class="tag {{ $e->phase()==='open'?'ok':($e->phase()==='scheduled'?'':'quiet') }}">{{ \App\Models\Exam::STATES[$e->phase()] }}</span></td>
    <td><a class="btn btn-sm btn-light" href="{{ route('exams.show',$e) }}">Buka</a></td>
</tr>
@empty<x-empty cols="7" message="Belum ada ujian di daftar ini."/>@endforelse
</tbody></table></div><div class="pager">{{ $items->links() }}</div></section>
</x-layout>
