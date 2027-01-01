# Pertukaran bank soal

Buka **Bank soal → Impor dan ekspor**. Pilih penugasan tujuan dan materi bawaan. Setiap impor menambah draf. Periksa ulang rumus, format, kunci, bobot, kesulitan, pemetaan kategori dan rubrik sebelum memilih status Siap. Satu kesalahan membatalkan seluruh transaksi. Maksimal 2 MB dan 200 soal per berkas. Jangan mengimpor berkas yang sama dua kali tanpa tujuan menggandakan soal.

## Templat XLSX atau CSV
Gunakan satu lembar tanpa rumus Excel. Judul dan urutan kolom harus sesuai templat. Gunakan UTF-8, pemisah koma atau titik koma untuk CSV. Kolom wajib adalah jenis, pertanyaan dan data kunci sesuai jenis. Materi kosong menggunakan nilai bawaan. Kesulitan diisi mudah, sedang atau sulit. Bobot dalam poin. Kolom acak, parsial dan peka_huruf menerima 0 atau 1. Penalti dalam persen dari bobot. Tuliskan huruf yang posisinya tetap di kolom tetap, dipisahkan koma.

| Jenis | Pilihan dan kunci |
|---|---|
| single | Isi sekurangnya dua pilihan A–J dan satu huruf kunci |
| multiple | Sedikitnya dua huruf benar dipisah koma dan satu pengecoh |
| boolean | Benar atau Salah |
| matching | Satu pasangan per kolom pilihan, pisahkan pernyataan dan jawaban dengan `=>`. Kosongkan kunci |
| short | Tulis alternatif dipisah garis tegak |
| numeric | Angka desimal dengan titik dan toleransi absolut nonnegatif |
| essay | Isi rubrik pada kunci atau formulir impor |

Ekspor bank guru mencakup versi terkini soal pribadi yang belum diarsipkan. Kunci terdapat dalam workbook, sehingga perlakukan berkas sebagai bahan rahasia. Spreadsheet ini untuk pertukaran. ID, histori dan izin tidak disalin, seluruh baris diarahkan ke penugasan yang dipilih. Rujukan gambar menggunakan UUID lokal. Saat berpindah server, lakukan pemindahan basis data dan media sesuai panduan pemulihan. Isi yang mengandung karakter pemisah literal (garis tegak pada isian dan tanda => pada pernyataan) perlu ditinjau.

## Batas kompatibilitas Moodle
- [GIFT resmi](https://docs.moodle.org/en/GIFT_format). Teks biasa UTF-8, satu blok per soal dengan baris kosong antarbagiannya. Judul opsional, pilihan tunggal, T/F, isian dengan beberapa sinonim, pasangan sederhana, numerik satu nilai dengan toleransi, dan esai dengan rubrik dari formulir. Contoh `Hasil dua kali tiga {=6 ~4 ~5}`.
- [Moodle XML resmi](https://docs.moodle.org/en/Moodle_XML_format). Akar quiz, multichoice tunggal dan beberapa jawaban dengan bobot benar seragam, truefalse, shortanswer tanpa wildcard, numerical dengan satu jawaban dan toleransi, matching sederhana dan essay. Teks HTML melalui sanitasi server. Kategori sumber dilewati. Rubrik menggunakan graderinfo atau nilai dari formulir.
- Tidak ada dukungan menyeluruh untuk calculated, cloze, embedded files, GIFT dengan escape atau persentase, rentang numerik majemuk, tata letak khusus, plugin, konversi satuan, format berkode, dan umpan balik tiap opsi. Beberapa bentuk ditolak, metadata lain seperti ID eksternal, hint dan feedback per opsi diabaikan. Pada XML pilihan jamak, periksa sendiri apakah nilai parsial sesuai kebijakan sekolah. Sistem tidak menyalin aturan penilaian Moodle secara penuh.
- Berkas dengan DTD atau entitas khusus ditolak. Jangan mengunggah data pribadi, URL luar, skrip atau konten tanpa hak penggunaan. Uji dengan salinan kecil sebelum impor satu bank.
