# Panduan administrator sekolah

Peran internal `developer` secara bawaan tampil sebagai **Administrator Sekolah**. Gunakan satu akun bernama jelas untuk setiap petugas, dibuat melalui `php artisan cbt:admin nama.pengguna` pada terminal privat. Tidak tersedia pendaftaran publik. Pengelola tidak otomatis mendapat akses ke kunci soal dan koreksi guru, atau hak membuka kunci siswa.

## Persiapan semester

1. Ikuti [pemasangan](DEPLOYMENT.md) dan periksa logo serta identitas resmi. Konfigurasi aplikasi dan rahasia hanya di server. Uji sandi, menu Profil saya dan Keluar.
2. Di **Data akademik → Tahun ajaran**, tambahkan tahun seperti `2026/2027` lalu aktifkan tahun yang digunakan. Tambahkan semester Ganjil atau Genap di tahun tersebut.
3. Pastikan tingkat X, XI dan XII tersedia. Buat kelas seperti `X-1` di tingkat dan tahun yang tepat. Buat kode mata pelajaran, misalnya `MTK`, dan ruang ujian. Jangan menggunakan ulang kode untuk dua entitas berbeda pada periode yang sama.
4. Tambahkan atau impor guru dan pengawas. Buat penugasan mengajar dengan memilih guru, mata pelajaran, kelas dan semester pada tahun yang sama. Periksa **Kelas saya** bersama guru.
5. Impor siswa dan cocokkan jumlah aktif tiap kelas dengan daftar resmi. Penjadwalan dilakukan guru pada penugasan tersebut. Masing-masing ujian memiliki sesi, ruang, daftar peserta dan pengawas. Administrator melihat sesi lintas sekolah melalui **Pengawasan**.
6. Sebelum pengaktifan, periksa **Kesehatan sistem**, keamanan, [penyimpanan media](MEDIA_STORAGE.md), privasi, cadangan dan waktu server. Periksa pula jumlah siswa di sesi yang dijadwalkan. Penambahan anggota kelas setelah penerbitan tidak otomatis mengubah daftar peserta yang sudah ditetapkan.

## Impor tanpa mengetik ulang akun

Unduh templat XLSX untuk jenis yang benar di **Impor data**. Pertahankan urutan dan nama kolom, termasuk kolom opsional. Isi satu lembar, tanpa makro, rumus, tabel gabungan atau baris judul tambahan. Kolom identitas harus berformat teks **sebelum** pengetikan. Pilihan lain adalah CSV UTF-8. Batas satu berkas 5 MiB dan 2.000 baris.

| Jenis | Header sesuai urutan |
|---|---|
| Siswa | `nis,nisn,nama_lengkap,tingkat,kelas,status` |
| Guru | `kode_guru,nip_opsional,nama_lengkap,username,email_opsional` |
| Pengawas | `kode_pengawas,nama_lengkap,username,email_opsional` |
| Penugasan | `kode_guru,kode_mapel,kode_kelas,tahun_ajaran,semester` |

Contoh data siswa sintetis berikut memakai nol awal.

```csv
nis,nisn,nama_lengkap,tingkat,kelas,status
000701,0012345701,Peserta Contoh A,X,X-1,aktif
000702,0012345702,Peserta Contoh B,X,X-1,aktif
```

NIS terdiri dari 2–32 digit dan menjadi nama pengguna awal siswa. NISN bila diisi harus tepat sepuluh digit. Gunakan status `aktif`, `nonaktif`, `lulus` atau `mutasi`. Kolom kelas berisi kode rombongan belajar pada tahun aktif. NIP, NIS dan NISN yang sudah kehilangan nol awal di sumber harus diperbaiki dari register resmi.

1. **Buat data baru saja** cocok untuk angkatan baru. **Perbarui data yang ada saja** untuk koreksi berdasarkan identitas yang sama. Gunakan **Buat baru dan perbarui yang ada** hanya jika daftar campuran sudah ditinjau. Impor pembaruan tidak menampilkan sandi lama.
2. Pilih jenis, berkas dan mode. Opsi pembuatan kelas yang belum tersedia memerlukan persetujuan. Jangan menggunakannya untuk menutupi salah ketik. Pilih **Periksa dan tampilkan pratinjau**.
3. Cocokkan tahun, rencana perubahan, duplikat serta baris gagal. Pratinjau belum membuat akun. Perbaiki sumber, ulangi pratinjau bila perlu dan konfirmasikan hanya baris yang telah diperiksa. Hindari dua petugas memperbarui daftar yang sama.
4. Biarkan halaman tetap terbuka selama pemrosesan bertahap. Catat jumlah berhasil dan gagal. Cetak kartu akun baru sebelum meninggalkan halaman, lalu unduh laporan kesalahan bila diperlukan. Jika terputus, periksa riwayat impor dua jam terakhir dan lanjutkan dari posisi server. Perubahan data setelah pratinjau dapat menyebabkan penolakan baris.
5. Cocokkan kembali lewat menu **Pengguna** dan ekspor resmi. Gunakan mode yang tepat untuk berkas perbaikan. Jangan membuat identitas baru hanya karena kelas berganti.

## Akses dan kenaikan kelas

- Filter **Pengguna** berdasarkan kelas, peran dan status. Centang hanya orang yang dimaksud. Pilih semua berlaku pada halaman aktif. Server membatasi 100 pilihan per tindakan. Cetak kartu tanpa sandi bila hanya nomor peserta dan panduan yang diperlukan.
- Akun baru dan reset memperoleh sandi acak satu kali. Reset memerlukan sandi administrator. Cetak dan serahkan secara tertutup. Sandi lama tidak dapat diambil kembali. Jika respons pembuatan hilang setelah tersimpan, verifikasi akun lalu reset hanya akun terkait. Siswa mengganti sandi pada login pertama.
- Sebelum kenaikan kelas, selesaikan seluruh percobaan dan verifikasi hasil tahun lama. Buat kelas tujuan baru pada tahun baru. Pilih **Naik atau pindah kelas**. Periksa contoh siswa dari kelas asal dan tujuan. Riwayat pendaftaran serta nilai lama dipertahankan. Penetapan lulus dan mutasi berbeda dari penghapusan data.
- Staf dapat merangkap guru dan pengawas sesuai penugasan. Identitas siswa harus terpisah dari staf. Nonaktifkan akun bila pemilik tidak lagi berhak. Perubahan kredensial atau status dapat memutus sesi sehingga hindari perubahan ketika ujian berjalan.

## Kebijakan dan distribusi

Di **Keamanan**, pilih batas minimum yang telah diizinkan server. `EXAM_STRICT_MODE=true` mewajibkan STRICT. Mengizinkan latihan melalui peramban memerlukan `EXAM_STRICT_MODE=false` serta `EXAM_ALLOW_REGULAR_BROWSER=true`. Guru hanya dapat memilih mode yang memenuhi batas. Perubahan aturan tenggang dan pengulangan diterapkan pada percobaan baru. Tutup sesi yang tidak lagi sesuai sebelum menaikkan batas.

Di **Aplikasi & SEB**, unggah hanya rilis Android yang dipastikan sah oleh operator. Di luar portal, verifikasi dengan `apksigner verify --verbose --print-certs`, periksa manifest, package, versionCode, versionName dan hitung SHA-256 seluruh APK. Pisahkan konfigurasi berikut.

| Pengaturan | Data |
|---|---|
| `ANDROID_ALLOWED_SIGNING_CERTIFICATES` | SHA-256 sertifikat penanda tangan resmi |
| `ANDROID_RELEASE_SHA256` | SHA-256 berkas APK yang boleh dipublikasikan |
| `ANDROID_MINIMUM_APP_VERSION` | versionCode terendah yang diterima untuk memulai |
| `ANDROID_PACKAGE_NAME` | Nama paket rilis sekolah yang diharapkan |

Daftar digest dipisahkan koma. Setelah cache konfigurasi diperbarui, masukkan versi yang sesuai manifest dan catatan rilis, unggah, periksa lalu publikasikan. Server memeriksa allowlist dan struktur dasar arsip. Verifikasi tanda tangan dan kesesuaian versi merupakan tugas operator sebelum menyetujui hash. Cabut rilis bermasalah dan beri tahu petugas. Jangan mengizinkan versi debug atau memasang artefak unsigned. Untuk rotasi, siapkan versi baru, uji dan distribusikan sebelum menaikkan minimum di luar sesi aktif.

Gunakan hanya profil dari alat Safe Exam Browser resmi. Cocokkan build, platform, ujian, BEK, CK dan URL keluar. Ikuti [Android](ANDROID.md) serta [SEB](SEB.md). Jangan mengirim kunci ke grup kelas. Uji portal **Aplikasi ujian** dari perangkat siswa sebelum simulasi.

## Mengatur sesi ujian

Guru menyiapkan naskah, kelas, peserta, durasi dan kebijakan, kemudian menjadwalkan ujian. Sebelum waktu buka, masuk ke **Pengawasan → Atur sesi** untuk mengubah waktu, ruang atau pengawas pada jadwal terbit. Periksa zona waktu dan sediakan jendela sekurangnya sepanjang durasi. Pilih pengawas aktif, masukkan alasan tanpa data sensitif dan konfirmasikan. Jika ada ruang atau pengawas yang dipakai bersama, periksa jadwal lain dahulu. Konfirmasi penggunaan bersama hanya bila pengaturan itu disengaja dan dapat diawasi.

Sampaikan jadwal baru ke guru, pengawas serta peserta. Perangkat yang telah diperiksa perlu mengulang verifikasi. Perubahan daftar pengawas mencabut token masuk lama bila digunakan. Pengawas yang ditugaskan membuat token baru melalui **Ganti token**. Periksa **Log audit** untuk alasan, jadwal lama dan jadwal baru. Pencarian menerima istilah yang tampil di layar atau kode aktivitas.

Percobaan yang sudah dibuat, jadwal yang sudah dibuka, dan nilai tidak dapat diedit melalui menu ini. Bila orang lain lebih dahulu memperbarui jadwal, buka kembali formulir untuk melihat keadaan terbaru.

## Penutupan

Periksa berita acara bersama pengawas. Minta guru menyelesaikan koreksi sebelum publikasi. Amankan ekspor, tinjau **Log audit**, jalankan [pencadangan dan verifikasi](BACKUP_RESTORE.md), lalu lakukan [retensi](PRIVACY.md) sesuai keputusan sekolah. Catat perangkat yang belum didukung dan keputusan tindak lanjut sebelum memperluas pilot.
