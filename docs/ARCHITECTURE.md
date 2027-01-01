# Arsitektur aplikasi

Satu instalasi melayani satu sekolah. Identitas berasal dari konfigurasi server. Monolit Laravel 13 memakai PHP 8.4, MySQL 8.4 InnoDB, sesi dan cache basis data. Vite mengemas Bootstrap, ikon, font, editor dan KaTeX ke aset lokal. Server cukup menjalankan PHP per permintaan dan cron per menit. Tidak diperlukan proses Node, worker, Redis, VPS atau WebSocket pada produksi.

## Batas kepercayaan
1. Web, WebView Android, dan SEB menggunakan HTTPS ke satu origin. Laravel mengendalikan sesi, CSRF, validasi dan kebijakan akses. Kredensial implementasi klien melengkapi sesi siswa. Bukti aplikasi tidak menggantikan autentikasi pengguna.
2. Pengontrol HTTP hanya menghubungkan form, layanan, policy dan presentasi. Data tabular memakai query terikat, proyeksi kolom eksplisit dan pagination. Eloquent dipakai pada aggregate yang memerlukan policy. Transaksi dan konsistensi dikelola layanan domain.
3. Penugasan guru mengikat guru, mata pelajaran, kelas dan semester. Penugasan pengawas melekat pada sesi ujian. Keanggotaan kelas mempunyai riwayat. Peserta ditetapkan saat penerbitan dan mengacu ke pendaftaran, sehingga kelas pada hasil lama tetap jelas.
4. Versi soal diterbitkan secara append-only. Kisi-kisi membatasi pemilihan acak. Server menyimpan versi, urutan, bobot, batas waktu dan kebijakan pada percobaan. Klien menerima hanya materi soal yang sedang diakses.
5. Gerbang pengerjaan memeriksa konteks siswa dan klien, termasuk untuk media. Satu baris percobaan mengurutkan autosave, kunci, pengumpulan dan kedaluwarsa. Penilaian menggunakan versi yang ditetapkan. Publikasi terpisah dari koreksi.
6. Penyimpanan privat adalah standar. Proksi media memeriksa hubungan berkas dengan soal. Penyedia Telegram hanya untuk media yang telah disetujui. Laporan dan kredensial awal tidak memakai penyimpanan publik.

## Keputusan operasional
Jam server dengan zona waktu sekolah adalah acuan. Setel waktu host menggunakan sinkronisasi waktu penyedia dan jangan mengubah zona saat tahun ajaran berjalan. Waktu disimpan sebagai DATETIME dalam zona sekolah. Gunakan zona Indonesia tanpa pergantian waktu musim. Heartbeat dan polling diberi jeda, tidak dipakai untuk menghukum gangguan jaringan. Cron menutup percobaan terlambat, dan permintaan berikutnya dapat melakukan finalisasi bila cron tertunda.

Blade tetap digunakan untuk alur administrasi agar ukuran JavaScript kecil. Editor dan matematika dimuat sesuai kebutuhan. Pola navigasi, tabel, pengelolaan kategori dan pratinjau mengacu pada [demo Moodle](https://moodle.org/demo/), [Boost di sandbox](https://sandbox.moodledemo.net/), [Quiz](https://docs.moodle.org/en/Quiz_activity) dan [Question banks](https://docs.moodle.org/en/Question_bank). Proyek ini berdiri sendiri.

## Rujukan teknis
- [Rilis Laravel](https://laravel.com/docs/13.x/releases), [sesi](https://laravel.com/docs/13.x/authentication), [otorisasi](https://laravel.com/docs/13.x/authorization), [penguncian](https://laravel.com/docs/13.x/queries#pessimistic-locking) dan [Vite](https://laravel.com/docs/13.x/vite)
- [InnoDB locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html), [Bootstrap 5](https://getbootstrap.com/docs/5.3/getting-started/vite/), [tipe sel PhpSpreadsheet](https://phpspreadsheet.readthedocs.io/en/latest/topics/accessing-cells/)

Dokumen ini mendefinisikan rancangan. Lihat PROGRESS.md dan TESTING.md untuk cakupan yang terverifikasi.
