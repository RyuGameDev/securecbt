@if($sebFiles)
<div class="mb-3" id="seb-instructions">
    <details class="mb-3">
        <summary class="fw-semibold">Buka konfigurasi Safe Exam Browser</summary>
        <p class="mt-2 small">Unduh berkas sesuai perangkat, lalu buka dengan SEB dan masuk kembali. Tautan berlaku lima menit. Perbarui halaman untuk mendapat tautan baru.</p>
        @foreach($sebFiles as $file)
            <div class="mb-2 border-top pt-2"><strong>{{ $file['title'] }}</strong><div class="actions mt-2">
                <a href="{{ $file['url'] }}" class="btn btn-sm btn-light">Unduh .seb</a>
                @if($file['launch'])<a href="{{ $file['launch'] }}" class="btn btn-sm btn-light">Buka SEB</a>@endif
            </div></div>
        @endforeach
    </details>
    @if(($canStart && !$active) || $active?->transfer_pending)
        <form method="post" action="{{ route('seb.challenge',$exam) }}" class="mb-2" id="seb-enter">@csrf
            <button class="btn btn-outline-primary" type="submit">Periksa koneksi SEB</button>
        </form>
        @if($sebPage)<div id="seb-check" data-page="{{ $sebPage }}" data-url="{{ route('seb.verify',[$exam,$sebPage]) }}"></div>@endif
    @endif
</div>
@endif
