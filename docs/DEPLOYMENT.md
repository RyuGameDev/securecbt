# Pemasangan di shared hosting cPanel

Dokumen ini berlaku untuk paket cPanel yang memenuhi persyaratan di bawah, termasuk bila sekolah mempertimbangkan AnymHost atau ArenHost. Ketersediaan fitur, batas CPU, akun MySQL, jumlah proses serentak, interval cron, kuota disk dan bantuan pemulihan harus diperiksa pada paket yang benar-benar dipesan. Belum ada pengujian pada infrastruktur kedua penyedia.

## Pemeriksaan sebelum memilih paket

| Kebutuhan | Pemeriksaan |
|---|---|
| PHP | Proyek menetapkan PHP ^8.4. Gunakan versi dan ekstensi yang cocok dengan composer.lock, baik pada web maupun CLI. Lokal memakai PHP 8.4.29 |
| Ekstensi | ctype, curl, dom, fileinfo, filter, gd dengan JPEG, PNG dan WebP, hash, iconv, intl, mbstring, openssl, pcre, PDO, pdo_mysql, session, simplexml, sodium, tokenizer, xml, xmlreader, xmlwriter, zip, zlib. Periksa juga `composer check-platform-reqs --no-dev` |
| Database | MySQL 8.4 InnoDB yang telah diuji. Gunakan utf8mb4, penguncian transaksi, JSON, foreign key, mode ketat dan jam server benar. Varian produk lain perlu verifikasi terpisah |
| Web | Origin HTTPS khusus di akar subdomain, sertifikat dan rantai tepercaya, rewrite ke index.php, dukungan header kustom dan akses berkas privat di luar document root |
| Operasi | Cron setiap menit, ruang untuk cadangan, cache, ekspor dan log, kanal terminal privat atau bantuan penyedia untuk migrasi dan pengaturan awal |
| Koneksi | HTTPS keluar untuk trust Android dan bila disetujui, Telegram. Pastikan DNS, CA, OpenSSL dan waktu sistem benar |
| Sumber daya | Mulai pengujian dengan memory_limit 256–512 MiB per proses sesuai paket, input maksimal cukup untuk pemilihan massal, OPcache aktif, waktu eksekusi mencukupi untuk XLSX, PDF dan gambar. Uji batas aktual dengan kohor lokal dan staging |

Atur `upload_max_filesize` dan `post_max_size` sesuai kebutuhan. Contoh awal 12M dan 16M untuk gambar 5 MiB, atau 68M dan 72M bila operator benar-benar mendistribusikan APK hingga batas 64 MiB. Pertimbangkan pembatasan proxy dan ModSecurity. Untuk form dengan bank besar, uji `max_input_vars` minimal 3000 lalu sesuaikan dengan ukuran kisi-kisi. Jangan menonaktifkan firewall secara menyeluruh. Izinkan hanya header dan rute yang telah diperiksa.

## 1. Siapkan rilis bersih

Pilih arsip cPanel siap unggah yang berisi `web/vendor` dan `web/public/build` atau buat dari arsip sumber yang bersih. **Jangan unggah direktori kerja pengembangan** yang berisi rahasia, basis data demo, cache, berkas uji dan data lokal.

Pada mesin build gunakan PHP dan ekstensi yang sesuai target. Pasang [Composer 2 dari situs resmi](https://getcomposer.org/download/) dengan verifikasi pemasang. Pasang Node.js versi LTS yang cocok dengan Vite dan npm. Jalankan di salinan bersih direktori web.

```sh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
composer audit --no-dev
npm ci
npm run build
```

Sertakan lockfile, `vendor`, `public/build/manifest.json` dan seluruh aset bernama hash. Bila tersedia Composer pada hosting, instalasi vendor dapat dikerjakan di sana. Jangan menggunakan `composer update` atau mengabaikan persyaratan platform saat memasang rilis. Jangan memindahkan cache konfigurasi atau Blade antarserver. Tidak diperlukan npm, Node.js, Redis, worker antrean atau WebSocket di produksi.

Keluarkan `.env` nyata, `auth.json`, `node_modules`, `.git`, sesi, log, cache hasil kompilasi, berkas hot Vite, APK debug, dump dan aset pribadi. Buat `storage/app/private`, `storage/framework/cache/data`, `storage/framework/sessions`, `storage/framework/views`, `storage/logs` dan `bootstrap/cache` bila belum ada. Jaga pemilik direktori sesuai akun PHP. Berikan izin tulis hanya pada direktori yang dibutuhkan. Umumnya gunakan 0750 untuk direktori privat, 0640 untuk file privat dan 0600 untuk rahasia jika model akun mendukungnya. Hindari 0777.

## 2. Letak direktori dan HTTPS

1. Unggah arsip ke direktori privat dan ekstrak, misalnya ke `/home/akun/cbt` sehingga terdapat `/home/akun/cbt/web/artisan`. Aktifkan tampilan file tersembunyi di File Manager agar `.htaccess` dan `.env.example` ikut.
2. Di [Domains cPanel](https://docs.cpanel.net/cpanel/domains/domains/) pilih subdomain seperti `ujian.sekolah.sch.id` dengan document root tepat pada `/home/akun/cbt/web/public`. Bila penyedia hanya mengizinkan lokasi tertentu, gunakan jalur alternatif di bawah. Pastikan tidak ada domain lain yang menyajikan folder induk privat.
3. Aktifkan sertifikat, pengalihan HTTP ke HTTPS di server web dan pilih PHP yang tepat. Jangan meletakkan API atau aplikasi lain pada origin ujian. Origin di APP_URL harus persis sama dengan permintaan, tanpa subfolder. Periksa penerusan HTTPS oleh penyedia. Jangan memercayai semua proxy atau mengabaikan galat TLS.
4. Matikan penjelajahan direktori dan tampilan galat PHP. Gunakan cache statis untuk aset hasil Vite, nonaktifkan cache halaman dinamis, sesi, media soal dan respons ujian di CDN atau proxy.

**Alternatif jika public_html tetap.** Contoh ini mengasumsikan domain khusus, `/home/akun/public_html` dan `/home/akun/cbt/web` sebagai direktori saudara dan tidak ada situs lain yang akan tertimpa. Salin hanya **isi** `web/public` termasuk `.htaccess` ke `public_html`. Gunakan [index alternatif](../deploy/cpanel/index.php) sebagai `public_html/index.php`. Berkas tersebut memuat autoloader dan aplikasi dari lokasi privat serta menetapkan jalur publik yang sebenarnya. Sesuaikan variabel `$private` jika susunan direktori berbeda. Salin aset baru setiap pembaruan, pertahankan salinan branding di web/public untuk CLI. Tidak diperlukan symlink. Jika open_basedir melarang PHP membaca direktori privat, minta penyesuaian penyedia. Jangan memindahkan .env atau vendor ke area publik.

## 3. Konfigurasi

Di menu Manage My Databases atau MySQL Databases buat skema dan akun privat. Gunakan nama lengkap termasuk prefiks akun cPanel, sandi unik dan host yang diberikan penyedia. Gunakan akun migrasi terbatas pada skema aplikasi untuk CREATE, ALTER, INDEX, REFERENCES, DROP bila diperlukan dalam perubahan terencana, dan hak baca tulis data. Akun web sehari-hari cukup SELECT, INSERT, UPDATE dan DELETE pada skema aplikasi. Hindari akun root, hak global dan akses publik MySQL. Untuk MySQL nonlokal gunakan jaringan tepercaya dan konfigurasi TLS penyedia.

Salin `web/.env.example` ke `web/.env` hanya untuk instalasi baru. Masukkan identitas resmi, URL, setelan DB dan sekolah. Berikut perubahan penting pada contoh, dengan asumsi zona WIB.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ujian.sekolah.sch.id
APP_TIMEZONE=Asia/Jakarta
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_COOKIE=ujian_sekolah_session
CACHE_STORE=database
QUEUE_CONNECTION=sync
MEDIA_DISK=local
TELEGRAM_MEDIA_APPROVED=false
EXAM_STRICT_MODE=true
EXAM_ALLOW_REGULAR_BROWSER=false
ANDROID_ALLOW_SUPERVISED_KEYS=false
LOG_CHANNEL=daily
LOG_DAILY_DAYS=14
```

Ganti nilai SCHOOL_NAME, SCHOOL_SHORT_NAME, APP_NAME, SCHOOL_NPSN, SCHOOL_ADDRESS, SCHOOL_ADMIN_LABEL dan dua warna enam digit. Gunakan tanda kutip untuk kode warna dengan pagar. Letakkan logo tepercaya di `public/branding` dan atur SCHOOL_LOGO ke nama seperti `/branding/lambang.png`. Periksa kontras dan dokumen cetak. Gunakan zona sekolah seperti Asia/Makassar atau Asia/Jayapura jika sesuai. Pilih kebijakan retensi, akses klien dan distribusi sesuai [panduan administrator](ADMIN_GUIDE.md). Pastikan BCRYPT_ROUNDS sesuai pengukuran keamanan dan kapasitas. Jangan menyalin biaya hashing pengujian ke produksi tanpa peninjauan.

## 4. Inisialisasi dan validasi

Gunakan terminal privat di `web`. Periksa `php -v` dan `php -m`. Ganti `php` dengan jalur biner CLI dari penyedia bila perlu. Buat kunci hanya sekali pada instalasi kosong. Simpan di brankas terpisah sebelum menerima data.

```sh
php artisan key:generate --force
php artisan migrate --force
php artisan migrate:status
php artisan cbt:admin admin.sekolah
php artisan cbt:media check
php artisan cbt:integrity
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan schedule:list
```

Perintah admin meminta nama serta sandi tersembunyi sepanjang minimal 14 karakter dan maksimal 72 bita. Ganti nama akun contoh. Jangan menjalankan demo, seeder, PHPUnit, benchmark, migrate:fresh atau key:generate pada instalasi berisi data. ADMIN awal juga dapat dibuat oleh operator pada salinan Laravel terisolasi di komputer yang diizinkan dengan koneksi privat ke skema target. Jika hosting tidak memberi SSH dan tidak ada koneksi privat, minta penyedia menjalankan langkah interaktif atau siapkan **instalasi produksi kosong** pada infrastruktur tepercaya dengan versi sama, migrasi dan akun admin sendiri, lalu impor salinan awal terenkripsi melalui phpMyAdmin ke target kosong. Uji dahulu di staging. Jangan membuat installer publik atau mengirimkan sandi melalui cron.

Untuk Android resmi, selesaikan penandatanganan dan daftar izin sesuai [panduan Android](ANDROID.md), lalu jalankan `php artisan cbt:android-trust`. Untuk SEB, ikuti [prosedur konfigurasi resmi](SEB.md). Mode ketat tidak akan membuka soal tanpa klien yang berhasil diverifikasi. Periksa sebelum menjadwalkan.

## 5. Cron

Gunakan [Cron Jobs cPanel](https://docs.cpanel.net/cpanel/advanced/cron-jobs/) untuk [penjadwal Laravel](https://laravel.com/docs/13.x/scheduling). Jadwalkan setiap menit. Contoh pada crontab penuh berikut memerlukan penyesuaian nama akun dan lokasi CLI.

```cron
* * * * * cd /home/akun/cbt/web && /usr/local/bin/php artisan schedule:run >> /home/akun/cbt/web/storage/logs/cron.log 2>&1
```

Pada cPanel yang memisahkan kolom waktu, masukkan hanya bagian perintah setelah kelima bintang. Lindungi dan rotasi cron.log agar tidak memenuhi penyimpanan. Periksa batas frekuensi dan hak menjalankan proses PHP CLI turunan. Pantau `Kesehatan sistem`, periksa pembaruan waktu cron dan hasil masing-masing pekerjaan, termasuk finalisasi, kebersihan kredensial dan kepercayaan Android. Indikator waktu saja tidak menjamin semua tugas sukses. Pengumpulan malas saat permintaan berikutnya membantu saat cron terlambat. Jika cron dibatasi, ukur penundaan dan atasi bersama penyedia sebelum menjanjikan jadwal.

## 6. Uji penerimaan, pembaruan dan pemulihan

- Dari jaringan eksternal yang disetujui buka `/masuk`, `/aplikasi` dan `/identitas-sekolah`. Periksa branding, HTTPS, header keamanan, cookie, cache privat, respons login dan aset. Uji rute yang memerlukan login dengan serta tanpa akun yang sah.
- Pastikan `/.env`, `/vendor/autoload.php`, `/composer.json`, `/artisan`, `/storage/logs/laravel.log` dan direktori privat menghasilkan 403 atau 404 dan tidak mengembalikan isi berkas. Periksa juga semua domain yang berbagi akun hosting. Paket harus ditolak bila sumber privat dapat dibaca.
- Periksa [cadangan](BACKUP_RESTORE.md), media, jam, konfigurasi Android dan SEB, lalu jalankan [pilot bertahap](PILOT.md). Uji beban hanya di staging yang mendapat izin tertulis pemilik dan penyedia.
- Untuk pembaruan, pastikan tidak ada ujian aktif. Cadangkan data dan rilis lama, uji pemulihan, susun rilis bersih pada jalur baru, masuk pemeliharaan, pertahankan .env termasuk APP_KEY dan storage privat. Jalankan migrasi setelah memeriksa SQL dan kompatibilitas, perbarui cache konfigurasi, rute dan tampilan. Cocokkan aset dan branding publik, muat ulang OPcache lewat fasilitas penyedia jika perlu. Aktifkan aplikasi dan periksa login, status, ekspor dan jadwal cron.
- Untuk rollback, hentikan penulisan baru dan amankan keadaan terkini. Bila skema kompatibel, aktifkan kembali rilis sebelumnya dengan konfigurasi dan aset yang tepat. Bila tidak, pulihkan snapshot ke target berbeda, rekonsiliasi transaksi setelah snapshot dan minta persetujuan sebelum perubahan target. Jangan menjalankan rollback skema secara membabi buta.
- Lihat juga [deployment Laravel](https://laravel.com/docs/13.x/deployment). Arsip siap unggah tetap memerlukan konfigurasi, administrator, pengujian hosting dan pengesahan sekolah.
