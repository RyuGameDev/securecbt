<x-layout title="Buku nilai" subtitle="Rekap hasil ujian untuk kelas dan mata pelajaran yang Anda ampu.">
    @if($items->total())<x-slot:actions>@include('grades.export')</x-slot:actions>
    @endif
    <section class="sheet mb-4">
        <form method="get" class="sheet-body"><div class="row g-3 align-items-end">
            <div class="col-md-6 col-xl-3"><x-field name="classroom" label="Kelas" :options="$assignments->mapWithKeys(fn($a)=>[$a->classroom_id=>$a->classroom.' · '.$a->year])" :value="request('classroom')" empty="Semua kelas"/></div>
            <div class="col-md-6 col-xl-3"><x-field name="subject" label="Mata pelajaran" :options="$assignments->pluck('subject','subject_id')" :value="request('subject')" empty="Semua pelajaran"/></div>
            <div class="col-md-6 col-xl-3"><x-field name="year" label="Tahun ajaran" :options="$assignments->pluck('year','academic_year_id')" :value="request('year')" empty="Semua tahun"/></div>
            <div class="col-md-6 col-xl-3"><x-field name="semester" label="Semester" :options="['Ganjil'=>'Ganjil','Genap'=>'Genap']" :value="request('semester')" empty="Semua semester"/></div>
            <div class="col-md-6 col-xl-3"><x-field name="from" type="date" label="Dari tanggal" :value="request('from')"/></div>
            <div class="col-md-6 col-xl-3"><x-field name="to" type="date" label="Sampai tanggal" :value="request('to')"/></div>
            <div class="col-md-6 col-xl-3"><x-field name="result" label="Hasil untuk ekspor" :options="['pass'=>'Tuntas','fail'=>'Perlu remedial','pending'=>'Menunggu koreksi','absent'=>'Belum mengikuti']" :value="request('result')" empty="Semua hasil"/></div>
            <div class="col-md-6 col-xl-3 actions"><button class="btn btn-primary">Terapkan</button><a class="btn btn-light" href="{{ route('grades.index') }}">Atur ulang</a></div>
        </div></form>
    </section>
    <section class="sheet">
        <div class="sheet-heading"><h2>Rekap per ujian</h2><span class="text-muted">{{ $items->total() }} ujian</span></div>
        <div class="table-responsive"><table class="table"><thead><tr><th>Ujian</th><th>Kelas</th><th>Mulai</th><th>Peserta selesai</th><th>Perlu dikoreksi</th><th>Tindakan</th></tr></thead>
        <tbody>@forelse($items as $item)
        <tr><td><strong>{{ $item->title }}</strong><small class="d-block text-muted">{{ $item->subject }} · {{ $item->semester }} {{ $item->year }}</small></td>
        <td>{{ $item->classroom }}</td><td>{{ $item->starts_at->translatedFormat('j M Y') }}</td><td>{{ $item->finished }} / {{ $item->participants }}</td>
        <td><span class="tag {{ $item->pending?'warn':'quiet' }}">{{ $item->pending }} percobaan</span></td>
        <td><a href="{{ route('grades.show',$item->id) }}" class="btn btn-sm btn-light">Lihat nilai</a></td></tr>
        @empty<x-empty cols="6" message="Belum ada ujian yang sesuai dengan filter ini."/>@endforelse
        </tbody></table></div><div class="pager">{{ $items->links() }}</div>
    </section>
</x-layout>
