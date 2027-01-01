<x-document :title="$exam->title" body-class="exam-page">
<header class="exam-header">
    <div class="exam-brand"><img src="{{ config('school.logo') }}" alt="" width="39" height="45"><div><strong>{{ config('school.name') }}</strong><span>{{ $exam->title }}</span></div></div>
    <div class="exam-identity">{{ auth()->user()->name }}<small>Peserta {{ $number }}</small></div>
    <div class="exam-timer"><i class="bi bi-stopwatch" aria-hidden="true"></i><div><small>Sisa waktu</small><strong id="timer" role="timer">--:--:--</strong></div></div>
</header>
<main id="utama" class="exam-main" data-attempt="{{ $attempt->id }}" data-root="{{ route('attempt.shell',$attempt->id) }}" data-client="{{ $attempt->client }}" data-session="{{ $attempt->client_session_id }}" data-status="{{ $attempt->status }}" data-generation="{{ $attempt->lock_generation }}"
 data-mode="{{ $attempt->policy['mode'] }}" data-navigation="{{ $attempt->policy['navigation'] }}" data-heartbeat="{{ $attempt->policy['heartbeat'] }}"
 data-count="{{ $attempt->policy['question_count'] }}" data-return="{{ route('student.index') }}" data-deadline="{{ $attempt->deadline->getTimestamp() }}" data-now="{{ now()->getTimestamp() }}">
    <div class="d-lg-none exam-participant"><span>{{ auth()->user()->name }}</span><span>Nomor peserta {{ $number }}</span></div>
    <div class="exam-status">
        <span id="save-state" role="status">Memuat jawaban terakhir…</span>
        <span id="online" role="status">Memeriksa koneksi…</span>
        <button type="button" class="btn btn-sm btn-light" id="fullscreen" hidden><i class="bi bi-fullscreen" aria-hidden="true"></i><span class="visually-hidden-until-wide">Layar penuh</span></button>
    </div>
    <div id="exam-alert" class="alert alert-warning" role="alert" hidden></div>
    <div id="session-recovery" hidden class="mb-3"><a class="btn btn-light" href="{{ route('attempt.shell',$attempt->id) }}">Periksa ulang sesi setelah menghubungi pengawas</a></div>
    <section class="sheet sheet-body text-center mx-auto state-pane" id="exam-locked" hidden>
        <i class="bi bi-lock fs-2" aria-hidden="true"></i><h1>Ujian terkunci</h1>
        <p>Jawaban yang diterima server tetap tersimpan. Waktu terus berjalan. Hubungi pengawas untuk melanjutkan.</p>

        <form id="unlock-form" class="mb-3"><label for="unlock-code" class="form-label">Kode buka dari pengawas</label>
            <input id="unlock-code" class="form-control text-center mb-3" name="code" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="off" required>
            <button class="btn btn-primary">Buka dan lanjutkan</button>
        </form>
        <button class="btn btn-light" id="refresh-status" type="button">Periksa status</button>
    </section>
    <section class="sheet sheet-body text-center mx-auto state-pane" id="exam-done" hidden>
        <i class="bi bi-check-circle text-success fs-2" aria-hidden="true"></i><h1>Ujian selesai</h1>
        <p id="receipt"></p><a class="btn btn-primary" id="seb-quit" hidden>Keluar dari SEB</a> <a class="btn btn-primary" id="back-schedule" href="{{ route('student.index') }}">Kembali ke jadwal</a>
    </section>
    <section class="sheet sheet-body text-center mx-auto state-pane" id="connection-pane" hidden>
        <h1>Koneksi ke server terputus</h1><p>Waktu tetap berjalan. Biarkan halaman ini terbuka dan beri tahu pengawas. Kami akan mencoba menghubungkan kembali.</p>
        <button class="btn btn-light" id="retry" type="button">Coba hubungkan kembali</button>
    </section>
    <div class="exam-grid" id="working" hidden>
        <section class="sheet question-panel" id="question-panel" aria-labelledby="question-number">
            <div class="sheet-heading"><h1 id="question-number" tabindex="-1">Memuat soal…</h1>
                <button class="btn btn-light" id="flag" type="button" aria-pressed="false"><i class="bi bi-flag" aria-hidden="true"></i>Ragu-ragu</button></div>
            <div class="sheet-body">
                <div class="small mb-3 text-muted" id="kind"></div>
                <div id="body-question" class="rich-content question-body" data-math></div>
                <div id="answer-input" class="mt-4"></div>
                <div class="watermark" aria-hidden="true">{{ config('school.short') }} · {{ $number }} · {{ auth()->user()->name }}</div>
            </div>
            <div class="exam-actions">
                <button class="btn btn-light" id="previous" type="button"><i class="bi bi-arrow-left" aria-hidden="true"></i>Sebelumnya</button>
                <button class="btn btn-primary ms-auto" id="next" type="button">Berikutnya <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
            </div>
        </section>
        <aside class="sheet exam-nav">
            <div class="sheet-heading"><h2>Navigasi soal</h2><span id="nav-count" class="small text-muted"></span></div>
            <div class="sheet-body">
                <div class="exam-numbers" id="navigator" role="group" aria-label="Navigasi nomor soal"></div>
                <dl id="summary" class="nav-summary"></dl>
                @if($attempt->policy['navigation']==='sequential')<p class="small text-muted">Mode berurutan. Setelah maju, Anda tidak dapat kembali ke soal sebelumnya.</p>@endif
                <button type="button" class="btn btn-outline-primary w-100" id="finish"><i class="bi bi-send" aria-hidden="true"></i>Selesai ujian</button>
            </div>
        </aside>
    </div>
    <dialog id="confirmation" aria-labelledby="confirm-title">
        <h2 id="confirm-title">Kumpulkan ujian?</h2>
        <p id="confirm-summary"></p><p>Jawaban tidak dapat diubah lagi setelah dikumpulkan.</p>
        <div class="actions justify-content-end"><button class="btn btn-light" id="cancel" type="button" autofocus>Periksa lagi</button><button class="btn btn-primary" id="confirm" type="button">Ya, kumpulkan</button></div>
    </dialog>
</main>
</x-document>
