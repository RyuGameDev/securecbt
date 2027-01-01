# Pengujian dan kriteria penerimaan

**Versi web 0.1.0-dev, klien Android 1.0.0.** Hasil berikut berasal dari laboratorium lokal dengan data sintetis. Pengujian pada perangkat sasaran dan infrastruktur sekolah masih menjadi syarat untuk mengambil keputusan pilot.

## Hasil otomatis

| Pemeriksaan | Hasil teramati | Cara mengulang |
|---|---|---|
| Laravel dan MySQL | 65 tes lulus dengan 1.130 asersi. Pint lulus. | [Persiapan web](../web/README.md), `php artisan test`, `php vendor/bin/pint --test` |
| Aset dan tampilan | Vite serta kompilasi Blade berhasil. | `npm ci`, `npm run build`, `php artisan view:cache` |
| Chromium dan Playwright | 7 tes lulus termasuk empat peran, pengerjaan dan koreksi. | [Petunjuk E2E](../tests/README.md) |
| Permintaan serentak | Dua sesi klien diuji pada mulai, simpan, kunci, buka dan kumpulkan. Satu percobaan, satu versi jawaban, satu penyerahan. | `node load/races.mjs` dari direktori tests |
| Beban | 30, 100, 300 dan 500 siswa dalam lonjakan. 30 dan 100 pada kedatangan bertahap. Lonjakan 500 melampaui toleransi aplikasi. | [Metrik dan batas interpretasi](PERFORMANCE.md) |
| Android | 11 tes JVM lulus. Lint debug mencatat 0 galat dan 11 peringatan. Build debug, instrumentasi, QA dan release berhasil. | [Panduan Gradle](../android/README.md) |
| Dependensi | Saat pengujian, `composer audit --locked` serta `npm audit` pada web dan tests tidak melaporkan advisori. | Ulangi saat setiap rilis dan tinjau advisori baru. |

Laboratorium menggunakan Windows, PHP 8.4.29, MySQL 8.4.13, Node.js 24, JDK 17 dan SDK Android API 36. Gunakan kredensial tersendiri untuk setiap skema. Sejumlah tes membangun ulang tabel. Jangan jalankan pada basis data sekolah. Mesin, versi, biaya hash dan parameter beban memengaruhi hasil.

## Matriks regresi web

| Area | Berkas tes di web/tests | Hal yang diperiksa |
|---|---|---|
| Lingkungan dan akun | PhpExtensionsTest, AccessTest, SchoolEnvironmentTest | Ekstensi, konfigurasi sekolah, autentikasi, sandi, peran dan pembatasan akses |
| Akademik | ImportTest | Impor 500 siswa, identitas teks dengan nol awal, duplikasi, riwayat kelas, staf, penugasan dan kartu |
| Bank soal | QuestionBankTest, ExchangeTest | Editor, sanitasi HTML, gambar soal dan opsi, format berkas, rumus, hak lihat, versi dan pertukaran format yang didukung |
| Pengerjaan | ExamEngineTest, SessionScheduleTest, RecoveryTest | Penjadwalan, peserta, percobaan, urutan tetap, opsi acak, penyimpanan, pemulihan, tenggat server dan finalisasi |
| Hasil | ScorerTest, GradingTest | Tujuh tipe soal, bobot, kredit parsial, koreksi esai, konflik perubahan, publikasi, analisis dan unduhan XLSX, CSV dan PDF |
| Sesi | SecurityTest, TrafficTest | Akses lintas pengguna, kebijakan, kunci, sesi ganda, batas laju, kode satu kali, kedaluwarsa, pembukaan dan audit |
| Klien | AndroidProtocolTest, SebTest | Bukti perangkat dan tanda tangan sintetis, pemeriksaan waktu dan pengulangan, konfigurasi, permintaan SEB serta penolakan akses tanpa konteks sah |
| Operasi | MonitorTest, OperationsTest | Penugasan pengawas, laporan, pemindahan media, pemulihan lokal, HTTP Telegram tersimulasi, status dan distribusi |

Periksa asersi langsung di [tes aplikasi](../web/tests) saat mengubah sebuah aturan. Tes protokol dengan sertifikat atau header yang dibuat dalam laboratorium hanya memeriksa keputusan server. Tidak ada klaim keamanan mutlak atau sertifikasi eksternal.

## Pengalaman pengguna

Playwright menguji sesi, CSRF dan pemisahan hak, lalu menggunakan akun sintetis terpisah untuk membuat soal dengan gambar dan rumus, menjadwalkan ujian, menjawab, menyimulasikan kehilangan koneksi, memutus respons sesudah server berhasil menyimpan, memulihkan simpan secara idempoten, memuat ulang, mengunci dan membuka akses, menilai esai, memublikasikan dan mengunduh nilai. Nilai akhir yang diperiksa adalah 100.

Tata letak diperiksa pada 31 halaman/konteks di lebar 360, 768, 1.366 dan 1.920 piksel. Pada [124 pengukuran](../tests/results/layout.json), tidak ditemukan luapan halaman melewati toleransi 1 piksel. Axe-core memeriksa kelompok aturan WCAG 2.0 dan 2.1 tingkat A dan AA pada dua lebar, ditambah tujuh soal dan bukti pengumpulan. Tidak ada pelanggaran yang terdeteksi pada lingkup tersebut. Pengujian otomatis tetap perlu dilengkapi navigasi keyboard, pembaca layar, pembesaran, berbagai masukan, teks panjang, perubahan orientasi serta pengamatan guru dan siswa.

## Ekspor untuk guru dan pengawas

Dua laporan dan sebuah CSV diunduh lewat akun guru dan pengawas pada server demo. Pembacaan terpisah menggunakan pustaka spreadsheet memeriksa lima lembar nilai dan empat lembar berita acara. Tujuh belas NIS dan NISN berawalan nol, data kehadiran, skor per siswa, 13 peserta remedial, rata-rata 65,69 dan median 66,67 cocok dengan data contoh. Pemeriksaan juga memverifikasi tipe angka, daftar siswa, nihil rumus atau galat sel tak terduga dalam rentang contoh, serta kecocokan nilai akhir dan identitas terhadap CSV.

Kedua PDF dirender dan diperiksa secara visual. Pada contoh kelas ini, seluruh 17 baris muat di satu halaman A4 lanskap tiap laporan, termasuk ruang tanda tangan pada berita acara. Panjang nama, catatan, ukuran kelas, kop sekolah dan jenis pencetak dapat memengaruhi tata letak. Uji cetak fisik dan pembukaan langsung di Microsoft Excel pada komputer sekolah masih diperlukan.

## Pemulihan dan simulasi hosting

- Cadangan konsisten MySQL dan berkas privat dipulihkan ke lingkungan terpisah. Kunci konfigurasi laboratorium dipulihkan dari penyimpanan terlindungi Windows. Jumlah dan hasil pemeriksaan integritas sesuai pada 111 akun, 100 keanggotaan, 36 penugasan, tujuh soal dengan tujuh versi, tiga ujian, 51 peserta ujian, 17 percobaan, 102 butir percobaan, 102 jawaban dan dua gambar. Lihat [prosedur pemulihan](BACKUP_RESTORE.md).
- Instalasi web produksi diuji dari arsip bersih di loopback dengan PHP-CGI melalui terminasi TLS lokal. Pengujian mencakup instalasi kosong, migrasi, cache, pengujian pada data yang dipulihkan, dua susunan direktori publik, penolakan HTTP, akses ke jalur privat, sesi aman, CSRF, CSP serta login dan keluar empat peran. Pengujian Apache, aturan hosting, DNS, sertifikat publik dan cron sekolah harus dilakukan di [staging sekolah](DEPLOYMENT.md).

## Batas yang masih berlaku

| Target | Status dan tindakan |
|---|---|
| Android fisik, WebView, akun terkelola, Lock Task dan bukti perangkat nyata | **NOT TESTED**. Gunakan perangkat perwakilan dan periksa dukungan rantai sertifikat. Satu akar yang diperoleh saat uji tidak didukung pustaka lokal dan ditolak. |
| Emulator dan tes instrumentasi | **NOT TESTED**. APK pengujian terkompilasi. Emulator x86_64 tidak selesai boot pada mesin tanpa virtualisasi CPU yang tersedia. |
| Aplikasi resmi SEB untuk Windows, macOS, iOS dan iPadOS | **NOT TESTED**. Profil, API JavaScript, kunci, pemulihan dan perilaku keluar memerlukan aplikasi resmi pada kombinasi target. |
| Telegram dengan bot nyata | **NOT TESTED**. Penyimpanan lokal tetap bawaan. Verifikasi kebijakan sekolah sebelum mengaktifkan integrasi eksternal. |
| Hosting, jaringan, perangkat bantu dan pengguna sekolah | **NOT TESTED**. Lakukan simulasi terukur, latihan gangguan dan pemulihan sebelum memperluas skala. |

APK QA memakai identitas dan kunci pengujian tersendiri. Build release belum ditandatangani dengan kunci resmi sekolah. Verifikasi perangkat mengikuti [daftar uji manual](DEVICE_CHECKLIST.md). Keputusan pemakaian mengikuti [rencana pilot](PILOT.md). Tunda penggunaan bernilai tinggi bila hasil belum lengkap, latensi melewati toleransi, integritas meragukan atau ada temuan kritis.
