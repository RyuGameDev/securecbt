# Menjalankan pengujian lintas aplikasi

Gunakan basis data dan lokasi penyimpanan **terpisah**, dengan izin hanya pada skema sintetis. Jangan menyalin sandi asli, konfigurasi klien sekolah, contoh jawaban siswa atau basis data produksi. Kode pengujian browser dan beban hanya menerima URL HTTP numerik loopback. Jangan mengubah target menjadi server lain. Tes menciptakan akun, percobaan, jawaban, nilai dan log.

## Persiapan

1. Siapkan salinan bersih sesuai [petunjuk web](../web/README.md), termasuk composer install, npm ci dan npm run build di web. Untuk PHPUnit gunakan `web/.env.testing` dan `php artisan test`. Akhiran skema harus `_test`. Gunakan akun terpisah yang tidak dapat mengakses skema lain.
2. Untuk E2E dan beban gunakan masing-masing salinan lokal atau shell terpisah. Buat skema baru, misalnya `sekolah_e2e_test` dan `sekolah_load_test`. Atur .env khusus pada tiap salinan dengan APP_ENV=local, APP_DEBUG=false, APP_TIMEZONE=Asia/Jakarta, DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT, DB_DATABASE dan kredensial skema tersebut. Gunakan APP_KEY unik, SESSION_DRIVER=database, SESSION_ENCRYPT=true, SESSION_SECURE_COOKIE=false, CACHE_STORE=database, MEDIA_DISK=local, EXAM_STRICT_MODE=false dan EXAM_ALLOW_REGULAR_BROWSER=true. Biaya bcrypt yang diukur adalah 10. Jangan gunakan pengaturan laboratorium untuk produksi.
3. Tempatkan keluaran sementara pada direktori privat baru di luar proyek dan document root. File JSON dari `cbt:demo --json` memuat kredensial sekali tampil. Keluaran itu tidak boleh ditampilkan di log publik, diunggah, atau dimasukkan ke Git. Batasi akses direktori kepada penguji. Musnahkan kredensial, cache uji dan skema sintetis sesuai kebijakan laboratorium setelah selesai.
4. Pada direktori `tests` pasang dependensi melalui `npm ci`. Untuk E2E pasang Chromium dengan `npx playwright install chromium`. Gunakan Node.js 24 dan ekstensi PHP sesuai server. Perintah contoh berikut memakai PowerShell 7.

## Playwright

Siapkan APP_URL=http://127.0.0.1:8101 di web. Gunakan koneksi MySQL terpisah dan instalasi kosong. Mulai terminal pertama di `web`. Gunakan lokasi privat yang sama pada kedua terminal. Variabel `$privateLab` di bawah dibuat sekali per laboratorium.

```powershell
$privateLab = Join-Path $HOME 'cbt-uji-e2e'
New-Item -ItemType Directory -Path $privateLab -ErrorAction Stop
php artisan config:clear
php artisan migrate --no-interaction
php artisan cbt:demo --json --no-ansi > "$privateLab/akun.json"
if ($LASTEXITCODE) { throw 'Data E2E gagal dibuat' }
php artisan serve --host=127.0.0.1 --port=8101
```

Di terminal kedua mulai dari `tests`.

```powershell
$privateLab = Join-Path $HOME 'cbt-uji-e2e'
$env:CBT_ACCOUNTS = "$privateLab/akun.json"
$env:CBT_URL = 'http://127.0.0.1:8101'
$env:CBT_E2E_WRITE = 'synthetic'
$env:CBT_REPORT = "$privateLab/laporan"
$env:CBT_STUDENT = '1'
npm run e2e
```

Tes tata letak dapat dijalankan sendiri melalui `npm run e2e -- layout.spec.mjs`. Pemeriksaan memuat 31 halaman, empat lebar layar, HTTP, galat JavaScript, pelanggaran CSP yang teramati dan axe-core. Foto layar dan hasil JSON bersifat opsional melalui CBT_REPORT. Gunakan hanya data sintetis. Uji alur menulis soal, jadwal dan hasil. Pilih indeks siswa yang berhak dalam kelas pertama, 1–16, dan ganti indeks bila percobaan tertinggal karena tes dihentikan. Gunakan skema baru untuk uji ulang yang identik. Judul jadwal E2E dapat berulang. Hindari menjalankan beberapa salinan pada skema atau direktori laporan yang sama.

## Konkurensi dan beban HTTP

Siapkan instalasi uji beban dengan URL http://127.0.0.1:8110, empat port tersedia mulai 8110 serta DB_DATABASE berakhiran `_load_test`. Gunakan akun MySQL khusus selain root dengan sandi dan akses status server lokal yang sesuai. Jangan memulai server sendiri. Skrip menyiapkan dan menghentikan proses anaknya. Gunakan akun sistem terpisah bila komputer digunakan bersama. Mulai dari direktori `web`.

```powershell
$privateLab = Join-Path $HOME 'cbt-uji-beban'
New-Item -ItemType Directory -Path $privateLab -ErrorAction Stop
$env:CBT_URL='http://127.0.0.1:8110'
$env:CBT_ACCOUNTS="$privateLab/akun.json"
$env:CBT_STATS="$privateLab/mysql.json"
$env:CBT_RESULT="$privateLab/hasil.json"
$env:CBT_WORKERS='4'
php artisan config:clear
php artisan migrate --no-interaction
php artisan cbt:demo --load --json --no-ansi > $env:CBT_ACCOUNTS
if ($LASTEXITCODE) { throw 'Data beban gagal dibuat' }
php artisan view:cache
```

Buat file `mysql.json` privat sesuai koneksi skema khusus di atas. Nama properti harus persis `host` (127.0.0.1), `port` (angka), `database`, `user` dan `password`. Isi langsung melalui penyunting lokal, jangan menuliskan sandi di baris perintah. Pada Windows dengan php_opcache.dll yang tersedia tetapi belum dimuat, tetapkan `$env:CBT_LOAD_OPCACHE='1'`. Periksa nilai `opcache` di hasil. Tetapkan `CBT_PHP` hanya bila PHP CLI harus memakai jalur khusus.

```powershell
Set-Location ../tests
node load/races.mjs
if ($LASTEXITCODE) { throw 'Uji serentak gagal' }
npm run load -- 30 100 300 500
if ($LASTEXITCODE) { throw 'Periksa hasil dan kondisi laboratorium' }
```

Jalankan awalnya dengan 30 peserta saja bila kapasitas mesin terbatas. Satu pelaksanaan dapat menerima subset dari empat jumlah yang disediakan. Tiap peserta dapat memiliki paling banyak sepuluh percobaan di data uji ini. Gunakan file hasil dan skema baru untuk putaran independen. Skrip berhenti pada kegagalan tahap atau memori tersedia yang sangat rendah. Hentikan bila mengganggu pekerjaan lain. Bila proses dihentikan paksa, periksa sisa proses milik pengujian dan cache sementara `web/bootstrap/cache/cbt-test-*` yang dapat berisi rahasia lokal.

Gunakan [laporan kinerja](../docs/PERFORMANCE.md) untuk batas interpretasi, [hasil QA](../docs/TESTING.md) untuk cakupan dan [matriks perangkat](../docs/DEVICE_CHECKLIST.md) untuk pengujian manual. Hanya pengujian lingkungan yang benar-benar dikuasai serta diizinkan yang boleh dilanjutkan.

## Skenario bertahap

Siapkan skema beban baru dan jalur hasil privat seperti di atas. Jalankan perintah berikut dari direktori tests pada PowerShell. Untuk mengisolasi hasil, tiap ukuran dapat dijalankan sendiri dengan skema berbeda.

```powershell
$env:CBT_LOAD_PROFILE = 'paced'
try {
    npm run load -- 30 100
    if ($LASTEXITCODE) { throw 'Periksa hasil skenario bertahap' }
} finally {
    Remove-Item Env:CBT_LOAD_PROFILE -ErrorAction SilentlyContinue
}
```

Profil ini menyelingi kedatangan siswa, memberi waktu membaca dan turut memeriksa koneksi selama pengerjaan. Bandingkan [laporan bertahap](results/benchmark-paced.json) dengan pengujian lonjakan di atas.
