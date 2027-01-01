# Server ujian

Monolit satu sekolah di Laravel 13, PHP 8.4+, MySQL InnoDB, Blade, Bootstrap 5 dan Vite. Gunakan [panduan pemasangan cPanel](../docs/DEPLOYMENT.md) untuk produksi. Langkah di bawah berlaku untuk instalasi lokal baru. Jangan menggunakan basis data yang berisi data sekolah.

## Perangkat kerja

- PHP CLI 8.4 dengan ekstensi sesuai composer.lock, termasuk pdo_mysql, curl, dom, fileinfo, gd dengan JPEG/PNG/WebP, intl, mbstring, openssl, sodium, zip dan ekstensi XML.
- Composer 2, MySQL 8.4, Node.js 24 dan npm untuk kompilasi frontend. Samakan versi PHP CLI dengan PHP server. Pastikan file CA OpenSSL dan curl benar.
- Buat skema utf8mb4 kosong, misalnya `school_cbt_local`, dan akun terbatas untuk skema itu. Gunakan akun, skema dan kata sandi terpisah untuk setiap lingkungan. Jangan memakai root MySQL sebagai akun web.

Di direktori `web` gunakan PowerShell, atau perintah serupa di shell pilihan.

```powershell
php -v
composer install --prefer-dist --no-interaction
composer check-platform-reqs
npm ci
npm run build
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Isi `.env` secara privat. Periksa APP_ENV=local, APP_DEBUG=false, APP_URL=http://127.0.0.1:8000, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME dan DB_PASSWORD. Periksa zona waktu, nama dan singkatan sekolah, logo, dua warna heksadesimal serta media lokal. Jalankan berikut hanya untuk instalasi kosong yang belum memiliki APP_KEY.

```powershell
php artisan key:generate
php artisan migrate
php artisan migrate:status
```

### Pilih data awal

- **Instalasi kosong**. Jalankan `php artisan cbt:admin admin.sekolah` di terminal interaktif dan masukkan nama serta sandi baru saat diminta. Tidak ada akun masuk bawaan. Pertahankan kebijakan STRICT. Siapkan [klien resmi](../docs/SECURITY.md) sebelum menjadwalkan ujian.
- **Simulasi lokal**. Pada skema baru tanpa akun, tetapkan `EXAM_STRICT_MODE=false`, `EXAM_ALLOW_REGULAR_BROWSER=true`, `MEDIA_DISK=local` dan jalankan `php artisan config:clear`. Jalankan `php artisan cbt:demo` sekali. Catat empat kredensial acak yang tampil di terminal privat. Perintah ditolak pada lingkungan di luar local/demo dan koneksi nonlokal. Jangan menjalankannya di produksi. Tidak perlu membuat administrator lagi.

```powershell
php artisan cbt:integrity
php artisan serve --host=127.0.0.1 --port=8000
```

Buka [halaman masuk lokal](http://127.0.0.1:8000/masuk). Gunakan profil peramban terpisah untuk mencoba beberapa peran sekaligus. Untuk pengujian jadwal, jalankan `php artisan schedule:run` sesuai waktu yang dibutuhkan dari terminal kedua. Di hosting gunakan cron setiap menit. Ulangi build Vite setelah mengubah CSS atau JavaScript. Gunakan berkas hasil build saat menguji kebijakan CSP.

## Verifikasi pengembangan

Siapkan `.env.testing` dari `.env.testing.example` untuk skema MySQL lain berakhiran `_test`. Isi akun khusus dengan akses terbatas pada skema uji kosong, lalu tetapkan kunci unik dengan `php artisan key:generate --env=testing`. Sesi shell tidak boleh memuat override DB atau APP_ENV lingkungan lain. PHPUnit memakai RefreshDatabase dan dapat membuat ulang seluruh tabel uji. Jangan menggunakan salinan basis data produksi.

```powershell
php artisan config:clear
php artisan test
php vendor/bin/pint --test
npm run build
php artisan view:cache
php artisan view:clear
```

Lihat [petunjuk laboratorium](../tests/README.md) untuk Playwright, pengujian serentak dan benchmark, serta [hasil QA](../docs/TESTING.md). Penyimpanan privat, arsip dan kredensial harus berada di luar document root dan kontrol versi.
