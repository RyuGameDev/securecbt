# Penilaian dan laporan

Nilai berasal dari versi soal dan bobot pada percobaan. Pengacakan hanya mengubah urutan tampilan. Sistem mencocokkan ID opsi asli. Jawaban kosong bernilai 0 dan tidak terkena penalti. Esai selalu membutuhkan keputusan guru, termasuk bila tidak dijawab.

| Jenis | Pemberian kredit |
|---|---|
| Pilihan tunggal, benar/salah | ID sama dengan kunci |
| Pilihan jamak | Tanpa kredit parsial, himpunan harus tepat. Dengan kredit parsial, proporsi opsi benar yang dipilih dikurangi proporsi pengecoh yang dipilih. Minimum 0. Memilih seluruh opsi tidak memberi kredit |
| Menjodohkan | Seluruh pasangan benar, atau proporsi pasangan yang cocok jika parsial aktif |
| Isian | Buang spasi di kedua ujung, normalisasi Unicode, lalu cocokkan dengan salah satu alternatif. Kepekaan huruf sesuai soal |
| Numerik | Terima angka hingga batas toleransi absolut termasuk kedua ujungnya. Koma dan titik sebagai pemisah desimal. Toleransi nol memerlukan nilai numerik sama |
| Esai | Guru membaca rubrik, menentukan poin 0 sampai bobot, dan mencatat alasan. Umpan balik dapat dilihat jika tinjauan diizinkan |

Penalti opsional berlaku jika jawaban terisi mendapat kredit nol. Poin per soal dibulatkan ke empat desimal. Jumlah poin dibagi total bobot lalu dibatasi ke rentang 0–1 dan dikalikan nilai maksimum (bawaan 100). Nilai akhir dibulatkan half-up ke dua desimal. Ketuntasan memakai nilai akhir yang dibulatkan. Selama esai menunggu koreksi, nilai akhir tetap NULL. Perubahan esai atau hitung ulang membatalkan publikasi percobaan tersebut.

## Rekap
Satu baris mewakili satu peserta dalam satu ujian. Jika ada lebih dari satu percobaan, nilai terbaik yang sudah lengkap dipakai. Jika sama, pilih percobaan terakhir. Riwayat percobaan lain tetap tersedia bagi guru. Kehadiran berdasarkan pencatatan manual atau mulai ujian. Statistik gabungan dinormalisasi ke persen, tanpa nilai tertunda. Kolom benar penuh, salah dan parsial berlaku untuk soal objektif terisi. Kolom kosong mencakup semua jenis, esai terisi dihitung terpisah.

Analisis butir memakai percobaan pertama yang selesai per peserta pada versi soal yang sama. Distribusi pilihan menggunakan label posisi **asli**. Persentase benar penuh memasukkan jawaban kosong dalam penyebut. Kategori deskriptif sulit di bawah 30%, sedang 30–70%, mudah di atas 70%. Esai tidak diklasifikasikan otomatis. Korelasi Pearson antara skor butir biner dan jumlah poin butir lain dilaporkan hanya bila ada setidaknya 30 pengamatan, versi soal serta bobot sebanding, tanpa esai atau skor bertingkat pada butir terkait dan variansi tidak nol. Ini ambang operasional untuk penyaringan internal. Penetapan validitas soal memerlukan tinjauan guru dan ahli pengukuran. Penanda tinjauan diberikan untuk korelasi di bawah 0,2 atau tingkat benar ekstrem pada minimal 10 respons.

Ekspor rinci memuat jawaban siswa dan hanya tersedia bagi pengajar yang memiliki ujian. Penerima bertanggung jawab menjaga kerahasiaannya. Gunakan XLSX bila format teks NIS dan NISN harus dipertahankan oleh Excel. Saat membuka CSV, impor kolom identitas sebagai teks.

Untuk laporan cetak singkat gunakan PDF A4 lanskap dengan ringkasan di atas tabel. Berkas XLSX mengulang baris judul pada setiap halaman. Saat mencetak daftar nilai yang lebar, gunakan pratinjau cetak. Pengaturan bawaan membagi lebar tabel hingga tiga halaman dengan empat kolom identitas pertama berulang. Sel panjang dapat dibaca melalui bilah rumus meski panjang teks melebihi tinggi baris yang didukung aplikasi lembar kerja.

Rujukan alur kerja meliputi [koreksi manual](https://docs.moodle.org/en/Quiz_manual_grading_report) dan [laporan statistik Moodle](https://docs.moodle.org/en/Quiz_statistics_report). Formula dan batasan di atas mendefinisikan perilaku aplikasi ini.
