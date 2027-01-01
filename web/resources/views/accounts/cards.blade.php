<x-layout title="Kartu akses">
<x-slot:actions><button class="btn btn-primary" data-print type="button"><i class="bi bi-printer" aria-hidden="true"></i>Cetak kartu</button><a class="btn btn-light" href="{{ route('accounts.index') }}">Daftar pengguna</a></x-slot:actions>
@if(collect($cards)->contains(fn($card)=>$card['initial']))<p class="alert alert-warning no-print">Kata sandi awal hanya tersedia sekarang. Cetak kartu dan serahkan masing-masing kepada pemiliknya secara pribadi.</p>@endif
<div class="access-grid">@include('accounts.card-list')</div>
</x-layout>
