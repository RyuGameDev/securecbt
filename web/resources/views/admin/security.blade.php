<x-layout title="Keamanan ujian" subtitle="Atur batas sekolah sebelum guru menjadwalkan ujian.">
<div class="row g-4">
    <div class="col-xl-7">
        <form method="post" action="{{ route('settings.save') }}" class="sheet">@csrf
            <div class="sheet-heading"><h2>Kebijakan sekolah</h2></div>
            <div class="sheet-body">
                <div class="mb-4"><x-field name="minimum_mode" label="Mode minimum" :value="$minimum" :options="$options" :empty="false" required help="Pilihan dibatasi konfigurasi server. Guru boleh memilih mode yang lebih ketat."/></div>
                <h3>Pemantauan halaman</h3>
                <p>Perpindahan halaman yang berulang dapat menjeda pengerjaan untuk diperiksa pengawas. Kehilangan fokus dan gangguan jaringan hanya dicatat.</p>
                <div class="row g-3">
                    <div class="col-sm-6"><x-field name="grace" label="Ambang durasi (detik)" :value="$rules['grace']" type="number" min="2" max="120" required help="Abaikan perpindahan singkat."/></div>
                    <div class="col-sm-6"><x-field name="repeat" label="Kunci setelah (kali)" :value="$rules['repeat']" type="number" min="0" max="10" required help="Isi 0 agar hanya dicatat."/></div>
                </div>
                <p class="text-muted small mt-3">Aturan disalin saat siswa mulai. Android menggunakan sinyal aplikasi tersendiri untuk mengunci saat berpindah aplikasi, layar padam, jendela terbagi, atau sentuhan tertutup.</p>
                <button class="btn btn-primary">Simpan kebijakan</button>
            </div>
        </form>
    </div>
    <div class="col-xl-5">
        <section class="sheet">
            <div class="sheet-heading"><h2>Batas server</h2></div>
            <div class="sheet-body">
                <dl class="row">
                @foreach(['Wajib mode ketat'=>config('exam.strict'),'Android'=>config('exam.android.enabled'),'Safe Exam Browser'=>config('exam.seb'),'Peramban latihan'=>config('exam.allow_browser')] as $name=>$yes)
                <dt class="col-8 fw-normal">{{ $name }}</dt><dd class="col-4"><span class="tag {{ $yes?'ok':'' }}">{{ $yes?'Aktif':'Nonaktif' }}</span></dd>
                @endforeach
                <dt class="col-8 fw-normal">Interval koneksi</dt><dd class="col-4">{{ config('exam.heartbeat') }} detik</dd>
                </dl>
                <p class="small mb-0">Izin klien tetap memerlukan konfigurasi dan verifikasi yang sesuai. Latihan di peramban memiliki keterbatasan dan perlu pengawasan langsung.</p>
            </div>
        </section>
    </div>
</div>
</x-layout>
