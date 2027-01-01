# Catatan verifikasi

## Fase 0
Workspace awal kosong. Repositori diinisialisasi. PHP 8.4.29 portabel, Composer 2.11.4, Laravel 13.50, MySQL 8.4.13 dan Node 24.24 tersedia. Aplikasi dan pengujian memakai akun basis data berbeda. Build Vite berhasil. Pengujian awal lulus 2 tes dengan 15 asersi. Composer tidak melaporkan advisori. Setelah menaikkan KaTeX dan menghapus Cheerio, audit npm web dan pengujian melaporkan 0 advisori. Arsitektur, ERD logis, aturan kontribusi dan model ancaman tersedia. Status pilot belum disetujui.

## Fase 1
Implementasi administrasi akademik dimulai.

### Verifikasi administrasi
Migrasi MySQL aplikasi dan uji berhasil. PHPUnit 12 tes dan 232 asersi lulus sesudah memperbaiki validasi persetujuan kelas opsional. Cakupan mencakup empat peran, perubahan sandi, pendaftaran historis, 500 siswa sintetis lewat CSV bertahap, pemeriksaan nol awal XLSX, impor staf dan penugasan, duplikasi, kartu dan audit. Hash pada lingkungan uji memakai biaya rendah agar pengujian cepat. Hasil ini tidak mengukur kapasitas hosting.

## Fase 2
Pengerjaan bank soal, versi tetap dan media privat.

### Verifikasi bank soal
Uji lengkap pada MySQL lulus 15 tes dan 301 asersi. Termasuk tujuh tipe soal, HTML dan rumus, gambar privat pada pertanyaan dan pilihan, versi, akses soal bersama, impor GIFT/XML terbatas, pembuatan draf serta ekspor dan impor ulang XLSX. Vite berhasil membangun modul editor dan KaTeX. Rincian format di docs/QUESTION_IMPORT.md.

## Fase 3
Implementasi penjadwalan, kisi-kisi dan pengerjaan dimulai.

### Verifikasi mesin ujian
19 tes dan 432 asersi lulus pada MySQL. Draf, jadwal, pratinjau tanpa percobaan, peserta, token, pemilihan per materi dan kesulitan, versi tetap, posisi pilihan, autosave, duplikasi, finalisasi, mode berurutan, perubahan sesi serta penolakan peramban pada STRICT tercakup. Batas laju memakai awalan yang berbeda per aksi. Uji perangkat dan beban serentak masih terpisah.

## Fase 4
Implementasi penilaian dan buku nilai.

### Verifikasi penilaian
PHPUnit dengan MySQL lulus 36 tes dan 540 asersi. Mencakup skenario parsial, bobot, toleransi, penalti, rubrik, konflik koreksi, revisi, publikasi dan pencabutan, privasi, analisis, XLSX yang dibaca kembali, CSV dan PDF. Batas interpretasi ada di docs/GRADING.md.

## Fase 5
Penerapan kebijakan operasional, kunci di server, pengalihan sesi dan pemantauan peramban.

### Verifikasi keamanan
Migrasi, build Vite, kompilasi dan lint hasil Blade berhasil. PHPUnit dengan MySQL lulus 41 tes dan 664 asersi. Lima tes keamanan (124 asersi) mencakup sinyal, blokir saat terkunci, sesi ganda, batas waktu, persetujuan pengawas, kode kedaluwarsa, penggunaan ulang, batas laju, kebijakan minimum, pengalihan dan pemulihan data. Pengujian aturan sinyal native terisolasi dari uji perangkat.

## Fase 6
Pengerjaan aplikasi Android dan verifikasi klien. SDK portabel dipasang dengan izin pengguna.

### Verifikasi Android awal
Pembaruan Google lokal memuat 2 akar didukung dan 1 tidak didukung OpenSSL 3.0.22. Bawaan menolak rantai tak didukung. Tes server dengan MySQL lulus 45 tes dan 754 asersi, termasuk 4 tes protokol dengan 90 asersi. Rantai sintetis untuk menguji validasi sertifikat hanya ada di pengujian. Build Gradle berhasil untuk testDebugUnitTest (6 lulus), lintDebug (0 galat, 10 peringatan), assembleDebug, assembleDebugAndroidTest, assembleRelease (tanpa keystore produksi). Pengujian langsung pada perangkat fisik Android dan DPC masih NOT TESTED.

## Fase 7
Integrasi konfigurasi resmi, pemeriksaan SEB dan petunjuk klien.

### Verifikasi SEB
Vite dan Blade berhasil dibangun. Regresi MySQL lulus 49 tes dengan 846 asersi. Empat tes SEB (92 asersi) memeriksa izin, envelope sintetis, header, API JS, kunci, versi, halaman unik, URL, nonce, sesi, pencabutan dan tautan sementara. Aplikasi resmi iOS, iPadOS, macOS dan Windows belum diuji langsung. Status perangkat NOT TESTED.

## Fase 8
Pengawasan, berita acara, media eksternal opsional dan distribusi.

### Verifikasi operasional
Regresi PHPUnit menggunakan MySQL 8.4.13 berhasil dengan 55 tes, 960 asersi. Meliputi 2 tes pengawasan (59 asersi) dan 4 tes operasi (55 asersi) termasuk klien HTTP Telegram dengan respons terkontrol, cadangan dan migrasi media, status sistem dan distribusi APK. Akses bot Telegram nyata NOT TESTED. Verifikasi apksigner debug berhasil dengan skema v2. Manifest release memakai API 26–36, tanpa izin audio. Emulator x86_64 Windows tidak berhasil menyelesaikan boot tanpa dukungan virtualisasi CPU. Uji instrumentasi NOT TESTED.

## Fase 9
Data demo, alur lintas peran, aksesibilitas, pengujian simultan, simulasi pemulihan dan penyusunan panduan.

### Verifikasi integrasi
PHPUnit lulus 65 tes dengan 1.130 asersi. Playwright lulus tujuh tes yang mencakup alur empat peran, jaringan terputus, simpan ulang, pemulihan sesi dan audit tata letak pada empat lebar. Sebelas tes JVM lulus. APK QA bertanda tangan berhasil diverifikasi. Lint debug melaporkan 11 peringatan dan nol galat.

Simulasi pemulihan dan pemasangan lokal dari arsip berhasil. Uji beban lonjakan mencakup 30, 100, 300 dan 500 peserta. Skenario bertahap mencakup 30 dan 100 peserta. Lonjakan 500 melewati toleransi waktu klien. Lihat [hasil lengkap](docs/TESTING.md) dan [metrik](docs/PERFORMANCE.md).

### Verifikasi laporan
Hasil pengunduhan sintetis untuk 17 peserta diperiksa pada sembilan lembar XLSX, satu CSV dan dua PDF. Jarak tabel cetak, lebar identitas dan jam, pembungkusan catatan, format angka serta tempat tanda tangan telah diperbaiki. Pemeriksaan ulang mencakup nol awal, hasil per siswa dan statistik.

### Keputusan
Penggunaan dibatasi untuk demonstrasi dan validasi teknis. Perangkat fisik Android, emulator, SEB resmi, bot Telegram nyata dan hosting sekolah masih NOT TESTED. Ikuti [pemeriksaan perangkat](docs/DEVICE_CHECKLIST.md) dan [tahapan pilot](docs/PILOT.md) sebelum keputusan operasional.
