# Pedoman pengembangan

## Batas sistem
Satu sekolah per instalasi. Gunakan Bahasa Indonesia formal untuk pengguna. Baca ROADMAP.md, PROGRESS.md dan dokumen domain yang relevan. Aplikasi merupakan monolit Laravel 13, MySQL InnoDB, Blade, Bootstrap 5 dan Vite. Aplikasi Android Kotlin dan Safe Exam Browser memakai kontrak server yang sama. Produksi harus dapat berjalan tanpa daemon, Node.js, Redis atau layanan berbayar.

## Aturan permanen
- Simpan identitas, batas keamanan dan kredensial deployment di konfigurasi server. Jangan menulis .env melalui web. Jangan memasukkan rahasia, kartu akses, data pribadi, kunci privat atau dump ke Git.
- Hanya empat peran. Periksa akun, peran, penugasan, pemilik objek dan konteks pada server. Hindari bypass global untuk Developer. Pengawas tidak membaca jawaban atau nilai.
- Semua akses pengerjaan dan media melewati gerbang ujian. STRICT gagal tertutup jika bukti tidak sah. Tidak ada penurunan kebijakan otomatis. Jangan percaya User-Agent, header statis, jam perangkat, ID dari form atau boolean aplikasi.
- Gunakan transaksi dan kunci baris dengan urutan konsisten. Simpan versi soal, bobot, urutan dan kebijakan per percobaan. Perubahan nilai wajib tercatat. Jangan pernah mengirim kunci bersama soal siswa.
- Minimalkan data. Jangan catat password, kode buka, token, isi jawaban, URL bot atau identitas sensitif di log. Aset bersifat privat. Validasi dan sanitasi di server. Jangan melakukan pengawasan invasif.
- Pisahkan pengontrol HTTP, layanan domain, otorisasi, dan tampilan. Gunakan PSR-12, Laravel Pint, validasi eksplisit, parameter terikat, foreign key, indeks dan migrasi yang dapat ditelusuri. Utamakan komponen Blade dengan label dan fokus yang jelas. Ikon memerlukan nama yang dapat diakses.
- Uji tiap fase, perbaiki regresi terlebih dahulu, catat perintah, keterbatasan, dan hasil yang benar-benar dijalankan. Gunakan MySQL khusus uji dengan nama berakhiran _test. Jangan jalankan operasi destruktif pada data sekolah. Batasi uji beban pada target lokal atau target berizin.
- Tidak ada data demo di produksi, tombol mati, respons palsu, atau pemeriksaan keamanan semu. Tandai uji perangkat yang tidak dijalankan sebagai NOT TESTED. Pisahkan emulator dari perangkat fisik.

## Kriteria penerimaan
Semua alur empat peran harus lulus pembatasan lintas kelas dan sesi, impor 500 akun dengan nol awal, tujuh jenis soal, media, pengacakan stabil, autosave idempoten, tenggat server, koreksi, publikasi, XLSX asli, penguncian dan pemulihan. Tinjau hasil uji konkurensi, E2E responsif, keamanan, restore, kapasitas dan aksesibilitas. APK harus dapat dibangun. Validasi perangkat fisik Android dan SEB pada platform sasaran serta latihan pemulihan sekolah diperlukan sebelum penggunaan bernilai tinggi. Catat risiko sisa tanpa menjanjikan pencegahan kecurangan mutlak.
