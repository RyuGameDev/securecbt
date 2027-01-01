# Model ancaman

Aset utama meliputi identitas siswa, kredensial, soal belum terbit, kunci, jawaban, nilai, keputusan pengawas dan kontinuitas ujian. Pelaku bisa berupa peserta, akun staf di luar penugasan, orang yang memegang sesi curian atau administrator berprivilege. Batas kepercayaan meliputi jaringan sekolah, perangkat pribadi, server bersama, database, penyedia media dan operator cadangan. Daftar berikut adalah sasaran kontrol, bukan jaminan atau hasil pengujian.

| Ancaman | Kontrol dan kategori | Risiko sisa / penanganan |
|---|---|---|
| Browser biasa, Safari, spoofing User-Agent atau header statis | Cegah akses STRICT tanpa sesi dan bukti klien yang diterima server | Kunci SEB bisa bocor. Rotasi konfigurasi dan batasi masa akses |
| Skrip API, otomasi, ekstensi browser dan manipulasi JavaScript | Cegah akses objek dengan policy, batasi laju dan kirim satu soal. Kurangi dengan SEB atau WebView | Skrip pada klien sah dan browser latihan tetap mungkin |
| Replay permintaan, perubahan isi dan jam klien | Nonce sekali pakai pada bukti native, server menentukan tenggat, versi jawaban dan kunci transaksi | Sinkronkan jam server, sediakan persetujuan tambahan waktu |
| Pembajakan sesi, pencurian token dan login ganda | HTTPS, cookie HttpOnly, SameSite, rotasi, CSRF, ikatan sesi dan perangkat, pencabutan saat reset | Cookie dicuri dari klien aktif tetap risiko, perlu prosedur pemindahan |
| Modifikasi APK, root, emulator | Kurangi dengan tantangan dan validasi attestasi hardware, identitas penanda tangan dan boot terverifikasi. Tolak STRICT bila validasi gagal | Compromise pascaattestasi, firmware berbahaya dan rantai kepercayaan tidak lengkap |
| Overlay, aplikasi mengambang, perekaman dan tangkapan layar | Kurangi dengan FLAG_SECURE dan pembatasan overlay sesuai API. Mode managed bila dikelola | Tidak mengendalikan kamera kedua, OS yang dimodifikasi atau semua overlay sistem |
| Split screen, perpindahan aplikasi, latar belakang, layar mati | Deteksi lifecycle, klasifikasi, sembunyikan konten dan kunci sesuai kebijakan | Panggilan masuk dan aksesibilitas bisa memberi sinyal serupa |
| IDOR, perubahan ID peserta, soal atau media, eskalasi hak | Cegah melalui konteks peran, kepemilikan, penugasan, pendaftaran dan media versi | Uji negatif per endpoint dan tiap perubahan skema |
| Kebocoran kunci dan perubahan nilai | Proyeksi aman, versi tetap, koreksi manual dengan alasan, publikasi eksplisit, ekspor terbatas | Staf berwenang dapat menyalin soal. Audit perlu ditinjau operator berbeda |
| XSS, unggahan berbahaya, bom dekompresi, formula spreadsheet | Sanitasi HTML, CSP, batas ukuran dan piksel, decode dan encode ulang, sel teks eksplisit | Patch library parser. Batasi sumber impor dan uji berkas anomali |
| Orang dalam, administrator database atau hosting | Minimalisasi akses, pencatatan tindakan, rotasi kunci, inspeksi backup dan pembatasan ruang publik | Akses root dapat mengubah aplikasi serta log. Salin bukti audit ke lokasi terpisah |
| Jaringan terputus, cache kosong, cron tertunda, banyak koneksi | Retry idempoten, pemanasan media, finalisasi saat akses dan cron, uji kapasitas lokal dan staging | Jawaban belum dikonfirmasi dapat hilang saat perangkat rusak. Sediakan ruang cadangan |
| Salah deteksi dan kebutuhan aksesibilitas | Tidak menuduh karena blur atau heartbeat. Verifikasi manusia, kode sekali pakai dan tambahan waktu beralasan | Catat insiden, sediakan akomodasi dan prosedur keberatan |

## Respons insiden
Hentikan penerbitan baru bila ada indikasi kebocoran. Identifikasi sesi dan jangka waktu yang terdampak. Simpan audit terbatas, cabut akses terkait, ganti kunci yang bocor dan verifikasi integritas nilai bersama pejabat sekolah. Jangan menghapus percobaan terkunci untuk memperbaiki koneksi. Gunakan pengawas yang ditugaskan, dokumentasikan keputusan dan periksa ulang hasil sebelum publikasi.

Tidak ada jaminan antikecurangan absolut. Pengawasan ruang tetap diperlukan. Sistem tidak memerlukan kamera untuk mengawasi siswa, mikrofon, data biometrik, GPS, daftar aplikasi atau layanan aksesibilitas untuk mengontrol perangkat.
