# Peramban ujian Android

Satu aplikasi untuk banyak sekolah. Alamat origin ditetapkan di perangkat. Login, identitas dan materi ujian berasal dari instalasi sekolah.

## Persiapan build

Gunakan JDK 17, SDK Android dengan platform 36 dan Build Tools 35.0.0. Pasang melalui Android Studio atau sdkmanager resmi setelah menyetujui lisensi yang sesuai. Tunjuk JAVA_HOME dan ANDROID_HOME ke instalasi lokal. Wrapper Gradle 8.13 menyertakan checksum distribusi. Jalankan dari direktori android.

```powershell
.\gradlew.bat testDebugUnitTest lintDebug assembleDebug assembleDebugAndroidTest
.\gradlew.bat connectedDebugAndroidTest
```

Di Linux atau macOS gunakan `sh gradlew`. Langkah connected membutuhkan emulator atau perangkat uji berizin. APK pengembangan di `app/build/outputs/apk/debug/app-debug.apk` memakai ID `id.schoolcbt.exam.debug`. Jangan terbitkan ke portal sekolah. Semua varian hanya menerima HTTPS. Tidak ada pengecualian sertifikat lokal. Gunakan staging HTTPS pada domain sekolah.

## Varian uji QA

Untuk simulasi tertutup tersedia varian QA dengan optimasi R8 yang sama dengan rilis, label tersendiri dan ID `id.schoolcbt.exam.qa`. Ia tidak mengambil keystore rilis sekolah. Jika membuat ulang APK uji, gunakan PKCS12 privat **khusus QA** dengan alias `cbt-qa` serta sandi acak yang sama untuk store dan entri. Sediakan jalur absolut CBT_QA_SIGNING_FILE dan CBT_QA_PASSWORD lewat penyimpanan rahasia proses build. Jalankan `./gradlew assembleQa` lalu periksa hasil dengan apksigner. Tanpa kunci QA hasilnya tidak ditandatangani.

Jangan mengizinkan sertifikat uji, ID paket QA atau APK debug pada instalasi produksi. Untuk memeriksa attestasi di staging terpisah, cocokkan paket dan sidik sertifikat dengan APK QA yang benar-benar terpasang serta jalankan pembaruan trust. Gunakan HTTPS pada domain sekolah yang dapat diakses perangkat. Sertifikat uji tidak membuktikan kesiapan kunci rilis sekolah.

## Penandatanganan rilis

1. Tetapkan pemilik kunci. Gunakan Android Studio melalui Generate Signed Bundle / APK untuk menghasilkan atau memilih keystore di luar repositori. Buat cadangan terenkripsi terpisah dan batasi pembacanya. Catat alias dan masa berlaku secara aman.
2. Masukkan lokasi absolut ke CBT_SIGNING_FILE dan sediakan CBT_SIGNING_ALIAS, CBT_SIGNING_STORE_PASSWORD, CBT_SIGNING_KEY_PASSWORD lewat secret store pada proses build. Jangan mengetik nilai rahasia ke riwayat perintah, IDE project, properti versi atau log CI.
3. Jalankan `./gradlew assembleRelease` atau `.\gradlew.bat assembleRelease`. Tanpa keystore keluaran berstatus unsigned dan tidak boleh didistribusikan. Build rilis mematikan debugging WebView, mengoptimalkan dengan R8 dan menandatangani v2 serta v3 jika kredensial disediakan.
4. Jalankan `apksigner verify --verbose --print-certs app/build/outputs/apk/release/app-release.apk` dari SDK. Pastikan ID paket dan versionCode dengan `apkanalyzer manifest application-id` dan `apkanalyzer manifest version-code`. Catat SHA-256 sertifikat dan SHA-256 berkas secara terpisah. Hanya fingerprint sertifikat yang dipakai verifikator attestasi.
5. Konfigurasikan server, jalankan pengujian perangkat, tawarkan versi baru ke kelompok kecil, lalu tingkatkan minimum. Naikkan versionCode pada setiap rilis. Simpan pemetaan R8 privat untuk diagnosis.
6. Untuk rotasi penanda tangan, ikuti prosedur [Android App Signing](https://developer.android.com/studio/publish/app-signing) dan uji jalur pembaruan APK sideload pada versi OS sasaran. Sertifikat yang tidak memiliki jalur rotasi sah dapat memerlukan instalasi baru. Tambahkan fingerprint sesuai bukti signing lineage sebelum migrasi dan cabut yang lama sesudah memeriksa kompatibilitas. Jangan mengganti identitas saat ujian berlangsung.

Lihat [protokol, kebijakan dan matriks verifikasi](../docs/ANDROID.md).
