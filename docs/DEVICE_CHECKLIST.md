# Lembar penerimaan Android dan Safe Exam Browser

Salin lembar ini untuk setiap versi OS, versi aplikasi, model umum perangkat dan kebijakan yang akan digunakan. Tulis PASS, FAIL, BLOCKED atau NOT TESTED disertai tanggal, jam, penguji, tindakan, hasil aktual dan ID bukti. Gunakan perangkat milik sekolah atau perangkat yang disetujui pemiliknya dengan akun sintetis. Hindari data pengenal perangkat, foto siswa, rekaman soal nyata, kunci, token dan kode. Pisahkan bukti unit, emulator, perangkat pribadi dan perangkat terkelola.

## Status pada saat pengemasan

| Sasaran | Status | Alasan |
|---|---|---|
| JVM Android | Lihat [pengujian](TESTING.md) | Aturan navigasi, operasi yang boleh ditandatangani dan mesin status lokal |
| Emulator Android dan instrumentasi | NOT TESTED | Emulator tidak mencapai keadaan siap pada host ini. Kompilasi APK pengujian tidak mengeksekusi pengujian |
| Android fisik pribadi | NOT TESTED | Memerlukan APK rilis ditandatangani, perangkat dan staging HTTPS |
| Android fisik terkelola | NOT TESTED | Memerlukan provisioning DPC dan allowlist Lock Task dari sekolah |
| SEB iOS | NOT TESTED | Memerlukan iPhone dengan aplikasi resmi dan profil final |
| SEB iPadOS | NOT TESTED | Memerlukan iPad, uji terpisah untuk multitasking dan keyboard |
| SEB Windows | NOT TESTED | Aplikasi resmi beserta profil ujian sekolah belum dijalankan |
| SEB macOS | NOT TESTED | Memerlukan Mac dengan klien resmi dan profil final |

## Persiapan bersama

- [ ] Gunakan staging terisolasi, waktu server benar dan sertifikat HTTPS tepercaya. Siapkan dua siswa sintetis, dua pengawas dengan penugasan berbeda dan satu guru.
- [ ] Siapkan soal bergambar pada batang dan opsi, rumus, pasangan, esai dan batas waktu singkat. Catat urutan, jawaban acuan, revisi dan hasil yang diharapkan.
- [ ] Siapkan satu jadwal STRICT, jadwal COMPATIBILITY bila disetujui, serta PRACTICE terpisah untuk pemeriksaan akses biasa. Gunakan kebijakan, profil dan executable yang akan dipakai.
- [ ] Siapkan prosedur pemulihan dan kontak bantuan sebelum mengaktifkan pembatasan. Pastikan pengawas dapat memeriksa kejadian dan tindakan melalui akun yang benar.

## Android fisik dan emulator

Ulangi tes yang relevan di emulator bila tersedia. Hasil emulator tidak berlaku sebagai bukti attestasi perangkat nyata. Ikuti [panduan Android](ANDROID.md) dan [perintah instrumentasi](../android/README.md).

| ID | Langkah | Hasil yang perlu dicatat |
|---|---|---|
| A01 | Pasang APK yang tanda tangan dan SHA-256-nya telah diperiksa. Masukkan domain dan ulangi dengan QR. Tolak kamera lalu masukkan alamat | Akses kamera hanya saat pindai. Konfirmasi sekolah, domain, versi dan kebijakan berfungsi. HTTP, origin lain dan TLS tidak sah ditolak |
| A02 | Masuk, mulai dan ulangi dengan versi usang, sertifikat tidak terdaftar, rantai tidak dipercaya, klien tanpa attestasi dan izin terbatas | STRICT hanya menerima verifikasi sah. Prosedur terbatas memerlukan konfigurasi COMPATIBILITY dan persetujuan sidik kunci dari pengawas yang berwenang |
| A03 | Uji tangkapan layar sistem dan perekaman yang dimulai sebelum dan saat pengerjaan pada bahan sintetis | Catat apakah soal terlihat pada hasil dan pratinjau aplikasi. Jika konten terlindungi terlihat, tandai FAIL untuk kebijakan terkait. Tidak ada detektor tangkapan layar buatan |
| A04 | Tekan Home, Recent Apps, berpindah aplikasi, kembali, dan coba tombol Back serta gesture | Soal tertutup saat tidak aktif, percobaan lokal dibatasi, kejadian diterima server dan siswa tetap terkunci sampai pengawas membuka. Catat variasi OEM |
| A05 | Matikan layar dan nyalakan lagi, putar layar, ubah ukuran jendela, coba split-screen dan picture-in-picture bila didukung | Layar padam dan mode terlarang memicu perlindungan. Perubahan orientasi tidak mengganti percobaan, menggeser jawaban atau memberi waktu tambahan |
| A06 | Periksa jendela mengambang yang sah pada API 31+ dan versi lebih lama. Uji fokus singkat, notifikasi sistem serta panggilan masuk yang disetujui | Catat apakah overlay disembunyikan atau sentuhan tertutup diblokir, perbedaan jeda fokus dan masuk latar belakang, serta kemungkinan positif palsu |
| A07 | Coba seleksi, salin, tempel, menu konteks, keyboard eksternal, unduhan, popup dan tautan di luar origin yang diizinkan | Tidak bisa mengekspor konten melalui fungsi WebView yang dibatasi. Navigasi utama dibatasi ke sesi. Catat perilaku IME dan aksesibilitas |
| A08 | Putus jaringan sesudah jawaban dikonfirmasi, lalu berpindah aplikasi. Kembali saat offline dan sambungkan ulang | Konten tertutup. Antrean lokal diakui satu per satu, satu insiden tidak diproses dua kali. Setelah koneksi kembali, server terkunci dan waktu tetap berjalan |
| A09 | Hentikan proses aplikasi uji atau uji crash terkontrol, buka lagi saat ujian dan setelah tenggat | Saat aktif, kunci lokal dan laporan tertunda bertahan. Setelah pengumpulan sah, halaman tanda terima dapat dibuka kembali selama kredensial sah. Jika tidak, minta pengawas memeriksa status dan pengalihan |
| A10 | Uji pemulihan dengan sesi kedaluwarsa, perangkat pengganti dan akun lain. Uji kode salah, lama dan terpakai | Login ulang, hapus data atau instal ulang tidak membuka percobaan server. Pengalihan resmi mencabut akses sebelumnya. Kode hanya berlaku pada sasaran dan generasi terkait |
| A11 | Selesaikan ujian dan ulangi dengan tenggat otomatis. Putus koneksi sesudah server menerima pengumpulan namun sebelum layar konfirmasi | Satu hasil final, status dan waktu sesuai. Kunci, layar penuh, FLAG_KEEP_SCREEN_ON, FLAG_SECURE, pembatasan overlay dan Lock Task yang dimulai aplikasi dilepas. Navigasi tidak menampilkan isi lama |
| A12 | Periksa manifest dan WebView APK rilis di perangkat uji pengembang, lalu verifikasi izin | Aplikasi rilis tidak debuggable. WebView pengerjaan tidak menawarkan inspeksi jarak jauh. Tidak ada akses mikrofon, kontak, SMS, penyimpanan umum atau lokasi |
| A13 | Periksa BYOD dan mode DPC secara terpisah, termasuk perangkat tanpa allowlist dan keluar darurat terawasi | BYOD tidak memerlukan provisioning. Mode terkelola menolak perangkat tanpa izin. Lock Task aktif pada perangkat yang memenuhi syarat dan berakhir sesudah konfirmasi |
| A14 | Ketik esai panjang dengan IME, perbesar teks, aktifkan pembaca layar dan periksa layar sempit, posisi horizontal serta tombol saat keyboard muncul | Tidak ada soal tertutup kontrol, urutan fokus dapat digunakan, dan siswa yang membutuhkan akomodasi mendapat jalur yang telah disetujui |

## SEB resmi

Ulangi matriks untuk setiap pasangan platform dan versi pada [panduan SEB](SEB.md). Buat profil melalui alat resmi. Catat apakah memakai header, JavaScript API, atau keduanya.

| ID | Langkah | Hasil yang perlu dicatat |
|---|---|---|
| S01 | Buka unduhan berkas .seb dan tautan sebs:// dari jadwal. Ulangi saat tautan berakhir | File terenkripsi dan alamat mulai sesuai. Sesi baru meminta login bila cookie terpisah. Tautan lama ditolak |
| S02 | Daftarkan pasangan BEK/CK untuk konfigurasi dan versi tepat, lakukan pemeriksaan koneksi, mulai ujian | Klien resmi yang memenuhi syarat dapat memulai sekali dan status verifikasi terlihat pada monitor |
| S03 | Ulangi dengan konfigurasi yang berubah, versi lain, BEK salah saja, CK salah saja, profil dicabut dan browser Safari/Chrome biasa | Gerbang menolak sebelum mengirim soal dan media. Catat penolakan, periksa penguncian pada sesi aktif yang tidak sesuai |
| S04 | Uji API JavaScript modern pada iOS/iPadOS dan macOS bila berlaku, serta header pada klien yang mengirimnya. Ulangi setelah muat ulang | Kunci URL halaman diperbarui, bukti dan urutan query cocok, tidak ada pengulangan tantangan. Bila dua mekanisme hadir keduanya harus sah |
| S05 | Uji gambar privat, blob, tabel, rumus, esai, papan ketik, pilihan, fokus, navigasi, larangan situs luar dan unduhan | Semua aset ujian tampil. Tautan dan aplikasi luar tunduk pada filter. Catat tangkapan layar, perekaman dan batas kebijakan OS |
| S06 | Uji pergantian aplikasi, interupsi, jaringan hilang, muat ulang, mulai ulang SEB, sesi kedaluwarsa serta percobaan dari perangkat lain | Jawaban yang diterima dan urutan sesuai. Penguncian sisi server tetap berlaku, perangkat pengganti memerlukan pengalihan yang sah |
| S07 | Coba keluar sebelum pengumpulan, lalu sesudah submit dan kedaluwarsa. Muat ulang sesudah tanda terima | Keluar dini tunduk pada kebijakan pengawas. Tautan keluar profil tepat hanya setelah pengumpulan sah. Kembali ke sistem operasi tanpa membuka soal atau percobaan kedua |

Bila hasil berbeda dari harapan, arsipkan langkah minimal, risiko, akomodasi sementara, nama penanggung jawab dan pengujian ulang. Perangkat yang gagal belum memenuhi syarat untuk kebijakan yang memerlukan kontrol tersebut.
