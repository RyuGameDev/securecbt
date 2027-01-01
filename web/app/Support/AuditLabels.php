<?php

namespace App\Support;

final class AuditLabels
{
    private const ACTIONS = [
        'administrator.dibuat' => 'Administrator awal dibuat',
        'administrator.masuk' => 'Administrator masuk',
        'akun.dibuat' => 'Akun dibuat',
        'akun.diubah' => 'Akun diperbarui',
        'akun.aktif' => 'Akun diaktifkan',
        'akun.nonaktif' => 'Akun dinonaktifkan',
        'akun.lulus' => 'Kelulusan siswa dicatat',
        'akun.mutasi' => 'Mutasi siswa dicatat',
        'akun.pindah' => 'Siswa pindah kelas',
        'akun.reset' => 'Kata sandi diatur ulang',
        'akun.kartu' => 'Kartu peserta dicetak',
        'akun.kartu_awal' => 'Kartu akses awal dibuat',
        'akun.sandi_diubah' => 'Kata sandi diperbarui',
        'apk.publish' => 'APK diterbitkan',
        'apk.revoke' => 'APK ditarik dari peredaran',
        'apk.unggah' => 'Berkas APK diunggah',
        'impor.create' => 'Data baru ditambahkan melalui impor',
        'impor.update' => 'Data diperbarui melalui impor',
        'impor.ekspor_kesalahan' => 'Laporan kesalahan impor diunduh',
        'impor.pratinjau' => 'Data impor diperiksa',
        'impor.proses' => 'Impor data diproses',
        'kebijakan.ubah' => 'Kebijakan keamanan diperbarui',
        'kelas.impor' => 'Kelas dibuat melalui impor',
        'klien.ditolak' => 'Akses aplikasi ujian ditolak',
        'klien.kunci_didaftarkan' => 'Kunci perangkat didaftarkan',
        'klien.seb' => 'Klien SEB diverifikasi',
        'klien.verifikasi_gagal' => 'Verifikasi aplikasi ujian gagal',
        'media.check' => 'Penyimpanan media diperiksa',
        'media.backup' => 'Media dicadangkan',
        'media.migrate' => 'Media dipindahkan',
        'media.warm' => 'Media disiapkan',
        'nilai.esai' => 'Esai dikoreksi',
        'nilai.hitung_ulang' => 'Nilai dihitung ulang',
        'nilai.tinjauan' => 'Rincian jawaban ditinjau',
        'nilai.ekspor' => 'Rekap nilai diunduh',
        'nilai.ekspor_detail' => 'Rekap nilai dan jawaban diunduh',
        'nilai.dipublikasikan' => 'Nilai dipublikasikan',
        'nilai.ditahan' => 'Publikasi nilai ditahan',
        'pendaftaran.ubah' => 'Kepesertaan diperbarui',
        'pengawas.catatan' => 'Catatan pengawas ditambahkan',
        'pengawas.ekspor' => 'Berita acara diunduh',
        'pengawas.kehadiran' => 'Kehadiran diperbarui',
        'pengawas.kunci_terbatas' => 'Kunci perangkat terbatas disetujui',
        'pengawas.token_diganti' => 'Token masuk ujian diganti',
        'pengawas.lock' => 'Pengerjaan dikunci pengawas',
        'pengawas.code' => 'Kode buka diterbitkan',
        'pengawas.release' => 'Pengawas membuka kunci',
        'pengawas.transfer' => 'Pengalihan sesi diminta',
        'pengawas.extend' => 'Waktu pengerjaan ditambah',
        'pengawas.note' => 'Kejadian khusus dicatat',
        'pengawas.invalidate' => 'Percobaan dibatalkan',
        'pengguna.ekspor' => 'Daftar pengguna diunduh',
        'retensi.log' => 'Log di luar masa simpan dihapus',
        'seb.ditambahkan' => 'Konfigurasi SEB ditambahkan',
        'seb.diaktifkan' => 'Konfigurasi SEB diaktifkan',
        'seb.dicabut' => 'Konfigurasi SEB dicabut',
        'sesi.diatur' => 'Jadwal dan penugasan sesi diperbarui',
        'sesi.dialihkan' => 'Sesi dialihkan ke perangkat baru',
        'sesi.dibuka' => 'Kunci sesi dibuka',
        'sesi.terkunci' => 'Sesi ujian terkunci',
        'sistem.warm' => 'Cache media disiapkan',
        'sistem.cleanup' => 'Data sementara dibersihkan',
        'soal.arsip' => 'Soal diarsipkan',
        'soal.dibuat' => 'Soal dibuat',
        'soal.duplikasi' => 'Soal diduplikasi',
        'soal.ekspor' => 'Bank soal diunduh',
        'soal.impor' => 'Soal diimpor',
        'soal.versi_baru' => 'Versi soal diperbarui',
        'ujian.dijadwalkan' => 'Ujian dijadwalkan',
        'ujian.dimulai' => 'Peserta memulai ujian',
        'ujian.draf' => 'Draf ujian disimpan',
        'ujian.ditutup' => 'Ujian ditutup',
        'ujian.diarsipkan' => 'Ujian diarsipkan',
        'ujian.waktu_habis' => 'Waktu habis dan jawaban dikumpulkan',
        'ujian.dikumpulkan' => 'Jawaban ujian dikumpulkan',
    ];

    private const FIELDS = [
        'count' => 'Jumlah', 'reason' => 'Alasan', 'from' => 'Dari', 'to' => 'Ke', 'mode' => 'Mode',
        'format' => 'Format', 'kind' => 'Jenis', 'status' => 'Status', 'version' => 'Versi', 'minutes' => 'Menit',
        'role' => 'Peran', 'generation' => 'Generasi kunci', 'client' => 'Klien', 'classroom' => 'Kelas',
        'exam' => 'Ujian', 'score' => 'Nilai', 'action' => 'Tindakan', 'grace' => 'Toleransi (detik)',
    ];

    private static function all(): array
    {
        $labels = self::ACTIONS;
        foreach (['tahun' => 'Tahun ajaran', 'semester' => 'Semester', 'tingkat' => 'Tingkat', 'kelas' => 'Kelas',
            'mapel' => 'Mata pelajaran', 'ruang' => 'Ruang ujian', 'penugasan' => 'Penugasan'] as $name => $entity) {
            foreach (['dibuat' => 'dibuat', 'arsip' => 'diarsipkan', 'pulihkan' => 'dipulihkan', 'aktifkan' => 'diaktifkan', 'ubah' => 'diperbarui'] as $key => $label) {
                $labels[$name.'.'.$key] = $entity.' '.$label;
            }
        }

        return $labels;
    }

    public static function action(string $key): string
    {
        return self::ACTIONS[$key] ?? self::all()[$key] ?? ucfirst(str_replace(['.', '_'], ' ', $key));
    }

    public static function field(string $key): string
    {
        return self::FIELDS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    public static function matching(string $term): array
    {
        return array_keys(array_filter(self::all(), fn ($text) => mb_stripos($text, $term) !== false));
    }
}
