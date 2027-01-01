@foreach($cards as $card)
<article class="access-card">
    <div class="d-flex gap-3 align-items-center border-bottom pb-2 mb-2">
        <img src="{{ config('school.logo') }}" width="38" height="42" alt="">
        <div><strong>{{ config('school.name') }}</strong><div class="small">{{ config('app.name') }} · Kartu akses</div></div>
    </div>
    <dl>
        @foreach(['Nama'=>$card['name'],'Kelas'=>$card['classroom']??'Staf','Nomor peserta'=>$card['number'],'Nama pengguna'=>$card['username']] as $label=>$value)
        <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
        @endforeach
        @if($card['initial'])<dt>Kata sandi awal</dt><dd class="mono">{{ $card['initial'] }}</dd>@endif
    </dl>
    <small>Panduan masuk · {{ route('download') }}</small>
</article>
@endforeach
