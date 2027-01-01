# Pelindungan data siswa dan staf

Panduan operasional untuk sekolah dan penyedia hosting. Keputusan pengolahan dan periode penyimpanan harus ditetapkan sekolah bersama pihak yang memahami kewajiban hukumnya. Dokumen ini tidak menyatakan sertifikasi atau kepatuhan penuh.

## Sebelum memproses data nyata

1. Tunjuk penanggung jawab dan saluran permintaan siswa serta orang tua. Buat inventaris tujuan, dasar pemrosesan, kategori data, akses, lokasi server, subprosesor, transfer, jangka simpan dan jadwal penghapusan. Lengkapi evaluasi dampak untuk data anak dan risiko pengawasan ujian.
2. Sampaikan pemberitahuan yang mudah dibaca sebelum impor. Jelaskan data yang dibutuhkan untuk ujian, tujuan log, sumber data, cara koreksi, prosedur keberatan, masa simpan, kemungkinan penggunaan penyedia luar dan kontak. Perlakukan data anak secara khusus dan urus persetujuan orang tua atau wali sesuai Pasal 25 [UU 27 Tahun 2022](https://jdih.kemenkeu.go.id/api/download/46c17b53-4a45-411c-9b76-c6799e5769fc/UU_Nomor_27_Tahun_2022%20Perlindungan%20Data%20Pribadi.pdf#page=13). Centang tata tertib ujian tidak menggantikan persetujuan ini.
3. Tetapkan peran setiap pihak dalam kontrak hosting, jaminan kerahasiaan, kewajiban insiden, akses bantuan teknis dan penghapusan salinan. Tinjau pemindahan lintas negara bila relevan. Hindari memasukkan data siswa pada tiket dukungan dan lingkungan pengembangan.
4. Gunakan HTTPS, akun per orang, sandi unik, pengamanan akun panel dan autentikasi tambahan panel bila tersedia. Batasi akses terminal dan cadangan. Lakukan peninjauan hak akses tiap semester dan segera saat perubahan tugas.

## Data dan akses

| Kelompok | Kebutuhan dan pembatasan |
|---|---|
| Akun siswa | Nama, NIS, NISN bila diperlukan, nama pengguna, status dan riwayat pendaftaran. Simpan pengenal dengan nol awal. Hindari alamat rumah, foto dan atribut yang tidak berkaitan |
| Staf | Nama, kode, penugasan, kontak atau NIP bila dibutuhkan. Peran administratif terpisah dari izin mengajar dan pengawasan |
| Pengerjaan | Nomor peserta, kelas, jawaban, waktu, susunan soal, versi, skor, umpan balik dan revisi. Hanya pengajar yang berwenang untuk koreksi atau ekspor. Siswa hanya melihat hasil miliknya setelah publikasi |
| Pengawasan | Progres tanpa isi jawaban, waktu, jenis klien, versi, status koneksi, kejadian dan catatan. Pengawas dibatasi pada penugasan. Administrator dapat memantau lintas sesi |
| Sesi dan keamanan | Sesi Laravel menyimpan metadata koneksi termasuk IP dan User-Agent sesuai driver. Payload sesi dienkripsi pada produksi. Kunci publik, kemampuan klien, waktu, bukti sementara, pengikat sesi dan nonce dibutuhkan untuk pemeriksaan akses. IP bersama tidak menentukan identitas |
| Media | Gambar akademik dan teks alternatif. Gunakan penyimpanan privat lokal. Gambar yang disetujui dapat diproses terpisah sesuai [prosedur media](MEDIA_STORAGE.md). Dilarang mengirim informasi perorangan, akun, basis data atau nilai ke Telegram |
| Rahasia | Password disimpan sebagai hash. Kode buka disimpan berupa verifier. BEK, CK dan kunci keluar dilindungi enkripsi aplikasi. Simpan APP_KEY, kredensial MySQL, token bot dan keystore hanya pada pengelola rahasia yang ditunjuk |

Aplikasi tidak melakukan pengenalan wajah, pengambilan biometrik, perekaman kamera atau mikrofon, pelacakan lokasi ataupun pembacaan kontak, SMS, galeri dan aplikasi lain. Penggunaan kamera Android bersifat opsional saat memindai QR konfigurasi. Sediakan pengetikan URL. Sinyal fokus, jaringan, panggilan masuk dan status layar dapat keliru. Wajibkan tinjauan manusia dan mekanisme keberatan sebelum tindakan akademik.

## Retensi dan akses sensitif

- Sesi habis sesuai `SESSION_LIFETIME`. Cron membersihkan sesi basis data yang lewat batas ditambah satu jam dalam batch. Nonce, tantangan dan kredensial klien kedaluwarsa dibersihkan terjadwal. Baris pengikat klien diberi jeda satu hari dan kode sekali pakai dibersihkan setelah kedaluwarsa ditambah satu hari.
- Berkas impor diproses di server. Isi pratinjau yang relevan disimpan terenkripsi dengan masa berlaku terbatas, dan dibersihkan tiap jam setelah kedaluwarsa. Buang sumber impor dari komputer bersama dan area unduhan. Ambil kartu sandi hanya ketika dibuat atau direset. Serahkan tertutup kepada pemilik, lalu musnahkan salinan sementara.
- `LOG_CHANNEL=daily` dan `LOG_DAILY_DAYS=14` membatasi jumlah berkas log harian. Konfigurasikan rotasi terpisah untuk web server, laporan kesalahan dan backup hosting. Jangan merekam isi permintaan, header otorisasi, cookies atau URL konfigurasi bertanda tangan. Periksa log setelah perubahan penyedia.
- Catatan administratif sensitif, ekspor, koreksi dan intervensi memiliki audit. Nilai `AUDIT_RETENTION_DAYS=365` dan `SECURITY_RETENTION_DAYS=180` adalah usulan awal dengan batas teknis minimal 30 hari. Sekolah menentukan umur yang disetujui. Penghapusan kejadian keamanan hanya berlaku untuk percobaan tanpa status aktif pada ujian yang sudah diarsipkan. Riwayat kejadian yang dihapus tidak muncul lagi dalam detail atau rekap berikutnya. Pastikan berita acara telah diselesaikan.
- Tinjau `php artisan cbt:retention`. Simulasi menghitung hingga batas tiap jenis. Setelah persetujuan, jalankan `php artisan cbt:retention --apply --limit=1000`, periksa hasil, lalu ulangi jika diperlukan. Pilihan `PRIVACY_AUTO_PRUNE=true` mengaktifkan pelaksanaan per hari oleh cron. Bawaan manual untuk menghindari pemusnahan sebelum keputusan sekolah. Tetapkan jadwal dan petugas sebelum menerima akun riil.
- Saat ada pemeriksaan, banding atau kewajiban penahanan, aktifkan `PRIVACY_RETENTION_HOLD=true`, perbarui konfigurasi, simpan bukti yang sah secara terbatas dan tinjau tanggal berakhirnya penahanan. Sakelar ini menahan penghapusan log audit dan kejadian oleh perintah retensi. Sesi, nonce, impor dan kode sementara tetap memiliki kedaluwarsa operasional.
- Nilai, versi soal, revisi dan berita acara berada pada jadwal arsip akademik yang disetujui sekolah. Jangan memperlakukan durasi simpan log sebagai durasi simpan rapor. Ikuti [prosedur cadangan](BACKUP_RESTORE.md).

## Permintaan koreksi atau penghapusan

Verifikasi identitas pemohon melalui prosedur sekolah. Catat nomor kasus, otorisasi dan sistem yang terkena tanpa menyalin data yang tidak diperlukan. Periksa ruang lingkup koreksi, kewajiban menjaga arsip pendidikan dan hak pihak lain. Perbarui akun atau status melalui Pengguna, tutup keanggotaan lama bila sesuai dan nonaktifkan akses. Perubahan status lulus atau mutasi tetap mempertahankan riwayat.

Untuk pemusnahan yang disetujui, petugas berwenang menyiapkan pemetaan relasi dan salinan yang terkena, termasuk laporan unduhan, sesi, impor, log, arsip, cadangan dan pihak ketiga. Uji migrasi anonimisasi atau penghapusan per kasus di lingkungan terisolasi. Pastikan tidak terjadi penggabungan dua identitas atau perubahan skor peserta lain. Tinjau terpisah oleh petugas kedua, eksekusi terbatas di luar jam ujian, verifikasi, lalu dokumentasikan tindak lanjut termasuk setelah pemulihan cadangan. Tidak ada penghapusan massal identitas melalui satu tombol. Beri tanggapan dan pemberitahuan sesuai kewajiban yang berlaku.

## Insiden

Batasi paparan, putus akses yang terdampak, amankan bukti yang sah dan laporkan ke penanggung jawab segera. Nilai cakupan data, pihak terdampak, waktu, akibat dan pemulihan. Jangan menunggu penyelidikan selesai untuk memulai proses pemberitahuan. Perhatikan ketentuan pemberitahuan tertulis paling lambat 3 × 24 jam kepada subjek data dan lembaga serta kondisi pemberitahuan publik dalam [Pasal 46 UU PDP](https://peraturan.go.id/files/Salinan%2BUU%2BNomor%2B27%2BTahun%2B2022.pdf#page=19). Koordinasikan isi dan kanal pelaporan dengan penanggung jawab hukum. Pulihkan dari sumber tepercaya dan lakukan evaluasi ulang sebelum membuka akses.
