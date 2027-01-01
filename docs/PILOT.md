# Pilot sekolah dan latihan gangguan

**Status awal calon rilis ini masih memerlukan validasi lingkungan sekolah.** Gunakan latihan dengan konsekuensi akademik nol, dimulai bersama staf dan akun sintetis. Jangan menggunakan ujian bernilai tinggi sebagai pengujian pertama. Catat bukti keputusan untuk setiap tahap.

## Penanggung jawab

Kepala sekolah atau pejabat yang ditunjuk menyetujui cakupan, jadwal, kebijakan data, akomodasi, kriteria berhenti, penanganan waktu yang hilang dan susulan. Administrator mengelola akun, instalasi, cadangan serta kesehatan sistem. Guru memegang naskah dan rubrik. Pengawas menangani identitas, insiden dan pemulihan per peserta. Petugas jaringan memantau akses poin, koneksi internet dan kapasitas. Sediakan satu kontak internal bagi pengguna yang membutuhkan bantuan dan satu jalur komunikasi alternatif bila portal padam.

## Sepuluh tahap

| Tahap | Kegiatan | Bukti untuk melanjutkan |
|---|---|---|
| 1. Instalasi | Siapkan [staging privat](DEPLOYMENT.md), DNS, HTTPS, zona waktu sekolah, identitas, peran, kebijakan klien, cron, [retensi](PRIVACY.md) dan [pemulihan](BACKUP_RESTORE.md) | Pemeriksaan sistem, uji restore pada basis data terpisah, berkas privat terlindungi, waktu sesuai, tidak ada akun demo di produksi |
| 2. Akun | Buat periode, kelas, mata pelajaran dan penugasan. Impor templat siswa dan guru dengan data sintetis. Ulangi dengan duplikat dan NISN bernol awal. Periksa kartu dan pencabutan sesi | Jumlah cocok, penolakan baris jelas, akses lintas kelas dan lintas peran ditolak |
| 3. Pelatihan guru | Latih editor, media soal dan pilihan, rumus, versi, rubrik, kisi-kisi, pengacakan, token, penjadwalan, peninjauan, koreksi serta ekspor | Guru menyusun mandiri. Guru kedua memeriksa jawaban acuan dan skor, termasuk batas kelulusan dan esai |
| 4. Simulasi | Staf lebih dahulu, kemudian kelompok kecil dan satu kelas latihan. Bagi kedatangan dan login, tetapkan durasi serta pengawas. Uji mulai terlambat, lewati soal, ragu-ragu, muat ulang dan waktu habis | Setiap tanda terima dan jawaban tersimpan cocok dengan data server. Waktu tidak bertambah saat jam perangkat berubah |
| 5. Perangkat | Jalankan [daftar periksa perangkat](DEVICE_CHECKLIST.md) pada varian yang akan dipakai. Gunakan APK rilis dengan sertifikat sekolah dan profil resmi SEB | Hanya kombinasi yang lulus yang dipakai. Tersedia perangkat pengganti yang telah diuji dan jalur aksesibilitas yang disetujui |
| 6. Jaringan | Gunakan ruang ujian sebenarnya. Periksa jangkauan, kepadatan klien, DHCP, DNS, TLS, latensi, cadangan koneksi, listrik, baterai dan kuota penyedia. Ukur bersamaan dengan media dan pengawas | Hasil p95 per operasi, galat, durasi simpan, koneksi terputus, pemakaian proses dan hasil uji gangguan memenuhi batas yang disepakati |
| 7. Insiden | Latih kunci manual, kejadian di perangkat, offline, kode salah/kedaluwarsa/dipakai ulang, pembukaan langsung, pengalihan, penggantian token serta perpanjangan yang diizinkan | Hanya siswa dan pengawas yang tepat bisa memulihkan. Sesi lama ditolak, urutan dan jawaban tetap konsisten, tindakan tercatat |
| 8. Evaluasi | Rekonsiliasi kehadiran, status akhir, jawaban, waktu, nilai acuan dan hasil ekspor. Uji publikasi, revisi dengan alasan, susulan dan remedial. Kumpulkan laporan pengguna | Tidak ada nilai yang terlihat sebelum publikasi, ketidaksesuaian diselidiki. Tindak lanjut memiliki pemilik dan tenggat |
| 9. Perbaikan | Isolasi penyebab, gunakan data uji minimal, perbaiki, ulangi kasus gagal dan regresi. Latih kembali pengawas dan pemulihan | Tidak ada isu kritis terbuka. Hasil uji versi, profil, perubahan dan risiko sisa ditandatangani |
| 10. Peningkatan skala | Tambah ruang atau kelas satu tahap setiap kali. Uji tiap jumlah dan jenis perangkat, termasuk lonjakan mulai dan pengumpulan | Sekolah mengesahkan kapasitas terukur untuk konfigurasi itu. Ulangi jika paket hosting, jaringan, sistem operasi, kebijakan atau aplikasi berubah |

Angka simulasi localhost di [PERFORMANCE.md](PERFORMANCE.md) hanya untuk menemukan hambatan. Jangan melakukan uji beban pada hosting tanpa izin khusus. Satu kelas pun harus diuji pada perangkat dan sambungan yang sebenarnya.

## Kriteria berhenti dan melanjutkan

Tetapkan target tertulis sebelum mulai. Contoh awal yang perlu disetujui sekolah mencakup p95 simpan di bawah 2 detik, p95 heartbeat di bawah 3 detik, tidak ada pengumpulan hilang atau ganda, tidak ada akses tanpa izin, tidak ada galat server yang belum terjelaskan dan semua tanda terima dapat direkonsiliasi. Periksa juga ekor latensi terburuk dan timeout. Klien web membatasi satu permintaan pengerjaan selama 12 detik. Satu angka p95 gabungan dapat menyembunyikan operasi yang lambat.

Hentikan penambahan beban bila terjadi salah akses, nilai berbeda dari rubrik, kehilangan data yang telah dinyatakan tersimpan, galat berulang, jam salah, perangkat terkunci tanpa jalur pemulihan, kepadatan jaringan atau gagalnya cadangan. Beri tahu penanggung jawab, tentukan dampak dan catat keputusan. Pembatalan sesi atau perubahan nilai memerlukan proses resmi serta bukti. Sinyal perangkat sendiri tidak menetapkan kecurangan.

## Prosedur gangguan

| Gejala | Respons awal | Pemulihan dan konfirmasi |
|---|---|---|
| Perangkat tidak kompatibel, sertifikat tidak cocok atau kebijakan menolak | Catat model umum, versi dan pesan. Jangan melemahkan STRICT, memasang sertifikat tidak tepercaya atau meminjam akun | Gunakan perangkat sekolah yang lulus. Bila sudah mulai, ikuti pengalihan terawasi. Bila tidak tersedia, jadwalkan susulan setara atau prosedur kertas yang disetujui |
| Satu siswa kehilangan koneksi | Biarkan halaman dan aplikasi terbuka. Catat jam, status simpan terakhir, nomor peserta dan cakupan. Hindari muat ulang saat jawaban belum diakui | Pulihkan Wi-Fi yang diizinkan. Tunggu konfirmasi simpan dan periksa waktu, soal dan jawaban terakhir. Jangan menjanjikan pemulihan isian lokal setelah aplikasi ditutup |
| Aplikasi berhenti, sesi hilang, perangkat rusak | Pengawas memeriksa peserta dan percobaan aktif. Coba aplikasi yang sama dahulu. Jangan menghapus data aplikasi sebagai cara membuka kunci | Bila perlu, gunakan **Alihkan sesi ke perangkat baru**. Verifikasi ulang klien dan kode pindah. Pastikan perangkat lama ditolak dan buka setelah pemeriksaan. Periksa dampak waktu sebelum tenggat |
| Jaringan satu ruang bermasalah | Hentikan instruksi mulai atau penyegaran berulang, pertahankan layar aktif, catat peserta terdampak dan jam. Koordinasi melalui jalur alternatif | Petugas memulihkan akses poin, DNS atau sambungan cadangan yang telah diuji. Periksa satu perangkat dahulu, kemudian pulihkan bertahap. Catat jawaban dan tanda terima yang perlu diperiksa |
| Server lambat, tidak terjangkau atau rusak | Tunda kelompok berikut. Operator memeriksa penyedia, HTTPS, disk, koneksi DB, pemakaian proses, log tanpa isi jawaban, jam dan cron. Lindungi bukti asli | Pulihkan layanan atau ikuti [prosedur restore](BACKUP_RESTORE.md). Rekonsiliasi transaksi setelah snapshot, cek status di dashboard sebelum meminta pengiriman ulang. Jangan mengalihkan ke salinan lama yang dapat menerima tulisan bersamaan |
| Tenggat tercapai saat gangguan | Catat jam server dan dampak. Penguncian serta hilangnya koneksi tidak menghentikan hitung mundur | Server menghitung jawaban terakhir yang diterima. Jika waktu masih ada gunakan perpanjangan resmi hanya dengan persetujuan. Sesudah tenggat, tinjau dan jadwalkan susulan bila diperlukan |

Bila jalur kertas diaktifkan, gunakan naskah setara yang dijaga kerahasiaannya dan daftar hadir terpisah. Simpan bukti, tandai percobaan digital yang perlu direkonsiliasi, minta verifikasi dua petugas dan hindari dua hasil final untuk kegiatan yang sama. Jangan memasukkan jawaban atas nama siswa tanpa kebijakan tertulis.

## Formulir keputusan

Catat tanggal dan zona waktu, rilis, kode instalasi, konfigurasi nonrahasia, ruang, jumlah peserta, profil uji, rentang beban, petugas, target, hasil aktual, jumlah insiden per jenis, ketidaksesuaian, dampak waktu, risiko terbuka, keputusan lanjut/tunda, alasan, penanggung jawab perbaikan, jadwal pengujian ulang dan pemberi persetujuan. Gunakan ID kasus internal. Hindari menyalin nama siswa, sandi, kode, kunci atau isi jawaban ke tiket teknis dan dokumentasi publik.
