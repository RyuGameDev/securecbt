# Android untuk sekolah

## Kompatibilitas dan pemasangan

Aplikasi Kotlin mendukung API 26 ke atas dengan System WebView yang mendukung WEB_MESSAGE_LISTENER. Pemilihan minimum menghindari perangkat lama tanpa konfigurasi jaringan modern dan menyediakan API verifikasi kunci yang dibutuhkan. Tidak semua perangkat API 26 memenuhi syarat STRICT. Target dan kompilasi API 36, JDK 17, Kotlin 2.3.21 dan AGP 8.13.2, lihat [persyaratan AGP](https://developer.android.com/build/releases/agp-8-13-0-release-notes) dan [panduan build](../android/README.md).

Buka portal sekolah di peramban biasa. Cocokkan alamat, nomor versi serta SHA-256 APK, izinkan pemasangan hanya dari sumber yang dipercaya selama diperlukan, lalu cabut kembali izin tersebut. Konfirmasi nama, NPSN jika tersedia, dan terutama domain kepada pengawas. QR berisi origin HTTPS tanpa rahasia. Pengguna dapat mengetik alamat tanpa mengaktifkan kamera. Aplikasi mengambil /identitas-sekolah melalui HTTPS, memeriksa kecocokan origin tanpa pengalihan dan meminta konfirmasi ulang bila identitas berubah. Komunikasi memakai CA sistem. URL dengan kredensial, IP literal, skema lain, jalur, parameter atau fragmen pada onboarding ditolak. Gunakan root domain atau subdomain, dengan port eksplisit bila perlu.

## Konfigurasi server

- EXAM_ALLOW_ANDROID_APP=true, ANDROID_PACKAGE_NAME=id.schoolcbt.exam, ANDROID_MINIMUM_APP_VERSION sesuai versionCode, ANDROID_ALLOWED_SIGNING_CERTIFICATES berupa digest heksadesimal SHA-256 sertifikat yang disetujui, dipisahkan koma. Jangan mengizinkan sertifikat debug di produksi.
- Jalankan `php artisan cbt:android-trust` sebelum uji. Pastikan akses HTTPS keluar ke [akar resmi](https://android.googleapis.com/attestation/root) dan [status pencabutan](https://android.googleapis.com/attestation/status). Aktifkan cron setiap menit. Jadwal memeriksa kebutuhan penyegaran setiap lima menit menjelang kedaluwarsa. TTL mengikuti max-age yang tersedia dengan batas satu jam. Kegagalan memperbarui tidak menghapus data yang masih sah. Ketika data habis masa berlakunya, tantangan attestasi baru ditolak.
- PHP membutuhkan OpenSSL dengan dukungan algoritme akar yang digunakan perangkat. Di lingkungan pengembangan OpenSSL 3.0.22 menerima dua akar dan menolak satu algoritme akar saat pembaruan. Klien yang bergantung pada akar tak didukung harus ditolak. Uji versi OpenSSL penyedia hosting dan pembaruan resmi sebelum peluncuran. Rantai yang memuat sertifikat kedaluwarsa juga ditolak secara konservatif, termasuk perangkat lama.
- ANDROID_ALLOW_SUPERVISED_KEYS=false bawaan. Untuk COMPATIBILITY yang disetujui, aktifkan secara eksplisit, izinkan mode pada sekolah dan pilih di ujian. Siswa memilih opsi terbatas, menunjukkan 12 karakter sidik kunci, pengawas memeriksa APK, perangkat, identitas dan layar lalu mengetik karakter tersebut serta alasan. Pendaftaran kedaluwarsa setelah lima menit. Mode ini hanya membuktikan kepemilikan kunci yang disetujui. Versi dilaporkan klien, integritas APK, boot dan perangkat keras tidak terbukti. Tidak ada fallback otomatis dari STRICT.
- ANDROID_MANAGED_MODE=false untuk HP pribadi. Untuk perangkat sekolah yang diprovisikan, DPC milik sekolah harus mengizinkan paket melalui setLockTaskPackages. Setel true hanya pada instalasi yang mensyaratkan perangkat tersebut. Aplikasi memeriksa isLockTaskPermitted, memulai Lock Task saat sesi aktif dan melepaskannya ketika selesai. Uji prosedur pemulihan DPC sebelum ujian. Ikuti [panduan perangkat terkelola](https://developer.android.com/work/dpc/dedicated-devices/lock-task-mode).

## Urutan teknis

1. Setelah login dan persetujuan tata tertib, halaman meminta POST /siswa/jadwal/{exam}/android/tantangan. Server mengikat UUID dan 32 bita acak ke siswa, sesi, jenis pembuktian dan ujian selama 100 detik. Satu kali pakai bahkan bila verifikasi kriptografi berikutnya ditolak.
2. Android Keystore membuat EC P-256 per tantangan. Untuk attestasi perangkat, setAttestationChallenge menerima bita nonce. Aplikasi mengirim public key SPKI, tanda tangan SHA256withECDSA atas nonce, versionCode dan rantai X.509 dari leaf ke akar, masing-masing DER Base64 standar tanpa pemisah baris. Tidak ada kunci privat pada JavaScript.
3. Server memeriksa kunci publik, tanda tangan, batas versi, urutan dan validitas sertifikat, jalur OpenSSL, tanda tangan issuer, pencabutan, serta kecocokan sidik jari akar. Hanya ekstensi attestasi paling dekat akar diterima dan kuncinya harus sama dengan penanda tangan. Rantai yang diperpanjang ditolak. Bila ada informasi provisioning, posisinya harus tepat sebelum kunci yang dibuktikan.
4. phpseclib membaca KeyDescription. Periksa tantangan persis, tingkat TEE atau StrongBox untuk kedua level, kunci EC hasil pembuatan untuk tanda tangan, boot terverifikasi dan terkunci, satu paket dengan versi memadai dan semua digest penanda tangan dalam allowlist. Tidak meminta ID perangkat. Ikuti [verifikasi Google](https://developer.android.com/privacy-and-security/security-key-attestation) dan [skema AOSP](https://source.android.com/docs/security/features/keystore/attestation).
5. Server memberi ID sesi acak sementara yang unik, terikat pengguna, ujian, sesi Laravel, key dan percobaan saat mulai. Berlaku lima menit sebelum mulai dan 15 menit setelah itu, diperpanjang oleh heartbeat terverifikasi. Batas minimum berlaku saat onboarding dan sebelum pengikatan sesi baru. Perubahan batas minimum tidak memutus percobaan aktif. Untuk sesi dengan attestasi, paket dan daftar sertifikat yang diizinkan diperiksa kembali selama pengerjaan. Pencabutan saat attestasi diverifikasi berlaku untuk penerbitan baru. Saat insiden mendesak cabut sesi terkait dan hentikan penerbitan baru.
6. POST mulai dan pindah memakai attempt 0. Seluruh operasi pengerjaan memakai ID percobaan terikat. Tanda tangan memakai ECDSA P-256 SHA-256 format DER atas baris UTF-8 berikut dengan LF tunggal, tanpa LF terakhir.

```text
CBT-1
<origin HTTPS kanonis tanpa garis miring akhir>
POST
<path persis, tanpa query atau fragmen>
<SHA-256 heksadesimal huruf kecil dari bita JSON yang benar-benar dikirim>
<detik Unix server>
<UUID nonce huruf kecil>
<UUID sesi klien>
<ID percobaan desimal>
```

Header X-CBT-Android, X-CBT-Nonce, X-CBT-Time dan X-CBT-Signature harus cocok. Tanda tangan Base64 standar. Jendela 90 detik. Rekaman nonce unik disimpan empat menit, di luar transaksi perubahan jawaban agar kesalahan validasi tidak dapat diulang dengan bukti yang sama. Setiap retry menggunakan nonce baru dan UUID jawaban yang tetap. CSRF dan cookie sesi Laravel tetap wajib.

## Pembatasan dan risiko

WebView menggunakan [listener WebKit dengan origin tertentu](https://developer.android.com/reference/androidx/webkit/WebViewCompat) dan memeriksa frame utama serta jalur. Pengalihan eksternal, popup, unduhan, akses lokal, mixed content, geolokasi dan pemilih berkas tidak diizinkan. Cookie pihak ketiga serta debugging WebView dinonaktifkan. JavaScript hanya memperoleh operasi terbatas. Sanitasi server dan CSP tetap penting karena halaman satu origin memiliki hak untuk memanggil jembatan.

Saat aktif, gunakan [FLAG_SECURE dan perlindungan overlay](https://developer.android.com/security/fraud-prevention/activities), keep-screen-on, mode imersif, penolakan navigasi kembali, penutupan tampilan saat jeda, deteksi sentuhan tertutup, layar padam, jendela terbagi, PiP dan lifecycle aktivitas/proses. Ledger insiden lokal dilindungi AES-GCM di Keystore dengan origin sebagai data tambahan. Ketika offline, layar ditutup dan klien menolak tanda tangan pengerjaan sampai antrean tersinkron dan server mengizinkan. Kehilangan fokus dicatat sebagai informasi. Pemulihan setelah penghentian aplikasi dapat memicu pemeriksaan pengawas. Saat selesai antrean dan alias kunci percobaan dibersihkan.

FLAG_SECURE memiliki batas perangkat dan versi OS. Tidak ada detektor tangkapan layar buatan. Tombol perangkat keras, overlay sistem, IME, kamera lain, root setelah verifikasi, perangkat dimodifikasi, emulasi, kompromi origin atau perangkat kedua tetap berisiko. Sinyal root dan emulator tidak menjadi tuduhan. Tampilan terbatas tidak menggantikan pengawasan manusia.

## Uji wajib sebelum rilis

Uji dengan APK bertanda tangan rilis pada beberapa tipe perangkat fisik. Rekam model umum, versi OS, WebView, hasil, waktu dan penguji tanpa menyimpan rantai sertifikat siswa. Uji login, QR dan izin ditolak, identitas salah, TLS gagal, reboot, rotasi, panggilan masuk, gesture Home dan Recent, layar padam, split-screen, PiP, sentuhan tertutup, tangkapan layar, perekaman, keyboard dan aksesibilitas. Matikan koneksi saat insiden, pulihkan, pastikan soal dan simpan tetap terblokir sampai pembukaan sah. Coba kode salah, pindah perangkat, kirim, dan verifikasi pelepasan pembatasan. Uji kunci TEE, StrongBox bila tersedia, versi lama, sertifikat lain, pencabutan, mode kompatibilitas dan DPC. Catat hasil terpisah dari instrumentasi emulator dan unit.
