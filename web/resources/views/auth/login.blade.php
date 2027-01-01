<x-document title="Masuk" body-class="login-page">
    <header class="login-head"><x-brand/><a href="{{ route('download') }}" class="btn btn-light"><i class="bi bi-download" aria-hidden="true"></i>Aplikasi ujian</a></header>
    <main id="utama" class="login-main">
        <div class="login-panel">
            <section class="campus">
                <div class="campus-text">
                    <div class="small-title">Portal ujian sekolah</div>
                    <h1>{{ config('school.name') }}</h1>
                    @if(config('school.address'))<p>{{ config('school.address') }}</p>@endif
                    @if(config('school.npsn'))<div>NPSN {{ config('school.npsn') }}</div>@endif
                </div>
                @include('auth.campus')
            </section>
            <section class="login-form">
                <h2>Masuk ke akun</h2>
                <p class="text-muted mb-4">Gunakan akun yang diberikan oleh sekolah.</p>
                <x-messages/>
                <form method="post" action="{{ route('login.store') }}">@csrf
                    <div class="mb-3">
                        <label for="username" class="form-label">Nama pengguna atau NIS</label>
                        <input type="text" id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" class="form-control" required maxlength="64" placeholder="Masukkan nama pengguna">
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">Kata sandi</label>
                        <div class="input-group">
                            <input type="password" name="password" id="password" autocomplete="current-password" class="form-control" placeholder="Masukkan kata sandi" required maxlength="128">
                            <button type="button" data-toggle-password="password" class="btn btn-light" aria-label="Tampilkan kata sandi" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <button class="btn btn-primary w-100">Masuk <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                </form>
                <p class="login-help"><i class="bi bi-info-circle" aria-hidden="true"></i><span>Jika lupa kata sandi, hubungi administrator sekolah untuk meminta pengaturan ulang.</span></p>
            </section>
        </div>
    </main>
    <footer class="login-foot">{{ config('school.name') }} · {{ config('app.name') }}</footer>
</x-document>
