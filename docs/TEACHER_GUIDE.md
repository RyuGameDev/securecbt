# Panduan guru

Gunakan **Kelas saya** untuk mencocokkan mata pelajaran, kelas, tahun ajaran dan semester. Minta administrator memperbaiki penugasan yang keliru sebelum membuat soal. Pengajar melihat ujian yang dimiliki dalam konteks tugasnya. Pengawasan dan pembukaan kunci memerlukan penugasan pengawas tersendiri.

## Menyiapkan soal

1. Masuk ke **Bank soal → Buat soal**. Pilih jenis dan penugasan. Isi materi, tingkat kesulitan, kompetensi, tag serta bobot positif. Pilih **Draf** bila masih perlu diperiksa.
2. Tulis pertanyaan pada editor. Gunakan toolbar untuk format, daftar, tabel, superskrip, subskrip dan gambar. Saat unggah, berikan deskripsi alternatif. Tunggu sampai gambar termuat sebelum menyimpan. Gambar pada pilihan diunggah melalui toolbar pilihan itu sendiri.
3. Untuk rumus, pilih tombol kalkulator dan ketik misalnya `\frac{a}{b}+\sqrt{x}` tanpa pembatas, atau gunakan `\(x^2\)` langsung. Periksa hasil render di pratinjau. Hindari menyalin gambar dari laman luar.
4. Lengkapi kunci atau rubrik dan pembahasan. Gunakan tabel di bawah untuk memeriksa isian. **Simpan dan tinjau**, baca kembali soal beserta opsi, periksa bobot dan ubah menjadi **Siap digunakan**.
5. Jika sekolah mengizinkan, pilih pengajar penerima pada bidang berbagi. Penerima dapat membaca kunci. Gunakan duplikasi untuk membuat salinan pribadi. Hanya bagikan materi yang memang boleh dibaca penerima.

| Jenis | Hal yang perlu diperiksa |
|---|---|
| Pilihan ganda | Dua sampai sepuluh pilihan terisi dan tepat satu benar. Biarkan kosong pilihan yang tidak diperlukan. Gunakan **Posisi tetap** bila opsi bergantung pada urutan |
| Pilihan ganda kompleks | Sedikitnya dua benar dan satu pengecoh. Tetapkan apakah kredit parsial diperbolehkan |
| Benar atau salah | Pilih nilai kebenaran secara eksplisit |
| Menjodohkan | Tulis pernyataan dan pasangan benar pada baris yang sama. Opsi akan diacak |
| Isian singkat | Satu jawaban yang diterima per baris. Tinjau penggunaan huruf besar dan kecil |
| Numerik | Nilai acuan dan toleransi absolut. Contoh acuan 3,14 dengan toleransi 0,01 menerima 3,13 sampai 3,15 |
| Esai | Tuliskan rubrik dengan poin yang jumlahnya sama dengan bobot soal. Penilaian dilakukan guru |

Cari soal dengan teks, materi, tag atau pembuat, lalu gunakan filter jenis, penugasan, kesulitan dan status. Riwayat penggunaan tersedia di pratinjau. Setiap penyuntingan menyimpan versi baru. Ujian yang sudah dijadwalkan tetap mengacu pada versi yang ditetapkan. Pengarsipan mengeluarkan soal dari pemilihan baru. Untuk berkas XLSX, CSV, GIFT dan XML lihat [format serta batas kompatibilitas](QUESTION_IMPORT.md).

## Membuat jadwal

1. Pilih **Ujian → Buat ujian**. Tentukan penugasan dan pilih **Muat kelas dan soal** sebelum mengisi formulir. Mengganti konteks memuat ulang halaman.
2. Isi judul, jenis, waktu mulai dan berakhir menurut zona sekolah, durasi, toleransi kedatangan, jumlah percobaan dan petunjuk. Waktu peserta dibatasi durasi atau waktu tutup, mana yang lebih dahulu. Tanpa batas terlambat, peserta yang mulai pada akhir jendela hanya punya sisa waktu.
3. Pilih ruang, seluruh kelas atau siswa tertentu, serta satu atau lebih pengawas. Pilih kebijakan klien sesuai komputer dan ponsel yang sudah diuji. Kosongkan token bila tidak diperlukan. Sampaikan token secara aman kepada pengawas. Putuskan apakah penambahan waktu diperbolehkan.
4. Untuk paket identik gunakan pemilihan manual dan atur bobot. Untuk variasi setara pilih metode kisi-kisi. Contoh 40 soal dari bank 100 dapat memakai 10 aljabar mudah, 15 aljabar sedang, 10 geometri sedang dan 5 geometri sulit. Periksa ketersediaan pada setiap kelompok serta total bobot. Pilih pengacakan soal dan opsi bila sesuai.
5. Navigasi **Bebas** mengizinkan kembali. Pilihan **Berurutan** melarang kembali setelah perpindahan dikonfirmasi. Jelaskan aturan sebelum mulai. Tetapkan nilai maksimum, KKM/KKTP, izin tinjauan dan izin pembahasan.
6. Simpan draf dan pilih **Pratinjau siswa**. Pratinjau menampilkan contoh susunan tanpa membuat percobaan siswa. Pastikan gambar, rumus dan opsi benar. Periksa peserta. Klik **Periksa dan jadwalkan** hanya setelah daftar final. Jika preflight gagal, perbaiki penyebab, muat versi yang benar ke draf dan ulangi.
7. Status berubah dari terjadwal menjadi berlangsung sesuai jam server. Pantau progres peserta di detail ujian. Perubahan bank soal tidak memperbaiki otomatis kesalahan yang sudah masuk ke versi ujian. Untuk sengketa kunci, dokumentasikan dan ikuti keputusan sekolah sebelum menerbitkan hasil.

## Menilai dan menerbitkan

1. Pastikan semua peserta sudah mengumpulkan atau mencapai tenggat. Pilih **Tutup ujian** untuk menutup lebih awal hanya setelah konfirmasi pengawas dan tidak ada percobaan aktif.
2. Di **Buku nilai**, buka ujian dan pilih **Koreksi** atau **Tinjau** pada percobaan. Esai yang belum dinilai membuat hasil tertunda. Isi poin sesuai batas rubrik, alasan dan umpan balik, lalu simpan. Periksa setiap esai.
3. Gunakan **Hitung ulang** dengan alasan bila perlu. Perintah ini memakai kunci versi asli dan mempertahankan penilaian manual. Setiap perubahan nilai dicatat dan nilai yang berubah perlu dipublikasikan kembali. Bila dua guru membuka versi berbeda, muat ulang sebelum melanjutkan koreksi.
4. Periksa statistik dan distribusi opsi. Jangan menyimpulkan validitas soal dari sampel kecil. Lihat [cara penghitungan](GRADING.md). Pastikan tidak ada hasil tertunda yang terlewat.
5. Pilih **Publikasikan nilai lengkap**. Tindakan berlaku untuk seluruh nilai lengkap dalam ujian, termasuk peserta di luar filter. Gunakan **Tahan publikasi** jika memerlukan koreksi lanjutan. Tinjauan jawaban hanya tersedia bagi pemilik hasil sesuai pilihan ujian.
6. Filter rekap menurut ujian, kelas, mapel, tahun, semester, tanggal atau status. Pilih Excel, CSV atau PDF. Gunakan Excel untuk mempertahankan nol awal. **Excel beserta jawaban** berisi data sensitif dan hanya boleh dibagikan kepada penerima yang berhak.
7. Pada detail ujian pilih **Buat remedial** untuk peserta dengan nilai terbaik di bawah ambang atau **Buat susulan** untuk mereka yang belum mengikuti ujian. Periksa lagi daftar, versi soal terbaru, waktu, pengawas dan izin. Keduanya merupakan ujian baru yang terkait dengan ujian asal. Riwayat dan skor asal dipertahankan. Arsipkan setelah masa keberatan selesai.
