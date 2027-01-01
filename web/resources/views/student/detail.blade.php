<x-layout :title="$exam->title" parent="Jadwal ujian" :parent-url="route('student.index')" :subtitle="$participant->classroom.' · Nomor peserta '.$participant->number">
<div class="row g-4">
    <div class="col-lg-7"><section class="sheet sheet-body">
        <h2 class="mb-3">Informasi ujian</h2>
        <dl class="row">
        @foreach(['Mulai'=>$exam->starts_at->translatedFormat('l, j F Y, H:i'),'Selesai'=>$exam->ends_at->translatedFormat('l, j F Y, H:i'),'Durasi'=>$exam->duration.' menit','Jumlah soal'=>$exam->question_count,'Ruang'=>$room,'Kesempatan'=>$attempts->count().' dari '.$exam->max_attempts.' digunakan','Navigasi'=>$exam->navigation==='free'?'Bebas':'Berurutan, tanpa kembali'] as $key=>$value)
            <dt class="col-5 text-muted fw-normal">{{ $key }}</dt><dd class="col-7 fw-semibold">{{ $value }}</dd>
        @endforeach
        </dl>
        <h2 class="pt-3 border-top">Tata tertib</h2>
        <ul class="ps-3">
            <li>Kerjakan sendiri dan tetap berada di halaman ujian.</li>
            <li>Gunakan satu perangkat. Jika koneksi bermasalah, tetap di halaman ini dan beri tahu pengawas.</li>
            <li>Waktu mengikuti server. Jawaban terakhir yang sudah tersimpan dikumpulkan otomatis saat waktu habis.</li>
            @if($exam->late_minutes)<li>Mulai selambatnya {{ $exam->starts_at->copy()->addMinutes($exam->late_minutes)->format('H:i') }}.</li>@endif
        </ul>
        @if($exam->instructions)<h3>Petunjuk guru</h3><p class="preserve-lines">{{ $exam->instructions }}</p>@endif
    </section></div>
    <div class="col-lg-5"><section class="sheet sheet-body" id="exam-readiness" data-mode="{{ $exam->mode }}" data-root="{{ route('student.exam',$exam) }}">
        <h2>Kesiapan perangkat</h2>
        <p>{{ \App\Services\Exams\SecurityFloor::LABELS[$exam->mode] }}</p>
        <div class="mb-3" data-connectivity role="status">Memeriksa koneksi ke server…</div>
        @if($exam->mode==='PRACTICE')
            <p class="text-muted">Peramban biasa diizinkan untuk latihan. Pemantauan pada mode ini terbatas.</p>
        @else
            <p>Gunakan klien ujian yang disetujui sekolah. <a href="{{ route('download') }}">Petunjuk instalasi</a></p>
            @include('student.seb')
            <div id="client-message" class="alert alert-info" role="status">Verifikasi diperlukan sebelum ujian.</div>
            @if($exam->mode==='COMPATIBILITY' && config('exam.android.supervised'))
            <div id="supervised-field" hidden>
                <label class="form-check mb-3"><input id="supervised-key" type="checkbox" class="form-check-input">Gunakan perangkat terbatas dengan pemeriksaan langsung pengawas. Identitas aplikasi dan boot tidak dapat dibuktikan.</label>
            </div>
            @endif
        @endif
        @if($active)
            @if($active->status==='LOCKED')<p class="alert alert-warning">Percobaan Anda terkunci. Hubungi pengawas.</p>@endif
            @if($active->transfer_pending)
            <form method="post" action="{{ route('student.transfer',$exam) }}" id="transfer-exam">@csrf
                <p>Gunakan kode pindah dari pengawas di perangkat yang akan dipakai. Setelah itu, minta pengawas membuka kunci.</p>
                <div class="mb-3"><x-field name="code" type="password" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" label="Kode pindah sesi" autocomplete="off" required/></div>
                <button class="btn btn-primary">Hubungkan sesi</button>
            </form>
            @elseif($sameSession)
                <a href="{{ route('attempt.shell',$active->id) }}" class="btn btn-primary">Lanjutkan percobaan</a>
            @else
                <p class="alert alert-warning">Percobaan ini terikat pada sesi lain. Kembali ke perangkat semula atau minta pengawas mengalihkan sesi Anda.</p>
                <a class="btn btn-light" href="{{ route('student.exam',$exam) }}">Perbarui halaman</a>
            @endif
        @elseif($canStart)
            <form method="post" action="{{ route('student.start',$exam) }}" id="start-exam">@csrf
                @if($exam->token_hash)<div class="mb-3"><x-field name="token" type="password" label="Token ujian" required autocomplete="off"/></div>@endif
                <label class="form-check mb-3"><input class="form-check-input" name="rules" type="checkbox" value="1" required>Saya sudah membaca dan menyetujui tata tertib ujian.</label>
                <button class="btn btn-primary w-100">Mulai ujian <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
            </form>
        @else
            <p class="alert alert-info">{{ $attempts->count()>=$exam->max_attempts?'Semua kesempatan sudah digunakan.':($exam->phase()==='scheduled'?'Ujian belum dimulai. Perbarui halaman pada jam mulai.':'Batas waktu untuk memulai ujian sudah lewat.') }}</p>
            <a class="btn btn-light" href="{{ route('student.exam',$exam) }}">Perbarui halaman</a>
        @endif
    </section></div>
</div>
</x-layout>
