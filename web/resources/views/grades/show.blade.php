<x-layout :title="$exam->title" parent="Buku nilai" :parent-url="route('grades.index')" :subtitle="$exam->classroom.' · '.$exam->subject.' · '.$exam->semester.' '.$exam->year">
    <x-slot:actions>@include('grades.export')</x-slot:actions>
    <x-stats :items="['Peserta'=>[$stats['Peserta terdaftar'],'people'],'Selesai'=>[$stats['Sudah selesai'],'check-square'],'Rata-rata'=>[$stats['Rata-rata (%)']===null?'—':number_format($stats['Rata-rata (%)'],2,',','.').'%','bar-chart'],'Ketuntasan'=>[$stats['Ketuntasan (%)']===null?'—':number_format($stats['Ketuntasan (%)'],2,',','.').'%','award']]"/>
    <section class="sheet mb-4">
        <div class="sheet-heading">
            <h2>Nilai peserta</h2>
            <form class="actions" method="get">
                <label class="visually-hidden" for="result">Filter hasil</label>
                <select class="form-select w-auto" name="result" id="result">
                    @foreach([''=>'Semua hasil','pass'=>'Tuntas','fail'=>'Perlu remedial','pending'=>'Menunggu koreksi','absent'=>'Belum mengikuti'] as $key=>$label)<option value="{{ $key }}" @selected(request('result')===$key)>{{ $label }}</option>@endforeach
                </select><button class="btn btn-light">Terapkan</button>
            </form>
        </div>
        <div class="table-responsive selection-table">
        <table class="table"><thead><tr><th>NIS</th><th>Nama siswa</th><th>Nilai terbaik</th><th>Ketuntasan</th><th>Status nilai</th><th>Rincian percobaan</th></tr></thead>
        <tbody>@forelse($people as $p)
        <tr>
            <td class="mono">{{ $p->number }}</td><td>{{ $p->name }}</td>
            <td class="fw-semibold">{{ $p->score===null?'—':number_format($p->score,2,',','.') }}</td>
            <td><span class="tag {{ $p->score===null?'quiet':($p->score>=$exam->minimum_score?'ok':'warn') }}">{{ $p->result }}</span></td>
            <td>{{ \App\Models\ExamAttempt::GRADES[$p->attempt?->grade_status]??(\App\Models\ExamAttempt::LABELS[$p->attempt?->status??'NOT_STARTED']) }}</td>
            <td><div class="actions">
            @foreach($p->attempts as $a)
                @if(in_array($a->status,\App\Models\ExamAttempt::FINISHED))
                <a class="btn btn-light btn-sm" href="{{ route('grades.review',[$exam->id,$a->id]) }}">{{ $a->grade_status==='pending'?'Koreksi':'Tinjau' }} #{{ $a->sequence }}</a>
                @endif
            @endforeach
            </div></td>
        </tr>
        @empty<x-empty cols="6" message="Tidak ada peserta yang sesuai."/>@endforelse</tbody>
        </table></div>
        <div class="sheet-body border-top">
            <p class="text-muted">Batas ketuntasan {{ $exam->minimum_score }} dari {{ $exam->max_score }}. Publikasi berlaku untuk seluruh nilai yang sudah lengkap pada ujian ini, termasuk yang tidak terlihat akibat filter.</p>
            <div class="actions">
                @if(in_array($exam->phase(),['closed','archived']))
                <form method="post" action="{{ route('grades.publish',$exam) }}" data-confirm="Publikasikan seluruh nilai lengkap kepada pemiliknya?">@csrf<button class="btn btn-primary" name="publish" value="1">Publikasikan nilai lengkap</button></form>
                <form method="post" action="{{ route('grades.publish',$exam) }}" data-confirm="Tarik kembali seluruh nilai ujian ini dari halaman siswa?">@csrf<button class="btn btn-light" name="publish" value="0">Tahan publikasi</button></form>
                @else<a class="btn btn-light" href="{{ route('exams.show',$exam) }}">Periksa jadwal sebelum publikasi</a>@endif
                <a href="{{ route('grades.export',['format'=>'xlsx','details'=>1]+$filters) }}" class="btn btn-light"><i class="bi bi-file-earmark-lock" aria-hidden="true"></i>Excel beserta jawaban</a>
            </div>
        </div>
    </section>
    <section class="sheet mb-4">
        <div class="sheet-heading"><h2>Analisis butir soal</h2></div>
        <div class="table-responsive"><table class="table"><thead><tr><th>Butir</th><th>Sampel</th><th>Benar penuh</th><th>Kosong</th><th>Parsial</th><th>Pilihan</th><th>Kesulitan</th><th>Daya pembeda</th><th>Tinjauan</th></tr></thead>
        <tbody>@forelse($analysis as $row)
        <tr><td>{{ $row['item'] }}</td><td>{{ $row['n'] }}</td><td>{{ $row['correct']!==null?$row['correct'].'%':'—' }}</td><td>{{ $row['blank'] }}</td><td>{{ $row['partial'] }}</td><td>{{ $row['choices'] }}</td><td>{{ $row['difficulty'] }}</td><td>{{ $row['discrimination']??'—' }}</td><td>{{ $row['review'] }}</td></tr>
        @empty<x-empty cols="9" message="Belum ada percobaan selesai untuk dianalisis."/>@endforelse</tbody></table></div>
        <p class="sheet-body small text-muted mb-0">Analisis memakai percobaan pertama yang selesai. Huruf pilihan mengikuti urutan asli di bank soal. Daya pembeda dikosongkan bila jumlah sampel kurang dari 30, soal tidak sebanding, skor bertingkat, atau variasi tidak memadai.</p>
    </section>
    <details class="sheet sheet-body"><summary class="fw-semibold">Statistik dan distribusi nilai</summary><dl class="row mt-3 mb-0">@foreach($stats as $label=>$value)<dt class="col-8 fw-normal">{{ $label }}</dt><dd class="col-4">{{ $value??'—' }}</dd>@endforeach</dl></details>
</x-layout>
