# Cadangan dan latihan pemulihan

Tujuan latihan ialah membuktikan sekolah dapat membaca data yang dipulihkan, menjelaskan batas kehilangan jawaban dan mengambil keputusan sebelum membuka kembali ujian. Tidak ada endpoint unduh basis data atau tombol pemulihan dari web.

## Penanggung jawab dan sasaran

Operator menyiapkan salinan dan log pemeriksaan. Penanggung jawab kedua menyetujui pemulihan, pemilihan waktu sumber dan perpindahan layanan. Tentukan batas kehilangan data (RPO) dan waktu pemulihan (RTO) per kegiatan sebelum pilot. Contoh sasaran untuk simulasi adalah pemulihan dalam empat jam dan salinan paling tua satu hari untuk administrasi. Ujian langsung memerlukan toleransi yang jauh lebih ketat.

**Batas penting.** Autosave mempertahankan jawaban pada basis data aktif. Jika penyimpanan MySQL rusak, cadangan malam sebelumnya tidak menjamin pemulihan jawaban hari ini. Tanyakan tentang pemulihan titik waktu dan pengujian binlog kepada penyedia. Jika kemampuan penyedia tidak memenuhi sasaran ujian, siapkan penundaan atau ujian susulan yang adil. Jangan menyatakan skor dari transkrip yang belum direkonsiliasi sebagai final.

## Apa yang dicadangkan

| Komponen | Isi |
|---|---|
| MySQL InnoDB | Semua tabel dan migrasi, termasuk tahun ajaran, penugasan, riwayat kelas, versi soal, blueprint, peserta, urutan, jawaban, nilai, revisi dan audit |
| Penyimpanan privat | `storage/app/private/media`, `seb` dan `apk` beserta aset privat lain. Sertakan salinan lokal setiap gambar Telegram. Cache dapat dibangun kembali |
| Rilis | Arsip web yang diuji, lockfile, aset terkompilasi, logo, versi APK, checksum, konfigurasi SEB resmi dan catatan migrasi |
| Konfigurasi | `.env`, APP_KEY dan kunci lama yang masih diperlukan, konfigurasi PHP, DNS, HTTPS, document root, cron dan instruksi akses. Simpan salinan rahasia secara terpisah dalam brankas |
| Penandatangan Android | Keystore, prosedur akses dan pemulihan yang disetujui. Lokasi terpisah dari hosting dan sumber aplikasi |

Jangan menaruh salinan di `public_html`, di Git, di penyimpanan bersama tanpa pembatasan, di Telegram atau di disk yang hanya dapat diakses melalui akun hosting yang sama. Enkripsi salinan sebelum keluar dari kendali sekolah dan uji cara membuka kembali. Simpan daftar checksum pada lokasi terpisah yang akses tulisnya dibatasi.

## Menyiapkan satu paket

1. Pilih waktu tanpa pengerjaan atau unggahan. Catat waktu sumber, versi rilis dan hasil `php artisan migrate:status`. Hentikan impor, penjadwalan, perubahan media dan pemutakhiran. Gunakan `php artisan down` hanya bila tidak ada ujian berjalan. Tenggat tidak berhenti saat aplikasi masuk mode pemeliharaan.
2. Jalankan perintah berikut dari direktori `web` dengan direktori tujuan privat yang sudah dibuat. Sesuaikan nama basis data dan jalur. File opsi MySQL hanya boleh dibaca pemilik dan berisi kredensial operator cadangan terbatas. Gunakan hak akses minimum dari penyedia. Hindari sandi pada argumen.

```sh
umask 077
php artisan cbt:media backup
php artisan cbt:integrity --json > /home/akun/cadangan/awal.json
mysqldump --defaults-extra-file=/home/akun/.mysql-backup.cnf \
  --single-transaction --quick --no-tablespaces --hex-blob \
  --set-gtid-purged=OFF --skip-add-drop-table --default-character-set=utf8mb4 \
  --result-file=/home/akun/cadangan/sekolah.sql nama_db
tar -czf /home/akun/cadangan/privat.tar.gz storage/app/private public/branding
```

3. Hentikan jika ada kode keluar nonnol. Pastikan `valid=true`. Jangan lakukan perubahan skema saat dump. `--single-transaction` memberi snapshot tabel transaksional, sedangkan stabilitas berkas harus diatur terpisah. Gunakan alat yang sesuai versi MySQL. Lihat [panduan mysqldump MySQL](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html).
4. Jika tanpa SSH, gunakan [Backup Wizard cPanel](https://docs.cpanel.net/cpanel/files/backup-wizard/) untuk cadangan basis data dan direktori home. Pastikan berkas tersembunyi serta direktori privat yang diperlukan ikut. Gunakan komputer operator tepercaya untuk membuka salinan dan menjalankan pemeriksaan Laravel. Hindari mengekstrak seluruh home pada hosting hidup. Pemulihan penuh dapat memerlukan bantuan penyedia.
5. Buat daftar SHA-256 untuk setiap artefak, termasuk ekspor SQL dan catatan awal. Catat versi, ukuran dan waktu. Enkripsi paket dan pindahkan lewat saluran tepercaya. Setelah diverifikasi, bersihkan berkas sementara sesuai kebijakan. Aktifkan kembali aplikasi dengan `php artisan up` dan cek cron serta login.
6. Contoh rotasi awal berupa tujuh cadangan harian, empat mingguan dan tiga bulanan. Tambahkan salinan konsisten sebelum jadwal besar, sesudah pengumpulan dan sebelum perubahan versi. Sesuaikan dengan keputusan sekolah, kapasitas disk dan [kebijakan data](PRIVACY.md). Usulkan tiga salinan pada dua media dengan satu salinan di luar lokasi, pengujian berkala dan kontrol akses terpisah. Masa simpan arsip akademik ditetapkan mandiri.

## Memulihkan tanpa menimpa sumber

1. Isolasi insiden. Catat waktu terakhir yang dipercaya, tentukan target pemulihan dan lindungi bukti. Cadangkan keadaan terkini bila aman. Jangan menjalankan perintah penghapusan atau impor pada basis data sumber. Jangan menghapus basis data lama sampai validasi dan keputusan sekolah selesai.
2. Verifikasi checksum artefak terhadap daftar tepercaya **sebelum** membuka paket. Gunakan rilis aplikasi yang tepat pada lingkungan privat dengan akses keluar dan cron dimatikan. Buat basis data MySQL kosong dan akun yang hanya memiliki hak pada target. Periksa dump untuk deklarasi USE, pembuatan database, objek berprivilege dan referensi lintas skema sebelum impor.
3. Impor hanya ke target baru, misalnya melalui phpMyAdmin atau perintah berikut. Ambil konfigurasi dari brankas, periksa APP_KEY dan ubah koneksi ke target serta URL dan nama cookie staging. Jangan gunakan cache konfigurasi dari server sumber. Pulihkan juga `storage/app/private` dan logo ke lokasi yang sesuai **sebelum menjalankan integrity**. Atur ulang kepemilikan dan izin berkas. Jangan menjalankan migrasi versi lebih baru sampai keadaan sumber dapat dibaca.

```sh
mysql --defaults-extra-file=/home/akun/.mysql-restore.cnf \
  --default-character-set=utf8mb4 nama_db_pemulihan < /home/akun/cadangan/sekolah.sql
php artisan config:clear
php artisan migrate:status
php artisan cbt:integrity --json > /home/akun/cadangan/sesudah.json
```


4. Cocokkan jumlah tiap tabel yang tercantum dan `files_sha256` dengan catatan sumber. Perintah memverifikasi ukuran dan hash salinan lokal, profil SEB berikut kemampuan dekripsi, APK, keberadaan versi terkini serta beberapa invarian percobaan. Ia tidak menguji semua relasi bisnis, seluruh isi dump atau keaslian data yang telah diubah sebelum pencadangan. Periksa terpisah salinan APP_KEY bila tidak ada profil SEB.
5. Periksa sampel akun empat peran, nol awal NIS/NISN, histori, angka peserta, file gambar, soal matematika, percobaan, nilai, ekspor dan penguncian di staging. Bandingkan daftar hadir, tanda terima dan berita acara. Jangan menampilkan hasil yang masih disengketakan.
6. Sebelum menerima pengguna, cabut sesi dan kredensial sementara **pada target terisolasi** dengan prosedur administrasi yang ditinjau. Hentikan akses eksternal, pastikan tidak ada pengguna aktif pada target dan dokumentasikan persetujuan. Kosongkan hanya data sementara sesi Laravel, token klien, tantangan dan nonce, kode buka serta cache sesuai skema. Rotasi nama cookie dan gunakan kredensial DB baru. Jangan menghapus percobaan, jawaban atau versi. Pada kegagalan keamanan, nilai dampak kebocoran APP_KEY dan rencanakan enkripsi ulang, jangan mengubahnya tanpa pemulihan kunci sebelumnya.
7. Percobaan aktif dalam cadangan tetap terikat sesi asal. Jangan mengubah status atau memperpanjang tenggat secara diam-diam. Setelah rekonsiliasi, pengawas mengalihkan sesi melalui mekanisme resmi bila masih sah. Gunakan `php artisan cbt:finalize` untuk tenggat yang telah lewat setelah menyetujui rencana pemulihan. Jadwalkan susulan bila data tidak dapat dipulihkan.
8. Minta penanggung jawab kedua menyetujui hasil, arahkan aplikasi ke target yang tervalidasi, periksa HTTPS, cache, cron, trust Android, profil SEB serta login. Pastikan hanya satu instalasi dapat menulis ke database yang dipakai siswa. Catat waktu pemulihan aktual dan selisih terhadap sasaran. Pertahankan jalur kembali yang tidak menimpa transaksi baru.

## Bukti dan latihan

Ulangi sebelum pilot, setelah perubahan besar dan setidaknya tiap semester sesuai kebijakan. Catat penanggung jawab, sumber, sasaran, waktu mulai dan akhir, hash, kesesuaian data, langkah yang gagal, selisih jawaban, keputusan dan tindak lanjut. Lihat [hasil pengujian](TESTING.md) untuk batas simulasi lokal.
