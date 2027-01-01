<x-layout title="Kesehatan sistem" subtitle="Tinjau lingkungan sebelum membuka sesi ujian.">
    <x-slot:actions><a href="{{ route('system.index') }}" class="btn btn-light"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>Perbarui</a></x-slot:actions>
    <div class="row g-4">
        <div class="col-xl-8">
            <section class="sheet">
            <div class="sheet-heading"><h2>Diagnostik instalasi</h2></div>
            <div class="table-responsive">
            <table class="table mobile-table"><thead><tr><th>Komponen</th><th>Hasil</th><th>Status</th></tr></thead>
            <tbody>
            @foreach($checks as [$label,$value,$ok])
                <tr><td data-label="Komponen">{{ $label }}</td><td data-label="Hasil">{{ $value }}</td>
                    <td data-label="Status"><span class="tag {{ $ok?'ok':'warn' }}">{{ $ok?'Baik':'Periksa' }}</span></td></tr>
            @endforeach
            </tbody></table>
            </div></section>
        </div>
        <div class="col-xl-4">
            <section class="sheet sheet-body">
                <h2>Media soal</h2>
                @forelse($sizes as $row)<p>{{ ucfirst($row->disk) }} · {{ $row->n }} gambar · {{ number_format($row->bytes/1048576,2,',','.') }} MB</p>
                @empty<p>Belum ada media yang disimpan.</p>@endforelse
                <p class="text-muted small">Cache mempercepat pemuatan gambar eksternal. Persiapan mengambil dua gambar berikutnya untuk jadwal 12 jam mendatang. Cron melanjutkan persiapan berkala.</p>
                <form method="post" action="{{ route('system.run') }}" class="d-grid gap-2">@csrf
                    <button name="action" value="warm" class="btn btn-primary">Siapkan cache media</button>
                    <button name="action" value="cleanup" class="btn btn-light" data-confirm="Bersihkan cache berusia lebih dari tujuh hari yang tidak diperlukan ujian aktif dan jadwal dekat?">Bersihkan cache lama</button>
                </form>
                <hr><p class="small text-muted mb-0">Kuota paket hosting dapat berbeda dari ukuran disk server. Lakukan pencadangan dan migrasi melalui prosedur administrator.</p>
            </section>
        </div>
    </div>
</x-layout>
