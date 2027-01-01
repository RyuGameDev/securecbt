# School CBT

Sistem ujian satu sekolah untuk SMA di Indonesia. Satu instalasi memuat identitas sekolah, pengguna, penugasan akademik, bank soal, ujian, pemantauan, penilaian dan pelaporan. Antarmuka utama berbahasa Indonesia. Nama aplikasi, nama sekolah, logo, warna, label administrator, zona waktu serta kebijakan diatur di server.

**Status versi web 0.1.0-dev** — tersedia untuk demonstrasi dan pengujian teknis terisolasi. Jangan memakai ujian bernilai tinggi sebagai uji pertama. Android fisik, Lock Task, aplikasi SEB resmi, bot Telegram nyata dan hosting sekolah memerlukan validasi tersendiri. Periksa [hasil pengujian](docs/TESTING.md), [kinerja lokal](docs/PERFORMANCE.md) serta [daftar penerimaan perangkat](docs/DEVICE_CHECKLIST.md).

## Mulai dari sini

| Tujuan | Panduan |
|---|---|
| Menjalankan web dan data demo pada komputer pengembangan | [Instalasi lokal](web/README.md) |
| Menyiapkan produksi di subdomain HTTPS dan cPanel | [Deployment](docs/DEPLOYMENT.md), [pencadangan dan pemulihan](docs/BACKUP_RESTORE.md) |
| Menyiapkan APK universal, penandatanganan dan kepercayaan perangkat | [Build Kotlin](android/README.md), [protokol Android](docs/ANDROID.md) |
| Menyiapkan iPhone, iPad, Windows atau macOS | [Profil resmi Safe Exam Browser](docs/SEB.md) |
| Melatih pengguna | [Administrator](docs/ADMIN_GUIDE.md), [guru](docs/TEACHER_GUIDE.md), [pengawas](docs/PROCTOR_GUIDE.md), [siswa](docs/STUDENT_GUIDE.md) |
| Menguji dan memutuskan skala penggunaan | [Laboratorium](tests/README.md), [pengujian](docs/TESTING.md), [pilot sekolah](docs/PILOT.md) |

## Demo terpandu

Gunakan instalasi pengembangan kosong dan perintah `php artisan cbt:demo` sesuai petunjuk lokal. Kredensial dihasilkan acak dan hanya ditampilkan ketika data dibuat. Tidak ada kata sandi produksi bawaan. Simpan akses demo secara privat. Gunakan profil peramban yang berbeda untuk masing-masing peran.

1. Masuk sebagai administrator. Periksa 100 siswa fiktif pada kelas X–XII, enam guru, empat pengawas, kelas, mata pelajaran, ruang, periode dan penugasan. Tinjau templat impor dan data duplikat. Buka **Pengawasan** untuk melihat jadwal seluruh sekolah.
2. Sebagai guru, buka **Bank soal**. Tinjau soal bergambar, rumus dan tujuh jenis soal. Coba duplikasi, sunting draf, bandingkan versi dan periksa pratinjau. Lihat **Ujian** untuk mempertimbangkan distribusi materi, pengacakan, durasi, peserta dan pengawas.
3. Sebagai siswa contoh, buka **Jadwal ujian → Latihan numerasi dan aljabar**. Terima tata tertib, mulai, jawab dan tandai ragu-ragu. Tunggu konfirmasi tersimpan sebelum memuat ulang. Nomor, pilihan, jawaban dan batas waktu mengikuti data server.
4. Sebagai pengawas yang ditugaskan, buka sesi terkait. Periksa peserta, kunci untuk latihan dengan alasan, terbitkan kode satu kali dan gunakan pada layar siswa yang bersangkutan. Waktu terus berjalan. Coba kumpulkan, periksa waktu tanda terima dan unduh berita acara.
5. Sebagai guru, periksa **Buku nilai → Asesmen awal matematika** untuk contoh hasil yang telah diterbitkan. Uji koreksi esai, penahanan nilai, publikasi serta ekspor di jadwal tersendiri. Sebagai siswa, periksa **Hasil ujian**. Jadwal ketat yang akan datang membutuhkan klien terverifikasi.

## Cakupan dan keputusan teknis

- Laravel 13, PHP 8.4, MySQL InnoDB, Blade, Bootstrap 5, Tiptap dan KaTeX. Aset dibangun lebih dahulu dengan Vite. Produksi memakai HTTP biasa melalui HTTPS, polling adaptif, cache, sesi dan cron. Tidak memerlukan proses Node.js, worker persisten, Redis, Docker atau API berbayar.
- Keanggotaan kelas memiliki histori. Empat peran dapat digabung sesuai kebutuhan dengan otorisasi berdasarkan tindakan, kepemilikan dan penugasan. Kartu kredensial baru dibatasi. Jadwal peserta mengikuti penugasan guru. Identitas pengawas hanya memberi wewenang pada sesi yang ditugaskan.
- Satu sesi memuat satu penugasan dan kelas, ruang serta satu atau beberapa pengawas. Percobaan menyimpan referensi versi soal, urutan, bobot dan kebijakan. Penilaian, tenggat, konfirmasi simpan, penguncian dan pembukaan diverifikasi di server.
- [Pertukaran soal](docs/QUESTION_IMPORT.md) mendokumentasikan dukungan parsial Moodle GIFT/XML dan format XLSX. [Aturan penilaian](docs/GRADING.md) menjelaskan kredit parsial, rubrik, skala dan batas statistik. [Media](docs/MEDIA_STORAGE.md) memakai penyimpanan lokal secara bawaan. Telegram opsional memerlukan persetujuan dan pemeriksaan terpisah.
- STRICT memerlukan kredensial Android terverifikasi atau profil SEB yang sesuai. COMPATIBILITY membutuhkan izin sekolah untuk keterbatasan yang diterima. PRACTICE menerima peramban biasa bila diaktifkan. Kebijakan tidak dikurangi otomatis. Klien tidak menjamin pencegahan mutlak terhadap kecurangan.
- Jawaban yang sudah dikonfirmasi server dipertahankan saat muat ulang. Jawaban yang belum diakui dicoba ulang selama halaman aktif dan sesi mengizinkan. Menutup aplikasi sebelum konfirmasi dapat menghilangkan isian lokal. Android menyimpan antrean kejadian secara terenkripsi.

## Untuk pengembang dan operator

Baca [aturan kontribusi](AGENTS.md), [arsitektur](docs/ARCHITECTURE.md), [model data dan ERD](docs/DATABASE.md), [model ancaman](docs/THREAT_MODEL.md), [keamanan](docs/SECURITY.md) serta [privasi](docs/PRIVACY.md). Periksa [roadmap](ROADMAP.md), [kemajuan](PROGRESS.md) dan [catatan perubahan](CHANGELOG.md). Jangan menyertakan kredensial, dump, kunci, data pribadi, media ujian, konfigurasi SEB privat atau cache pada arsip sumber.

Nama School CBT dan identitas contoh hanya bawaan konfigurasi. Rujukan alur pengajaran dari Moodle dan integrasi klien SEB tidak menyatakan afiliasi maupun sertifikasi. Lisensi distribusi kode sekolah ditentukan pemilik proyek. Setiap dependensi tetap tunduk pada lisensinya sendiri.
