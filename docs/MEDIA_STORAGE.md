# Penyimpanan gambar ujian

## Pilihan sekolah

Gunakan `MEDIA_DISK=local` untuk instalasi pertama, naskah rahasia dan ujian bernilai tinggi. Simpan `storage/app/private` di luar root publik. Tidak perlu `storage:link`. Server mencatat UUID, jenis, dimensi, ukuran, pemilik, SHA-256, penyedia dan jika perlu pengenal berkas jarak jauh. Berkas dengan hasil enkode yang identik milik guru yang sama dapat dipakai kembali. Nama asli tidak dikirim ke siswa.

| Batas | Perilaku |
|---|---|
| Ukuran | `MEDIA_MAX_UPLOAD_MB=5` bawaan, rentang konfigurasi 1–10 MiB. Batas berlaku sebelum dan sesudah enkode. Atur batas PHP dan server sedikit lebih tinggi |
| Isi | Pemeriksaan Fileinfo, format gambar, maksimal 5.000 piksel per sisi dan 8 juta piksel, dekode GD, enkode ulang tanpa metadata foto |
| Mutu | JPEG, PNG, WebP. `MEDIA_COMPRESS=true` mengatur tingkat enkode. Untuk diagram garis gunakan PNG dan tinjau pada layar kecil |
| Deskripsi | Isi teks alternatif saat unggah. Hindari menuliskan jawaban dalam deskripsi |
| Akses | Guru pemilik atau penerima izin melalui rute media. Siswa hanya melalui gerbang pengerjaan untuk posisi saat ini atau tinjauan hasilnya yang diizinkan |
| Kegagalan | Verifikasi hash setiap baca. Tombol coba lagi saat gambar gagal. Laporkan ke pengawas, jangan menebak isi gambar |

Jangan unggah identitas atau foto pribadi siswa, kunci rahasia, catatan nilai atau data sensitif. Enkode ulang tidak menyamarkan tulisan pada piksel. Guru dan sekolah bertanggung jawab memeriksa isi, hak penggunaan dan kerahasiaan sebelum unggah.

## Telegram opsional

Diperlukan keputusan sekolah yang terdokumentasi. Gunakan hanya jika **seluruh gambar yang masuk melalui instalasi itu** disetujui untuk dikirim ke penyedia luar. Sakelar berlaku per instalasi. Bila hanya sebagian soal diizinkan, gunakan disk lokal. Telegram tidak menjamin ketersediaan saat ujian. Periksa syarat penyedia, batas transfer data dan kebijakan sekolah di [panduan privasi](PRIVACY.md).

1. Buat bot khusus dan kanal privat atau percakapan privat dengan akses minimal. Jangan gunakan grup kelas. Catat ID chat numerik. Batasi hak bot dan operator. Jangan menempel token di terminal publik, screenshot atau tiket dukungan.
2. Di staging privat, isi `TELEGRAM_BOT_TOKEN` dan `TELEGRAM_CHAT_ID` pada konfigurasi server. Aktifkan `TELEGRAM_MEDIA_APPROVED=true`, `MEDIA_CACHE_ENABLED=true` dan `MEDIA_DISK=telegram`. Muat ulang cache konfigurasi. Periksa akses HTTPS keluar dan ruang cache.
3. Jalankan `php artisan cbt:media check`. Pemeriksaan memvalidasi bot dan cakupan chat melalui getMe/getChat. Lanjutkan uji unggah gambar sintetis, ambil ulang tanpa cache pada staging, cocokkan hash, jalankan backup dan simulasi putus jaringan. Keberhasilan check saja belum menguji izin unggah atau unduh.
4. Bila tahapan tersebut berhasil, terapkan konfigurasi pada jendela pemeliharaan. Jika gagal, gunakan local. Perubahan disk hanya memengaruhi unggahan baru. Gambar lama mengikuti metadata masing-masing.
5. Lakukan preflight jadwal, siapkan cache dan backup lokal sebelum hari ujian. Coba gambar di soal dan pilihan dari akun siswa uji. Hentikan pembukaan sesi bila ada berkas hilang.

Bot mengirim hasil enkode sebagai dokumen biner bernama acak dengan proteksi konten. Tidak ada akun, nilai, pesan siswa atau cadangan basis data yang dikirim melalui driver ini. Hanya server memanggil [sendDocument](https://core.telegram.org/bots/api#senddocument) dan [getFile](https://core.telegram.org/bots/api#getfile). API standar mendokumentasikan batas unduhan 20 MB melalui getFile. Aplikasi menerapkan batas respons biner 20.000.000 bita dan batas aplikasi yang lebih kecil untuk unggahan. URL unduhan mengandung token. Jangan aktifkan pencatatan URL penuh, debug Guzzle, pelacakan HTTP atau proxy yang menyimpan URL bot.

Koneksi dibatasi 4 detik. Permintaan baca hingga 9 detik per percobaan dengan maksimal dua percobaan untuk kegagalan sementara. Unggah hingga 18 detik, tanpa pengulangan otomatis atas hasil ambigu. Jika unggah tidak pasti, periksa kanal sebelum mencoba kembali. File cache privat disimpan per UUID dan diperiksa terhadap SHA-256. Kunci cache membatasi pengambilan serentak. Cadangan lokal yang cocok dapat dipakai jika akses eksternal gagal. Jangan mengandalkan cache sebagai satu-satunya cadangan.

## Operasi dari direktori web

```sh
php artisan cbt:media check
php artisan cbt:media warm --exam=12 --limit=1000
php artisan cbt:media backup
php artisan cbt:integrity
php artisan cbt:media cleanup --days=7
php artisan cbt:media migrate --to=local
```

- Ganti 12 dengan ID ujian yang berstatus terjadwal. Tanpa ID, penyiapan memprioritaskan berkas Telegram tanpa cache yang diperlukan dalam 12 jam mendatang. Cron memproses hingga 10 setiap lima menit. Permintaan manual dari halaman kesehatan memproses dua. Pemeriksaan dengan ID membaca ulang berkas yang diperlukan, termasuk cache yang sudah ada, hingga batasnya. Pastikan batas memadai bagi seluruh kumpulan soal.
- `backup` menyalin berkas Telegram ke direktori media lokal permanen tanpa mengganti penyedia. Salin seluruh direktori privat ke cadangan terenkripsi. `integrity` sengaja memerlukan salinan lokal untuk setiap gambar, termasuk yang memakai Telegram.
- Pembersihan hanya untuk cache lama. Versi yang dipakai percobaan aktif atau jadwal 24 jam mendatang dilindungi. Jangan menghapus berkas utama karena soal diarsipkan. Versi lama tetap direferensikan.
- `migrate` tanpa `--apply` menghitung cakupan. Setelah persetujuan, simpan cadangan, hentikan unggahan dan jalankan `php artisan cbt:media migrate --to=local --apply --limit=50`. Ulangi sampai simulasi menunjukkan nol. Untuk arah sebaliknya ganti target dengan `telegram` hanya setelah persetujuan seluruh konten. Salinan diuji sebelum metadata berpindah. Berkas sumber tidak dihapus otomatis. Pemusnahan salinan di pihak ketiga memerlukan tindak lanjut operator.
- Jika token bocor, cabut melalui pengelola bot, rotasi di server, bersihkan cache konfigurasi, periksa hak kanal, jalankan check dan uji pengambilan. Jangan beralih penyedia di tengah ujian tanpa verifikasi ketersediaan semua gambar.

Pengujian integrasi otomatis memakai respons HTTP terkontrol. Bot sungguhan dan ketahanan jaringan penyedia luar berstatus **NOT TESTED**.
