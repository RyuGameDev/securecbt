# Model relasional

Diagram logis berikut menunjukkan relasi utama yang dituju. Migrasi di web/database/migrations adalah acuan nama kolom, tipe, kunci, serta indeks aktual.

```mermaid
erDiagram
  users ||--o{ role_user : memiliki
  roles ||--o{ role_user : mengatur
  academic_years ||--o{ semesters : mencakup
  academic_years ||--o{ classrooms : menaungi
  grade_levels ||--o{ classrooms : tingkat
  users ||--o{ student_enrollments : siswa
  classrooms ||--o{ student_enrollments : riwayat
  users ||--o{ teaching_assignments : guru
  classrooms ||--o{ teaching_assignments : kelas
  subjects ||--o{ teaching_assignments : mata_pelajaran
  semesters ||--o{ teaching_assignments : periode
  users ||--o{ questions : pembuat
  subjects ||--o{ questions : bidang
  questions ||--|{ question_versions : versi
  question_versions ||--o{ question_media : memakai
  media_files ||--o{ question_media : media
  teaching_assignments ||--o{ exams : jadwal
  exam_rooms ||--o{ exams : ruang
  exams ||--o{ proctor_assignments : pengawasan
  users ||--o{ proctor_assignments : pengawas
  exams ||--o{ exam_questions : kisi
  question_versions ||--o{ exam_questions : disalin
  exams ||--o{ exam_participants : undangan
  student_enrollments ||--o{ exam_participants : pendaftaran
  exam_participants ||--o{ exam_attempts : percobaan
  exam_attempts ||--|{ attempt_questions : urutan
  question_versions ||--o{ attempt_questions : acuan
  attempt_questions ||--o| attempt_answers : jawaban
  exam_attempts ||--o{ grade_revisions : audit_nilai
  exam_attempts ||--o{ security_events : insiden
  exam_attempts ||--o{ exam_unlock_codes : pemulihan
  users ||--o{ attempt_request_limits : batas_operasi
  users ||--o{ client_challenges : tantangan
  users ||--o{ client_sessions : verifikasi
  client_sessions ||--o{ request_nonces : sekali_pakai
  users ||--o{ audit_logs : tindakan
```

Satu akun mempunyai satu identitas dan mungkin beberapa peran. NIS, NISN dan kode staf berupa teks. Profil minimal bisa dipadatkan ke users untuk menghindari duplikasi. Kelas dibuat per tahun ajaran. Menutup enrollment tidak menghapus nilai atau soal. Kombinasi tahun, kelas, semester dan guru divalidasi sebelum penugasan. Satu jadwal dengan satu kelas, ruang dan kelompok pengawas merupakan satu sesi ujian. Untuk beberapa kelas, salin jadwal ke tiap penugasan yang sah.

Pilihan soal adalah bagian atomik versi. JSON hanya digunakan untuk struktur bervariasi seperti pasangan, aturan penilaian, urutan opsi, snapshot dan jawaban bertipe. Gunakan kolom relasional berindeks untuk penyaringan, status, kunci asing dan tenggat. Jangan menyimpan salinan kunci pada respons siswa. Nomor urut percobaan unik per peserta. Hasil, waktu dan status melekat pada percobaan. Kunci transaksi pada peserta sebelum memulai dan pada percobaan sebelum mutasi jawaban atau status. Kunci akses ulang tidak membuka percobaan yang sudah selesai.

Ketika dua permintaan mulai tiba bersamaan, sistem mengunci baris pengguna, membaca ID percobaan aktifnya, kemudian mengunci percobaan berdasarkan kunci primer bila ada. Indeks unik pengguna dan penanda aktif yang dapat bernilai NULL mempertahankan batas satu percobaan aktif per siswa. Perubahan jawaban memerlukan revisi terkini serta identitas permintaan. Pengiriman ulang yang sama tidak menambah revisi.

Saat menerbitkan, mencabut atau menggunakan kode, layanan mengunci percobaan dan mencari kode aktif lewat `exam_attempts.current_unlock_id`. Kunci asing mengarah ke `exam_unlock_codes.id` dengan SET NULL. Kelayakan kode juga mensyaratkan kecocokan percobaan, pengguna, generasi, tujuan, waktu dan status. Riwayat kode tidak dicari menggunakan pembaruan seluruh rentang saat belum ada kode.

`attempt_request_limits` menyimpan satu baris per akun dan operasi rutin. Penghitung bertambah melalui INSERT ON DUPLICATE KEY UPDATE dan dimulai ulang ketika jendela satu menit habis. Waktu kedaluwarsa berupa detik Unix. Baris merujuk ke pengguna dengan ON DELETE CASCADE. Pembatas tidak memakai alamat IP bersama sebagai identitas siswa.

Retensi dan penghapusan dibahas di PRIVACY.md. Untuk pengujian migrasi gunakan kredensial terpisah dengan hak hanya pada skema uji. Pada produksi pisahkan pengguna migrasi dan runtime bila cPanel memungkinkan.
