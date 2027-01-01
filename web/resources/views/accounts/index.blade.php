@php
$statuses=['aktif'=>'Aktif','nonaktif'=>'Nonaktif','lulus'=>'Lulus','mutasi'=>'Mutasi'];
$roles=collect(\App\Models\User::ROLES)->mapWithKeys(fn($role)=>[$role=>\App\Models\User::label($role)]);
@endphp
<x-layout title="Pengguna" subtitle="Kelola akun siswa, guru, dan pengawas.">
    <x-slot:actions>
        <a class="btn btn-light" href="{{ route('accounts.export',request()->only('q','role','status','classroom')) }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Ekspor XLSX</a>
        <a class="btn btn-light" href="{{ route('imports.index') }}"><i class="bi bi-upload" aria-hidden="true"></i>Impor data</a>
        <a class="btn btn-primary" href="{{ route('accounts.new') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Tambah pengguna</a>
    </x-slot:actions>
    <section class="sheet">
        <form method="get" class="sheet-body border-bottom">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-xl-3"><x-field name="q" label="Cari pengguna" type="search" placeholder="Nama, NIS, atau akun" :value="request('q')"/></div>
                <div class="col-sm-6 col-xl-2"><x-field name="role" label="Peran" :options="$roles" :value="request('role')" empty="Semua peran"/></div>
                <div class="col-sm-6 col-xl-3"><x-field name="classroom" label="Kelas" :options="$classes" :value="request('classroom')" empty="Semua kelas"/></div>
                <div class="col-sm-6 col-xl-2"><x-field name="status" label="Status" :options="$statuses" :value="request('status')" empty="Semua status"/></div>
                <div class="col-xl-2 actions"><button class="btn btn-primary">Terapkan</button><a class="btn btn-light px-2" href="{{ route('accounts.index') }}" aria-label="Hapus filter"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></a></div>
            </div>
        </form>
        <form method="post" action="{{ route('accounts.bulk') }}" data-confirm="Jalankan tindakan pada semua pengguna yang dipilih? Periksa tindakan dan daftar pilihan terlebih dahulu.">@csrf
        <div class="sheet-heading"><h2>Daftar pengguna <span class="text-muted fs-6 fw-normal">({{ $people->total() }})</span></h2>
            <span class="small text-muted">Pilih pengguna untuk melakukan tindakan massal.</span></div>
        <div class="table-responsive">
            <table class="table table-hover">
            <thead><tr><th><input type="checkbox" class="form-check-input" data-check-all="ids[]" aria-label="Pilih semua pada halaman ini"></th><th>Nama lengkap</th><th>Nama pengguna</th><th>Kelas</th><th>Peran</th><th>Status</th><th>Tindakan</th></tr></thead>
            <tbody>@forelse($people as $u)
            @php($editable=!in_array('developer',explode(',',$u->roles)))
            <tr>
                <td>@if($editable)<input type="checkbox" class="form-check-input" name="ids[]" value="{{ $u->id }}" aria-label="Pilih {{ $u->name }}">@endif</td>
                <td class="fw-semibold">{{ $u->name }}</td><td class="mono">{{ $u->username }}</td><td>{{ $u->classroom??'—' }}</td>
                <td>{{ collect(explode(',',$u->roles))->map(fn($r)=>\App\Models\User::label($r))->implode(', ') }}</td>
                <td><span class="tag {{ $u->status==='aktif'?'ok':'quiet' }}">{{ $statuses[$u->status] }}</span></td>
                <td>@if($editable)<a class="btn btn-sm btn-light" href="{{ route('accounts.edit',$u->id) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Ubah</a>@else<span class="text-muted">Terminal</span>@endif</td>
            </tr>
            @empty<x-empty cols="7" message="Tidak ada akun yang cocok. Ubah filter atau tambahkan pengguna."/>@endforelse
            </tbody></table>
        </div>
        <div class="pager">{{ $people->links() }}</div>
        @if($people->count())
        <div class="sheet-body border-top">
            <div class="row g-3 align-items-end">
                <div class="col-lg-5"><x-field name="action" label="Tindakan untuk pilihan" :options="['kartu'=>'Cetak kartu tanpa kata sandi','reset'=>'Reset kata sandi dan cetak kartu baru','pindah'=>'Naik atau pindah kelas','aktif'=>'Aktifkan','nonaktif'=>'Nonaktifkan','lulus'=>'Tandai lulus','mutasi'=>'Tandai mutasi']" data-switch="bulk" required/></div>
                <div class="col-lg-4" data-switch-group="bulk" data-show="pindah"><x-field name="classroom_id" label="Kelas tujuan" :options="$classes"/></div>
                <div class="col-lg-4" data-switch-group="bulk" data-show="reset"><x-field name="current_password" label="Kata sandi administrator" type="password" autocomplete="current-password"/></div>
                <div class="col-auto"><button class="btn btn-primary">Jalankan tindakan</button></div>
            </div>
        </div>
        @endif
        </form>
    </section>
</x-layout>
