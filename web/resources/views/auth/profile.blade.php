<x-layout title="Profil saya">
<div class="row g-4">
    <div class="col-lg-5">
        <section class="sheet sheet-body">
            <h2 class="mb-3">Identitas akun</h2>
            <dl class="mb-0">
                @foreach(['Nama lengkap'=>auth()->user()->name,'Nama pengguna'=>auth()->user()->username,'Peran'=>collect(auth()->user()->roles())->map(fn($r)=>\App\Models\User::label($r))->implode(', '),'Sekolah'=>config('school.name')] as $label=>$value)
                <dt class="text-muted fw-normal">{{ $label }}</dt><dd class="fw-semibold">{{ $value }}</dd>
                @endforeach
            </dl>
        </section>
    </div>
    <div class="col-lg-7">
        <form class="sheet sheet-body" method="post" action="{{ route('password.update') }}">@csrf
            <h2>Ganti kata sandi</h2>
            <p class="text-muted">Gunakan setidaknya 12 karakter. Perangkat lain akan keluar dari akun ini.</p>
            <div class="mb-3"><x-field name="current_password" label="Kata sandi saat ini" type="password" autocomplete="current-password" required/></div>
            <div class="mb-3"><x-field name="password" label="Kata sandi baru" type="password" autocomplete="new-password" minlength="12" required/></div>
            <div class="mb-4"><x-field name="password_confirmation" label="Ulangi kata sandi baru" type="password" autocomplete="new-password" required/></div>
            <button class="btn btn-primary">Perbarui kata sandi</button>
        </form>
    </div>
</div>
</x-layout>
