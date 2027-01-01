@props(['title','parent'=>null,'parentUrl'=>null,'subtitle'=>null])
@php
    $account=auth()->user();
    $roles=collect($account->roles())->map(fn($role)=>\App\Models\User::label($role))->implode(' · ');
    $groups=[
        'Ruang kerja'=>[
            ['dashboard','grid-1x2','Beranda'],
            ['student.index','calendar2-week','Jadwal ujian','siswa','student.exam*'],
            ['student.results','journal-check','Hasil ujian','siswa','student.result*'],
            ['teacher.assignments','people','Kelas saya','guru'],
            ['questions.index','collection','Bank soal','guru','questions.*'],
            ['exams.index','file-earmark-text','Ujian','guru','exams.*'],
            ['grades.index','journal-check','Buku nilai','guru','grades.*'],
            ['monitor.index','display','Pengawasan','pengawas,developer','monitor.*'],
        ],
        'Administrasi'=>[
            ['accounts.index','people','Pengguna','developer','accounts.*'],
            ['imports.index','file-earmark-arrow-up','Impor data','developer','imports.*'],
            ['academic.index','mortarboard','Data akademik','developer','academic.*'],
            ['settings.index','shield-check','Keamanan','developer','settings.*'],
            ['distribution.index','box-seam','Aplikasi & SEB','developer','distribution.*'],
            ['system.index','activity','Kesehatan sistem','developer','system.*'],
            ['audit.index','clock-history','Log audit','developer'],
        ],
        'Layanan'=>[
            ['download','download','Aplikasi ujian'],
            ['profile','person-circle','Profil saya'],
        ],
    ];
@endphp
<x-document :title="$title" body-class="workspace">
    <header class="topbar">
        <div class="brand-area">
            <button type="button" class="btn menu-toggle d-lg-none" data-bs-toggle="collapse" data-bs-target="#side" aria-controls="side" aria-expanded="false" aria-label="Buka navigasi"><i class="bi bi-list" aria-hidden="true"></i></button>
            <x-brand/>
        </div>
        <div class="school-title">{{ config('school.name') }}</div>
        <div class="dropdown ms-auto">
            <button class="user-menu dropdown-toggle" data-bs-toggle="dropdown" type="button" aria-expanded="false">
                <span class="visually-hidden">Menu akun</span>
                <span class="user-mark" aria-hidden="true" data-initial="{{ mb_strtoupper(mb_substr($account->name,0,1)) }}"></span>
                <span class="user-info"><strong>{{ $account->name }}</strong><small>{{ $roles }}</small></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a class="dropdown-item" href="{{ route('profile') }}"><i class="bi bi-person me-2" aria-hidden="true"></i>Profil saya</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Keluar</button></form>
            </div>
        </div>
    </header>
    <aside class="sidebar collapse d-lg-flex" id="side">
        <nav aria-label="Navigasi utama">
            @foreach($groups as $heading=>$links)
                @php($links=collect($links)->filter(fn($row)=>Route::has($row[0]) && (!isset($row[3]) || $account->has(...explode(',',$row[3])))))
                @if($links->isNotEmpty())
                    <div class="side-heading">{{ $heading }}</div>
                    @foreach($links as $link)
                        @php($active=request()->routeIs($link[0],$link[4]??$link[0]) || ($link[0]==='monitor.index' && request()->routeIs('sessions.*')))
                        <a href="{{ route($link[0]) }}" @if($active) aria-current="page" @endif><i class="bi bi-{{ $link[1] }}" aria-hidden="true"></i>{{ $link[2] }}</a>
                    @endforeach
                @endif
            @endforeach
        </nav>
        <div class="side-footer">
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit"><i class="bi bi-box-arrow-left" aria-hidden="true"></i>Keluar</button></form>
        </div>
    </aside>
    <main id="utama" class="content-area">
        <div class="content-frame">
            <nav aria-label="Jejak navigasi" class="crumbs">
                <a href="{{ route('dashboard') }}"><i class="bi bi-house-door" aria-hidden="true"></i><span class="visually-hidden">Beranda</span></a>
                @if($parent)<i class="bi bi-chevron-right" aria-hidden="true"></i><a href="{{ $parentUrl }}">{{ $parent }}</a>@endif
                <i class="bi bi-chevron-right" aria-hidden="true"></i><span aria-current="page">{{ $title }}</span>
            </nav>
            <div class="page-heading">
                <div><h1>{{ $title }}</h1>@if($subtitle)<p class="text-muted mb-0 mt-1">{{ $subtitle }}</p>@endif</div>
                @isset($actions)<div class="actions no-print">{{ $actions }}</div>@endisset
            </div>
            <x-messages/>
            {{ $slot }}
            <footer class="content-foot no-print">{{ config('school.name') }} <span>{{ config('app.name') }} · {{ config('school.version') }}</span></footer>
        </div>
    </main>
</x-document>
