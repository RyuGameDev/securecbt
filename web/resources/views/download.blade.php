<x-document title="Unduh aplikasi ujian" body-class="login-page">
<header class="login-head"><x-brand/><a class="btn btn-light" href="{{ auth()->check()?route('dashboard'):route('login') }}">{{ auth()->check()?'Beranda':'Kembali ke halaman masuk' }}</a></header>
<main class="container py-4 py-lg-5" data-download id="utama">
    <h1>Unduh aplikasi ujian</h1>
    <p class="text-muted">{{ config('school.name') }} · Gunakan aplikasi yang sesuai dengan perangkat dan petunjuk pengawas.</p>
    <div class="row g-4">
        <div class="col-lg-8">
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Perangkat yang digunakan</h2></div>
                <div class="sheet-body">
                    <p id="platform" role="status">Pilih perangkat pada daftar di bawah.</p>
                    <p class="small mb-0 text-muted">Pemeriksaan awal ini hanya memberi saran. Versi, konfigurasi dan hak akses akan diperiksa saat Anda memulai ujian.</p>
                </div>
            </section>
            <section class="sheet mb-4" id="android">
                <div class="sheet-heading"><h2><i class="bi bi-android2 me-2" aria-hidden="true"></i>Android</h2><span class="tag">Android 8.0 ke atas</span></div>
                <div class="sheet-body">
                    @if($release)
                        <h3>Peramban ujian {{ $release->version_name }}</h3>
                        <p class="preserve-lines">{{ $release->notes }}</p>
                        <a href="{{ route('apk.download',$release->id) }}" class="btn btn-primary"><i class="bi bi-download" aria-hidden="true"></i>Unduh APK · {{ number_format($release->size/1048576,1,',','.') }} MB</a>
                        <details class="my-3"><summary>Periksa integritas berkas (SHA-256)</summary><code class="text-break">{{ $release->sha256 }}</code></details>
                    @else
                        <p class="alert alert-info">Belum ada berkas APK yang diterbitkan sekolah. Hubungi pengawas untuk pilihan perangkat yang sesuai.</p>
                    @endif
                    <ol class="ps-3 mb-0">
                        <li>Perbarui Android System WebView. Gunakan APK resmi dari halaman sekolah ini.</li>
                        <li>Jika diminta, izinkan pemasangan dari sumber ini selama instalasi. Cabut izin setelah selesai.</li>
                        <li>Masukkan alamat sekolah atau pindai kode QR, lalu cocokkan identitas sekolah dengan pengawas.</li>
                        <li>Masuk dan buka jadwal. Perangkat harus memenuhi kebijakan ujian.</li>
                    </ol>
                </div>
            </section>
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Safe Exam Browser</h2></div>
                <div class="list-group list-group-flush">
                @foreach([
                    ['apple','iPhone dan iPad','iOS / iPadOS 12 atau lebih baru','https://apps.apple.com/id/app/safeexambrowser/id1155002964','App Store'],
                    ['windows','Windows','Windows 10 mulai 1803 atau Windows 11','https://safeexambrowser.org/download_en.html#windows','Unduh untuk Windows'],
                    ['laptop','Mac','macOS 12 atau lebih baru','https://safeexambrowser.org/download_en.html#macosx','Unduh untuk Mac']
                ] as [$icon,$os,$min,$url,$action])
                    <a href="{{ $url }}" rel="noreferrer" class="list-group-item list-group-item-action d-flex align-items-center flex-wrap gap-3 py-3">
                        <i class="bi bi-{{ $icon }} fs-4" aria-hidden="true"></i>
                        <div><strong>{{ $os }}</strong><small class="d-block text-muted">{{ $min }}</small></div>
                        <span class="ms-auto">{{ $action }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></span>
                    </a>
                @endforeach
                </div>
                <div class="sheet-body">
                <p>Ikuti persyaratan versi pada toko aplikasi atau situs resmi. Gunakan hanya versi yang disetujui sekolah.</p>
                <ol class="ps-3 mb-0"><li>Pasang SEB, lalu masuk ke jadwal dengan peramban biasa.</li><li>Buka detail ujian dan pilih konfigurasi sesuai perangkat. Buka berkas .seb menggunakan SEB.</li><li>Masuk kembali di SEB. Periksa koneksi sebelum mulai. Gunakan tautan keluar setelah pengumpulan.</li></ol>
                </div>
            </section>
        </div>
        <div class="col-lg-4">
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Alamat sekolah</h2></div>
                <div class="sheet-body">
                    @if(str_starts_with(config('app.url'),'https://'))
                        <canvas class="d-block mx-auto img-fluid mb-3" data-qr="{{ rtrim(config('app.url'),'/') }}" role="img" aria-label="Kode QR berisi alamat sekolah yang tertulis di bawah"></canvas>
                        <p>Pindai menggunakan menu Pindai kode QR pada aplikasi Android.</p>
                    @else
                        <p class="text-muted">Kode QR tersedia di server sekolah dengan HTTPS.</p>
                    @endif
                    <strong class="text-break">{{ rtrim(config('app.url'),'/') }}</strong>
                </div>
            </section>
            <section class="sheet sheet-body">
                <h2>Bantuan perangkat</h2>
                <details class="py-2 border-bottom"><summary>Konfigurasi tidak terbuka</summary><p class="my-2">Pastikan aplikasi telah dipasang. Tautan berkas berlaku lima menit. Muat ulang jadwal dan coba lagi.</p></details>
                <details class="py-2 border-bottom"><summary>Verifikasi gagal</summary><p class="my-2">Periksa alamat, tanggal dan versi aplikasi. Jangan abaikan peringatan sertifikat. Ajukan pemeriksaan perangkat ke pengawas.</p></details>
                <details class="py-2"><summary>Sesi terputus atau terkunci</summary><p class="my-2">Tetap di aplikasi. Jangan memasang ulang atau berganti perangkat tanpa bantuan pengawas. Waktu terus berjalan.</p></details>
            </section>
        </div>
    </div>
</main></x-document>
