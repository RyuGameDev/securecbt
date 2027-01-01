# Pengukuran beban lokal

**Keputusan sementara hanya untuk simulasi kecil dan bertahap.** Kapasitas cPanel, jaringan sekolah, Android dan SEB belum diukur. Dalam lonjakan 500 akun, p95 simpan dan pengumpulan melebihi waktu tunggu permintaan aplikasi. Jangan memakai angka ini sebagai jaminan kapasitas hosting atau persetujuan untuk ujian bernilai tinggi.

## Metode

Uji sintetis lokal memakai Windows, 6 CPU logis, RAM 16 GiB, Node.js 24, PHP 8.4.29 dengan OPcache CLI dan empat proses server pengembangan PHP pada loopback. Setiap proses melayani satu permintaan pada satu waktu. MySQL 8.4.13 InnoDB memakai server lokal yang sama. Gunakan hanya perangkat dan basis data uji yang dimiliki atau diizinkan. Alat menolak origin selain loopback dan skema selain akhiran `_load_test`. Lihat [petunjuk menjalankan](../tests/README.md).

- Tiap peserta memiliki cookie sesi sendiri. Permintaan dibagi bergiliran pada empat port. Akun memakai bcrypt dengan biaya 10, sesi dan cache memakai basis data, tampilan Blade sudah dikompilasi. Jumlah soal tujuh, termasuk tiga permintaan gambar dan satu esai per siswa. Tidak ada TLS eksternal, attestasi, pemuatan halaman penuh di browser, render dokumen atau koneksi bot pada pengukuran ini.
- Empat pengawas login. Kelompok siswa meminta formulir, login, membuka beranda dan memulai PRACTICE serentak per tahap. Alat menunggu respons seluruh peserta sebelum tahap berikutnya untuk menimbulkan lonjakan. Setiap tahap menggunakan percobaan baru. Pengawas bergantian memeriksa monitor dengan ETag di latar belakang, menunggu sekitar dua detik setelah respons.
- Uji meliputi heartbeat awal dan sesudah soal 2, 4, 6, delapan penguncian, penerbitan kode serta pembukaan bersamaan, soal, media, autosave dan pengumpulan bersamaan. Sepersepuluh peserta mengulang permintaan simpan pertama dengan UUID dan isi yang sama seperti ketika tanda terima hilang. Pengujian putus sambung di browser dilakukan terpisah.
- Jeda berpikir diabaikan. Heartbeat pada uji lonjakan memakai titik pemeriksaan, bukan timer per peserta yang terus berjalan. Waktu tunggu alat HTTP 120 detik. Aplikasi membatalkan fetch pengerjaan setelah 12 detik, dapat kehilangan konfirmasi dan memerlukan pemeriksaan ulang. Respons sukses yang sangat lambat tetap dihitung berhasil oleh alat.
- Persentil menggunakan peringkat terdekat dari awal permintaan hingga isi dibaca dan diperiksa, termasuk antrean. Status login 302 dan ETag 304 yang diharapkan dihitung berhasil. Throughput dihitung dari awal sampai akhir satu kelompok. Jumlah permintaan bervariasi karena polling.
- CPU dan RAM mencakup seluruh mesin beserta beban lain saat pengujian. Sampel RAM serta koneksi diambil kira-kira tiap detik sehingga lonjakan singkat bisa terlewat. Questions, Connections dan Slow_queries adalah selisih penghitung global MySQL, termasuk telemetri dan kemungkinan aktivitas lokal lain. Ambang slow query 10 detik terlalu besar untuk menilai performa tiap query singkat. Innodb_deadlocks tidak tersedia pada sumber status ini. Nilai null berarti tidak terukur.

## Hasil pengujian dengan cache konfigurasi dan rute

| Siswa | Durasi (d) | Permintaan | Galat | Rata-rata (ms) | p95 (ms) | p99 (ms) | Maks. (ms) | Req/d | Serentak maks. |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 30 | 25,34 | 847 | 0% | 431,67 | 864,72 | 1.788,05 | 2.180,28 | 33,42 | 31 |
| 100 | 76,75 | 2.685 | 0% | 1.445,29 | 3.912,28 | 5.449,37 | 6.545,69 | 34,98 | 101 |
| 300 | 221,13 | 7.914 | 0% | 4.016,51 | 9.432,60 | 15.699,35 | 20.686,34 | 35,79 | 301 |
| 500 | 343,27 | 13.134 | 0% | 6.324,11 | 13.380,16 | 28.298,41 | 36.234,04 | 38,26 | 501 |

Durasi dalam detik. Kolom serentak mencakup permintaan aktif dan yang masih mengantre di sisi penghasil beban. Angka ini berbeda dari jumlah proses PHP yang dapat bekerja bersamaan.

### P95 per operasi dalam milidetik

| Siswa | Login | Mulai | Heartbeat | Soal | Media | Simpan | Buka | Kumpulkan | Monitor |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 30 | 2.022 | 2.049 | 620 | 769 | 321 | 798 | 585 | 805 | 927 |
| 100 | 6.277 | 3.828 | 1.972 | 3.567 | 656 | 4.703 | 1.383 | 2.851 | 3.750 |
| 300 | 19.847 | 11.474 | 7.145 | 7.658 | 1.866 | 9.599 | 519 | 8.730 | 9.155 |
| 500 | 34.571 | 20.001 | 11.981 | 11.446 | 3.076 | **12.612** | 469 | **12.291** | 13.525 |

### Sumber daya

| Siswa | CPU rata-rata / puncak | RAM terpakai puncak (MiB) | Kenaikan (MiB) | MySQL Questions | Koneksi baru | Terhubung / aktif puncak | Slow queries |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 30 | 68,81% / 84,65% | 7.312,41 | 45,09 | 15.714 | 847 | 5 / 6 | 0 |
| 100 | 74,91% / 93,70% | 7.362,62 | 64,03 | 49.124 | 2.685 | 5 / 6 | 0 |
| 300 | 80,90% / 99,78% | 7.560,36 | 200,03 | 147.780 | 7.915 | 6 / 6 | 0 |
| 500 | 78,33% / 96,61% | 7.492,84 | 42,72 | 246.161 | 13.134 | 5 / 6 | 0 |

Threads_running dapat mencakup pekerja internal DB. Penghitung dan sampel terpisah tidak membuktikan jumlah koneksi serentak pengguna. Pada staging gunakan metrik pool PHP, waktu tunggu, pemakaian per proses, CPU, disk, bandwidth, koneksi DB dan ringkasan query lambat yang dianonimkan.

## Integritas dan perubahan

Seluruh 24.580 permintaan pada empat tahap mencapai respons yang diharapkan dalam batas alat. Rekonsiliasi memeriksa 930 percobaan dengan tujuh jawaban per percobaan. Bersama satu percobaan untuk tes balapan dalam skema yang sama, pemeriksaan SQL menemukan 931 awal dan 931 pengumpulan, 6.511 jawaban unik pada revisi 1, 33 pembukaan serta nol percobaan aktif. Pengujian terpisah dengan dua permintaan simultan menghasilkan satu percobaan, simpan 200 dan 409, retry idempoten, pembatasan 423 saat terkunci, kode 200 dan 422, serta satu catatan pengumpulan.

Uji awal mendeteksi konflik kunci rentang InnoDB saat membuat percobaan dan saat memproses kode buka. Jalur tersebut kini mengurutkan mulai melalui kunci akun serta mencari percobaan dan kode aktif lewat kunci primer di bawah transaksi. Pengukuran berikut membandingkan dua pelaksanaan sesudah perubahan itu.

| Siswa | P95 sebelumnya (ms) | P95 dengan cache dan pembatas baru (ms) | Questions sebelumnya | Questions sesudah |
|---:|---:|---:|---:|---:|
| 30 | 746,60 | 864,72 | 20.077 | 15.714 |
| 100 | 2.390,53 | 3.912,28 | 63.740 | 49.124 |
| 300 | 8.025,85 | 9.432,60 | 197.266 | 147.780 |
| 500 | 25.258,69 | 13.380,16 | 348.964 | 246.161 |

Versi kedua menggunakan pembatas per akun dan operasi dengan kenaikan atomik, cache konfigurasi dan cache rute. Jumlah perintah DB turun, tetapi waktu respons memburuk pada tiga kelompok pertama. Kondisi sistem berubah dan hanya ada satu putaran per kombinasi. Belum ada dasar untuk menyimpulkan sebab akibat atau titik kapasitas. Tersedia [JSON sebelum](../tests/results/benchmark-before.json) dan [JSON sesudah](../tests/results/benchmark.json), termasuk metrik per tahap.

## Rekomendasi operasional

Mulai dari simulasi staf dan kelompok kecil. Sebar waktu login serta mulai, siapkan cache media sebelum jadwal, pisahkan impor, ekspor besar dan backup dari jam sibuk. Jangan menurunkan keamanan hash atau menonaktifkan validasi untuk mengejar angka. Uji ukuran soal dan gambar yang sebenarnya, frekuensi heartbeat, pembatas proses PHP, waktu tunggu perangkat, sertifikat dan jaringan sekolah pada staging berizin. Ulangi beberapa kali dengan pengguna tersebar serta lonjakan, termasuk pengumpulan menjelang tenggat, lalu tentukan kapasitas melalui [kriteria pilot](PILOT.md).

## Kedatangan bertahap

Dua pelaksanaan terpisah menggunakan skema sintetis masing-masing, empat proses PHP dengan OPcache dan cache konfigurasi. Peserta masuk berselang 375 ms, mengerjakan tujuh soal dengan jeda 12–18 detik, memuat tiga media dan mengirim heartbeat tiap 9,3–10,7 detik. Permintaan pengerjaan dibatasi 12 detik tanpa percobaan ulang oleh alat. Pengawas turut memantau. Durasi ini disingkat untuk laboratorium.

| Siswa selesai | Permintaan | Galat | Durasi (detik) | Heartbeat | P95 semua (ms) | P95 simpan (ms) | P95 kumpulkan (ms) |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 30 | 1.031 | 0 | 122,74 | 301 | 252,70 | 211,73 | 220,92 |
| 100 | 3.284 | 0 | 147,18 | 1.004 | 438,80 | 571,64 | 147,93 |

Puncak peserta aktif mencapai 30 dan 100, sedangkan permintaan HTTP yang sedang berlangsung mencapai 6 dan 36. [Hasil JSON](../tests/results/benchmark-paced.json) memuat sebaran per operasi. Perbedaan pola kedatangan, waktu berpikir dan kondisi host membatasi perbandingan langsung dengan lonjakan. Ulangi pada infrastruktur sasaran.
