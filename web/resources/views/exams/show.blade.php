<x-layout :title="$exam->title" parent="Ujian" :parent-url="route('exams.index')" :subtitle="$assignment->subject.' · '.$assignment->classroom.' · '.$assignment->semester.' '.$assignment->year">
<x-slot:actions>
    <a class="btn btn-light" href="{{ route('exams.preview',[$exam,'redraw'=>1]) }}"><i class="bi bi-eye" aria-hidden="true"></i>Pratinjau siswa</a>
    @if($exam->state==='draft')
        <a class="btn btn-light" href="{{ route('exams.edit',$exam) }}">Ubah draf</a>
        <form method="post" action="{{ route('exams.change',$exam) }}" data-confirm="Periksa dan jadwalkan ujian? Peserta dan versi soal akan ditetapkan.">@csrf
            <button class="btn btn-primary" name="action" value="schedule">Periksa dan jadwalkan</button>
        </form>
    @elseif(Route::has('grades.show'))<a class="btn btn-primary" href="{{ route('grades.show',$exam) }}">Buku nilai</a>@endif
</x-slot:actions>
<x-stats :items="['Status'=>[\App\Models\Exam::STATES[$exam->phase()],'clock'],'Peserta'=>[$students->count(),'people'],'Soal'=>[$exam->question_count,'list-ol'],'Durasi'=>[$exam->duration.' mnt','stopwatch']]"/>
<div class="row g-4 mb-4">
    <div class="col-xl-6">
        <section class="sheet sheet-body"><h2 class="mb-3">Jadwal dan pengaturan</h2>
            <dl class="row mb-0">
            @foreach(['Mulai'=>$exam->starts_at->translatedFormat('j F Y, H:i'),'Berakhir'=>$exam->ends_at->translatedFormat('j F Y, H:i'),'Ruang'=>$room,'Pengawas'=>$proctors->implode(', '),'Klien'=>\App\Services\Exams\SecurityFloor::LABELS[$exam->mode],'Token'=>$exam->token_hash?'Wajib':'Tidak diperlukan','Navigasi'=>$exam->navigation==='free'?'Bebas':'Berurutan','Ketuntasan'=>$exam->minimum_score.' dari '.$exam->max_score] as $label=>$value)
                <dt class="col-5 fw-normal text-muted">{{ $label }}</dt><dd class="col-7 fw-semibold">{{ $value }}</dd>
            @endforeach
            </dl>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="sheet mb-3"><div class="sheet-heading"><h2>Kisi-kisi soal</h2></div>
            <div class="table-responsive"><table class="table">
            <thead><tr><th>Materi</th><th>Tingkat</th><th>Tersedia</th><th>Diambil</th></tr></thead>
            <tbody>@foreach($sections as $s)<tr><td>{{ $s->topic??'Pilihan manual' }}</td><td>{{ $s->difficulty??'Gabungan' }}</td><td>{{ $s->pool }}</td><td>{{ $s->quota }}</td></tr>@endforeach</tbody>
            </table></div>
        </section>
        <div class="actions">
        <a class="btn btn-light" href="{{ route('exams.new',['source'=>$exam->id]) }}">Salin ujian</a>
        @if(in_array($exam->phase(),['closed','archived']) && $exam->published_at)
            <a class="btn btn-light" href="{{ route('exams.new',['source'=>$exam->id,'variant'=>'remedial']) }}">Buat remedial</a>
            <a class="btn btn-light" href="{{ route('exams.new',['source'=>$exam->id,'variant'=>'susulan']) }}">Buat susulan</a>
        @endif
        @if($exam->state!=='archived')
            <form method="post" action="{{ route('exams.change',$exam) }}" data-confirm="Ubah status ujian ini? Peserta tidak dapat memulai percobaan baru.">@csrf
                @if(in_array($exam->phase(),['draft','closed']))<button name="action" value="archive" class="btn btn-light">Arsipkan</button>
                @else<button name="action" value="close" class="btn btn-outline-danger">Tutup ujian</button>@endif
            </form>
        @endif
        </div>
    </div>
</div>
<section class="sheet">
    <div class="sheet-heading"><h2>Daftar peserta</h2><a href="{{ route('exams.show',$exam) }}"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Perbarui</a></div>
    <div class="table-responsive selection-table"><table class="table">
        <thead><tr><th>NIS</th><th>Nama siswa</th><th>Status</th><th>Terjawab</th><th>Aktivitas terakhir</th></tr></thead>
        <tbody>@forelse($students as $student)
            <tr><td class="mono">{{ $student->nis }}</td><td>{{ $student->name }}</td><td>{{ \App\Models\ExamAttempt::LABELS[$student->status??'NOT_STARTED'] }}</td><td>{{ $student->answered??0 }} / {{ $exam->question_count }}</td><td>{{ $student->last_seen_at??'—' }}</td></tr>
        @empty<x-empty cols="5" message="Tidak ada peserta aktif pada kelas ini."/>@endforelse</tbody>
    </table></div>
</section></x-layout>
