<x-layout title="Pengawasan ujian" :subtitle="auth()->user()->has('developer')?'Sesi ujian seluruh sekolah':'Sesi yang ditugaskan kepada Anda'">
    <form class="sheet sheet-body row-filter mb-4" method="get">
        <div class="row g-3 align-items-end">
            <div class="col-md-6"><x-field name="q" label="Cari sesi" placeholder="Nama ujian, kelas, atau ruang" :value="request('q')"/></div>
            <div class="col-md-3"><x-field name="date" type="date" label="Tanggal mulai" :value="request('date')"/></div>
            <div class="col-md-3 actions"><button class="btn btn-primary">Tampilkan</button><a class="btn btn-light" href="{{ route('monitor.index') }}">Atur ulang</a></div>
        </div>
    </form>
    <section class="sheet"><div class="sheet-heading"><h2>Daftar sesi</h2><span class="tag">{{ $items->total() }} sesi</span></div>
        @include('monitor.list')
        {{ $items->links() }}
    </section>
</x-layout>
