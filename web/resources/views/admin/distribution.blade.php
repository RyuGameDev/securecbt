<x-layout title="Aplikasi dan SEB" subtitle="Kelola klien ujian yang disetujui sekolah.">
    <x-slot:actions><a class="btn btn-light" href="{{ route('download') }}"><i class="bi bi-download" aria-hidden="true"></i>Halaman unduhan</a></x-slot:actions>
    @include('admin.releases')
    @if(!config('exam.seb'))<div class="alert alert-warning">SEB dinonaktifkan pada konfigurasi server.</div>@endif
    <section class="sheet mb-4">
        <div class="sheet-heading"><h2>Konfigurasi Safe Exam Browser</h2><span class="tag">{{ $profiles->total() }} profil</span></div>
        <div class="table-responsive">
            <table class="table mobile-table"><thead><tr><th>Nama berkas ujian</th><th>Platform dan versi</th><th>Berlaku untuk</th><th>Status</th><th>Tindakan</th></tr></thead>
            <tbody>
            @forelse($profiles as $item)
                <tr><td data-label="Nama">{{ $item->name }}<small class="d-block text-muted">SHA-256 · {{ substr($item->digest,0,16) }}…</small></td>
                    <td data-label="Platform">{{ $item->platform }} {{ $item->version }}</td><td data-label="Ujian">{{ $item->exam_id?($exams[$item->exam_id]??'Ujian #'.$item->exam_id):'Semua ujian aman' }}</td>
                    <td data-label="Status"><span class="tag {{ $item->active?'ok':'quiet' }}">{{ $item->active?'Diizinkan':'Dicabut' }}</span></td>
                    <td data-label="Tindakan"><form action="{{ route('distribution.seb.change',$item) }}" method="post" data-confirm="{{ $item->active?'Cabut profil dan hentikan akses seluruh sesi terkait?':'Izinkan kembali profil ini untuk sesi baru?' }}">@csrf
                    <input type="hidden" name="active" value="{{ (int)!$item->active }}"><button class="btn btn-sm btn-light">{{ $item->active?'Cabut':'Aktifkan' }}</button></form></td></tr>
            @empty<tr><td colspan="5">Belum ada konfigurasi. Akses melalui SEB ditolak sampai profil aktif tersedia.</td></tr>@endforelse
            </tbody></table>
        </div>{{ $profiles->links() }}
    </section>
    <section class="sheet mb-4">
        <div class="sheet-heading"><h2>Daftarkan profil SEB</h2></div>
        <form method="post" action="{{ route('distribution.seb') }}" enctype="multipart/form-data" class="sheet-body">@csrf
            <p>Buat konfigurasi ujian melalui alat resmi SEB dan gunakan alamat berikut. Salin kedua kunci setelah menyimpan berkas akhir. Tambahkan satu profil per platform dan versi yang telah diperiksa.</p>
            <dl class="row small">
                <dt class="col-md-3">Alamat mulai</dt><dd class="col-md-9 text-break">{{ route('student.index') }}</dd>
                <dt class="col-md-3">Alamat keluar</dt><dd class="col-md-9 text-break">{{ route('seb.quit',$quit) }}</dd>
            </dl>
            <div class="row g-3">
                <div class="col-md-6"><x-field name="name" label="Nama konfigurasi" maxlength="96" required/></div>
                <div class="col-md-3"><x-field name="platform" label="Platform" :options="['iOS'=>'iPhone / iPad','Windows'=>'Windows','macOS'=>'macOS']" required/></div>
                <div class="col-md-3"><x-field name="version" label="Versi SEB persis" required maxlength="32" placeholder="3.10.0"/></div>
                <div class="col-md-6"><x-field name="exam_id" label="Batas ujian" :options="$exams" empty="Semua ujian aman"/></div>
                <div class="col-md-6"><x-field name="profile" label="Konfigurasi terenkripsi" type="file" accept=".seb" required help="Berkas .seb maksimal 2 MB."/></div>
                <div class="col-md-6"><x-field name="bek" label="Browser Exam Key (BEK)" type="password" autocomplete="off" minlength="64" maxlength="64" required/></div>
                <div class="col-md-6"><x-field name="ck" label="Config Key (CK)" type="password" autocomplete="off" minlength="64" maxlength="64" required/></div>
                <div class="col-12"><x-field name="quit_key" label="Kode akhir alamat keluar" :value="$quit" required help="Pertahankan kode yang sama untuk versi lain dari berkas yang sama."/></div>
                <div class="col-12"><label class="form-check"><input class="form-check-input" name="confirmed" type="checkbox" value="1" required>Saya memeriksa filter URL sekolah, batas navigasi, sandi keluar, dan kecocokan berkas di alat resmi.</label></div>
                <div class="col-12"><button class="btn btn-primary">Tambahkan profil</button></div>
            </div>
        </form>
    </section>
</x-layout>
