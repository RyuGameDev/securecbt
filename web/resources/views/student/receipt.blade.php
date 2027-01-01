<x-document title="Ujian selesai" body-class="exam-page">
    <header class="exam-header">
        <div class="exam-brand">
            <img src="{{ config('school.logo') }}" alt="" width="39" height="45">
            <div><strong>{{ config('school.name') }}</strong><span>{{ config('app.name') }}</span></div>
        </div>
    </header>
    <main id="utama" class="exam-main" data-receipt-attempt="{{ $attempt }}" data-status="{{ $status }}">
        <section class="sheet sheet-body text-center mx-auto state-pane">
            <i class="bi bi-check-circle text-success fs-2" aria-hidden="true"></i>
            <h1>Ujian selesai</h1>
            <p>{{ $status === 'EXPIRED' ? 'Waktu habis. Server mengumpulkan jawaban terakhir yang sudah diterima.' : 'Server telah menerima pengumpulan ujian Anda.' }}</p>
            <p>Waktu pengumpulan <strong>{{ $receipt }}</strong> ({{ config('app.timezone') }})</p>
            @if($quit)
                <a class="btn btn-primary" href="{{ $quit }}">Keluar dari SEB</a>
            @else
                <a class="btn btn-primary" href="{{ route('student.index') }}">Kembali ke jadwal</a>
            @endif
            <p id="receipt-error" class="mt-3" role="alert" hidden>Pengumpulan tersimpan. Buka kembali aplikasi bersama pengawas jika pembatasan masih aktif.</p>
        </section>
    </main>
</x-document>
