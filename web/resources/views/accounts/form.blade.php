@php($selected=old('roles',$account->exists?$account->roles():['siswa']))
<x-layout :title="$account->exists?'Ubah pengguna':'Tambah pengguna'" parent="Pengguna" :parent-url="route('accounts.index')">
    <div class="row g-4">
        <div class="col-xl-8">
            <form method="post" class="sheet" action="{{ route('accounts.save',$account->id) }}">@csrf
                <div class="sheet-body">
                    <fieldset class="mb-3">
                        <legend class="fs-6">Peran akun</legend>
                        <div class="actions gap-4">
                        @foreach(['siswa','guru','pengawas'] as $role)
                            <label class="form-check"><input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role,(array)$selected)) data-role-check> {{ ucfirst($role) }}</label>
                        @endforeach
                        </div>
                        <div class="form-text">Guru dapat merangkap pengawas. Akun siswa harus terpisah dari akun staf.</div>
                    </fieldset>
                    <div class="row g-3">
                        <div class="col-md-7"><x-field name="name" label="Nama lengkap" :value="$account->name" required/></div>
                        <div class="col-md-5"><x-field name="status" label="Status" :value="$account->status??'aktif'" :options="['aktif'=>'Aktif','nonaktif'=>'Nonaktif','lulus'=>'Lulus','mutasi'=>'Mutasi']" required/></div>
                        <div class="col-md-6" data-for-role="siswa"><x-field name="nis" label="NIS" :value="$account->nis" inputmode="numeric" help="Digunakan sebagai nama pengguna." required/></div>
                        <div class="col-md-6" data-for-role="siswa"><x-field name="nisn" label="NISN" :value="$account->nisn" maxlength="10" inputmode="numeric" help="Sepuluh digit, termasuk nol di awal."/></div>
                        <div class="col-12" data-for-role="siswa"><x-field name="classroom_id" label="Kelas" :options="$classes" :value="$history->firstWhere('current',1)?->classroom_id"/></div>
                        <div class="col-md-6" data-for-role="guru,pengawas"><x-field name="username" label="Nama pengguna" :value="$account->username" required/></div>
                        <div class="col-md-6" data-for-role="guru,pengawas"><x-field name="email" type="email" label="Surel (opsional)" :value="$account->email"/></div>
                        <div class="col-md-6" data-for-role="guru"><x-field name="teacher_code" label="Kode guru" :value="$account->teacher_code" required/></div>
                        <div class="col-md-6" data-for-role="guru"><x-field name="nip" label="NIP (opsional)" :value="$account->nip"/></div>
                        <div class="col-md-6" data-for-role="pengawas"><x-field name="proctor_code" label="Kode pengawas" :value="$account->proctor_code" required/></div>
                    </div>
                </div>
                <div class="sheet-body border-top actions">
                    <button class="btn btn-primary">{{ $account->exists?'Simpan perubahan':'Buat akun dan kartu' }}</button>
                    <a href="{{ route('accounts.index') }}" class="btn btn-light">Batal</a>
                </div>
            </form>
        </div>
        <div class="col-xl-4">
        @if($history->isNotEmpty())
            <section class="sheet sheet-body"><h2>Riwayat kelas</h2>
            @foreach($history as $h)<div class="border-top pt-2 mt-2"><strong>{{ $h->code }}</strong> · {{ $h->year }}<small class="d-block text-muted">{{ substr($h->started_at,0,10) }} — {{ $h->current?'Sekarang':substr($h->ended_at,0,10) }}</small></div>@endforeach
            </section>
        @elseif(!$account->exists)
            <div class="alert alert-info"><h2 class="fs-6">Kata sandi awal</h2>Sistem membuat kata sandi acak. Cetak kartu sebelum meninggalkan halaman hasil karena kata sandi hanya ditampilkan satu kali.</div>
        @endif
        </div>
    </div>
</x-layout>
