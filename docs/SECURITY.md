# Kebijakan dan gerbang akses ujian

## Kepercayaan

Server memeriksa kredensial, akun aktif, empat peran, versi autentikasi, pergantian sandi awal, penugasan dan hubungan objek. Sesi Laravel dirotasi saat masuk dan perubahan sandi. Di produksi gunakan satu origin HTTPS di akar host, tanpa alias, dengan cookie Secure, HttpOnly, SameSite Lax atau Strict, sesi terenkripsi dan debug nonaktif. Gunakan HTTPS juga saat berlatih dengan data pribadi. Satu sekolah dapat memakai satu IP keluar. Pembatasan masuk memiliki jatah per akun serta gabungan akun dan IP, disertai plafon jaringan. Batas operasi ujian berlaku per akun dan aksi.

Aset Vite dilayani lokal. CSP membatasi skrip, frame, koneksi, formulir dan sumber daya. Gaya inline diperlukan untuk tema dan tata letak rumus. Uji setiap penambahan editor dan format impor terhadap XSS. Teks biasa melalui escaping Blade. HTML kaya melalui daftar izin server. Berkas soal disajikan lewat pemeriksaan relasi dan versi. Jangan memetakan penyimpanan privat ke direktori publik.

## Batas keamanan

| Mode | Syarat |
|---|---|
| STRICT | Android dengan tantangan dan attestasi sah atau profil SEB resmi yang telah disetujui. Tolak jika bukti gagal. |
| COMPATIBILITY | Klien terverifikasi atau, hanya jika diizinkan server, kunci Android yang disetujui satu kali oleh pengawas. Mode terbatas tetap menuntut bukti kepemilikan, tidak membuktikan identitas aplikasi atau boot. |
| PRACTICE | Peramban biasa hanya bila administrator dan konfigurasi server mengizinkan. Pemantauan JavaScript dapat terganggu atau dinonaktifkan. |

EXAM_STRICT_MODE=true memaksa STRICT. Bila false, administrator memilih minimum dari mode yang diizinkan server. EXAM_ALLOW_REGULAR_BROWSER=false meniadakan latihan di peramban. Tidak ada perpindahan otomatis. Guru memilih mode setiap draf, diperiksa kembali saat menjadwalkan dan memulai. Gunakan jendela pemeliharaan untuk mengganti konfigurasi server. Memperketat batas ketika ada percobaan di bawah batas baru dapat memutus akses. Antarmuka administrator menolak perubahan tersebut saat jadwal masih aktif.

## Percobaan

Peserta tanpa percobaan diproyeksikan sebagai NOT_STARTED. Saat mulai, transaksi mengunci siswa, membaca jadwal dengan kunci bersama, lalu mengunci peserta dan percobaan. Indeks unik membatasi satu percobaan aktif per siswa. Policy, versi, urutan, bobot dan jam server disalin. HMAC atas ID sesi mengikat sesi login ke percobaan. Kredensial Android atau SEB dipasangkan dengan satu percobaan, akun dan ujian.

| Dari | Ke | Syarat |
|---|---|---|
| NOT_STARTED | IN_PROGRESS | Jadwal, token bila digunakan, pendaftaran, aturan dan bukti klien |
| IN_PROGRESS | LOCKED | Aturan kejadian atau keputusan pengawas |
| LOCKED | IN_PROGRESS | Persetujuan pengawas atau kode sah untuk generasi saat ini |
| IN_PROGRESS | SUBMITTED | Konfirmasi dan transaksi finalisasi |
| IN_PROGRESS atau LOCKED | EXPIRED | Tenggat di server, melalui perintah terjadwal atau saat akses |
| LOCKED | INVALIDATED | Pengawas ditugaskan, nomor peserta, konfirmasi dan alasan |

Saat terkunci, hanya kerangka tanpa soal, laporan kejadian, pembukaan, dan pemeriksaan koneksi tersedia pada jalur pengerjaan. Semua akses soal, urutan, media, simpan, dan kirim ulang melewati AttemptGateway. Autosave memakai revisi dan UUID. Kiriman dengan revisi lama ditolak. Transaksi pengumpulan berulang mengembalikan bukti yang sama. Tidak ada jawaban baru setelah tenggat. Hasil siswa melalui izin publikasi terpisah. Pengawas tidak memiliki akses peran ke jawaban atau nilai.

## Tanggapan insiden

- Sinyal fokus, jaringan, dan keterlambatan heartbeat memerlukan pemeriksaan. Kehilangan fokus saja tidak mengunci.
- Pada peramban, durasi halaman tersembunyi dilaporkan saat kembali. Bawaan 5 detik per kejadian dan dua kejadian per generasi. Jeda 3 detik menyaring duplikasi. Ambang 0 kali menonaktifkan penguncian otomatis jenis itu. Jam klien pada sinyal ini hanya indikasi.
- Layar terbagi, PiP, layar padam, perpindahan aplikasi, latar belakang, dan sentuhan tertutup pada Android dapat mengunci segera. Bedakan panggilan masuk dan gangguan sistem dari tindakan sengaja. Klasifikasi adalah pemicu tinjauan, bukan keputusan akademik.
- Kode delapan digit berasal dari random_int. Yang disimpan adalah verifier satu arah terikat konteks dan kunci server. Masa berlaku sampai lima menit atau tenggat yang lebih awal. Lima upaya per menit per akun dan jenis aksi. Penggantian mencabut kode lama. Percobaan dan kode dikunci dalam transaksi. Catatan pengawas menyimpan alasan, log audit hanya metadata tindakan.
- Pindah sesi mengunci, mencabut kredensial lama, menaikkan generasi dan memutus ikatan lama. Peserta masuk lagi, membuktikan klien yang masih memenuhi kebijakan dan menggunakan kode pindah. Pengawas memeriksa lalu membuka kunci secara terpisah. Login ulang, instalasi ulang atau pemuatan ulang saja tidak memulihkan akses.
- Tambahan waktu memerlukan izin pada ujian dan alasan. Batas 30 menit per persetujuan, total 60 menit per percobaan, diberikan sebelum kedaluwarsa. Tenggat pribadi bisa melampaui jadwal. Jangan menutup ruang atau mempublikasikan hasil sebelum semua percobaan diselesaikan.
- Pengawas dapat membatalkan percobaan terkunci. Data lama dipertahankan untuk audit dan tidak dihitung dalam kesempatan. Percobaan baru tetap harus memenuhi jadwal serta batas keterlambatan. Utamakan pemulihan sesi yang sama.

## Operasi

Jaga APP_KEY, konfigurasi server, kunci SEB, token Telegram, database, keystore dan cadangan di luar Git dan webroot. Terapkan hak minimum dan autentikasi ganda pada cPanel. Matikan penyimpanan badan permintaan, kuki, header tanda tangan dan kredensial di reverse proxy, profiler, APM atau log web. Jangan menyalin data rahasia ke alasan atau catatan. Rotasi APP_KEY dapat memutus sesi dan akses nilai terenkripsi. Rencanakan migrasi dengan cadangan dan uji pemulihan. Gunakan [model ancaman](THREAT_MODEL.md) untuk peninjauan, khususnya sesudah pembaruan klien dan library.

Rujukan implementasi meliputi [sesi Laravel](https://laravel.com/docs/13.x/session), [otorisasi](https://laravel.com/docs/13.x/authorization), [CSRF](https://laravel.com/docs/13.x/csrf), [transaksi](https://laravel.com/docs/13.x/database#database-transactions), [panduan manajemen sesi OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html), [protokol Android](ANDROID.md) dan [SEB](SEB.md).
