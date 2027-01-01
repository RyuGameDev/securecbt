<x-layout title="Beranda" :subtitle="config('school.name').' · '.($year ? 'Tahun ajaran '.$year : 'Tahun ajaran belum dipilih')">
    <x-slot:actions><span class="text-muted"><i class="bi bi-calendar3 me-2" aria-hidden="true"></i>{{ now()->translatedFormat('l, j F Y') }}</span></x-slot:actions>
    @if($user->has('developer'))
        <x-stats :items="$stats"/>
        <div class="row g-4 mb-4">
            <div class="col-xl-8">
                <section class="sheet">
                    <div class="sheet-heading"><h2>Aktivitas terbaru</h2><a href="{{ route('audit.index') }}">Lihat log audit <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    <div class="table-responsive">
                    <table class="table"><thead><tr><th>Waktu</th><th>Aktivitas</th><th>Pengguna</th></tr></thead>
                    <tbody>
                    @forelse($recent as $log)
                    <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($log->created_at)->translatedFormat('d M, H:i') }}</td><td>{{ \App\Support\AuditLabels::action($log->action) }}</td><td>{{ $log->name ?? 'Sistem' }}</td></tr>
                    @empty<x-empty cols="3" message="Aktivitas administratif akan tercatat di sini."/>@endforelse
                    </tbody></table></div>
                </section>
            </div>
            <div class="col-xl-4">
                <section class="sheet">
                    <div class="sheet-heading"><h2>Administrasi sekolah</h2></div>
                    <div class="list-group list-group-flush">
                    @foreach([['academic.index','mortarboard','Data akademik','Kelola kelas dan penugasan'],['imports.index','file-earmark-spreadsheet','Impor data','Tambahkan akun dari Excel atau CSV'],['accounts.index','person-vcard','Pengguna','Atur akun dan cetak kartu peserta']] as [$route,$icon,$label,$help])
                        <a href="{{ route($route) }}" class="list-group-item list-group-item-action d-flex gap-3 align-items-center py-3">
                        <i class="bi bi-{{ $icon }} fs-5" aria-hidden="true"></i><div><strong class="fw-semibold">{{ $label }}</strong><small class="d-block text-muted">{{ $help }}</small></div><i class="bi bi-chevron-right ms-auto small" aria-hidden="true"></i></a>
                    @endforeach
                    </div>
                </section>
            </div>
        </div>
    @endif
    @if($user->has('siswa'))
        <section class="sheet mb-4"><div class="sheet-heading"><h2>Ujian saya</h2><a class="btn btn-primary" href="{{ route('student.index') }}">Jadwal ujian <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
            <div class="sheet-body">
                <p class="mb-2">Selamat datang, <strong>{{ $user->name }}</strong>. Nomor peserta Anda <span class="mono">{{ $user->nis }}</span>.</p>
                <p class="text-muted mb-0">Periksa jadwal dan jenis aplikasi yang diizinkan sebelum ujian. <a href="{{ route('download') }}">Panduan perangkat</a></p>
            </div>
        </section>
    @endif
    @if($user->has('siswa'))
    <section class="sheet mb-4">
        <div class="sheet-heading"><h2>Jadwal terdekat</h2><a href="{{ route('student.results') }}">Hasil ujian</a></div>
        <div class="table-responsive"><table class="table mobile-table">
        <thead><tr><th>Ujian</th><th>Mulai</th><th>Ruang</th><th>Perangkat</th><th>Tindakan</th></tr></thead>
        <tbody>@forelse($upcoming as $row)
        <tr><td data-label="Ujian"><strong>{{ $row->title }}</strong></td><td data-label="Mulai">{{ \Carbon\Carbon::parse($row->starts_at)->translatedFormat('d M Y, H:i') }}</td>
        <td data-label="Ruang">{{ $row->room }}</td><td data-label="Perangkat">{{ \App\Services\Exams\SecurityFloor::LABELS[$row->mode] }}</td>
        <td data-label="Tindakan"><a class="btn btn-sm btn-outline-primary" href="{{ route('student.exam',$row->id) }}">{{ $row->status?'Lanjutkan':'Lihat detail' }}</a></td></tr>
        @empty<tr><td colspan="5">Belum ada ujian yang dijadwalkan untuk Anda.</td></tr>@endforelse</tbody></table></div>
    </section>
    @endif
    @if($user->has('pengawas','developer'))
    <section class="sheet mb-4"><div class="sheet-heading"><h2>Pengawasan ujian</h2><a href="{{ route('monitor.index') }}">Semua sesi</a></div>
        @include('monitor.list',['items'=>$sessions])
    </section>
    @endif
    @if($user->has('guru'))
        <section class="sheet mb-4">
            <div class="sheet-heading"><h2>Ujian terbaru</h2><div class="actions"><a class="btn btn-sm btn-light" href="{{ route('questions.new') }}">Buat soal</a><a class="btn btn-sm btn-primary" href="{{ route('exams.new') }}">Buat ujian</a></div></div>
            <div class="table-responsive"><table class="table mobile-table">
            <thead><tr><th>Ujian</th><th>Mulai</th><th>Soal</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
            @forelse($teacherExams as $e)
                <tr><td data-label="Ujian">{{ $e->title }}</td><td data-label="Mulai">{{ $e->starts_at->translatedFormat('d M Y, H:i') }}</td>
                <td data-label="Soal">{{ $e->question_count }}</td><td data-label="Status"><span class="tag">{{ $e::STATES[$e->phase()] }}</span></td>
                <td data-label="Tindakan"><a href="{{ route('exams.show',$e) }}">Kelola ujian</a></td></tr>
            @empty<tr><td colspan="5">Belum ada ujian. Tambahkan pertanyaan melalui bank soal sebelum menyusun ujian.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        @include('academic.assignments')
    @endif
</x-layout>
