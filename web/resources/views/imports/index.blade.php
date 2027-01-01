<x-layout title="Impor data" :subtitle="$year?'Tahun ajaran aktif · '.$year:'Aktifkan tahun ajaran untuk mengimpor siswa.'">
    <div class="row g-4 mb-4">
        <div class="col-xl-7">
            <form class="sheet" method="post" enctype="multipart/form-data" action="{{ route('imports.preview') }}">@csrf
                <div class="sheet-heading"><h2>Periksa berkas</h2><span class="tag">Langkah 1 dari 2</span></div>
                <div class="sheet-body">
                    <div class="mb-3"><x-field name="kind" label="Jenis data" data-switch="kind" :options="['siswa'=>'Siswa','guru'=>'Guru','pengawas'=>'Pengawas','penugasan'=>'Penugasan mengajar']" value="siswa" required/></div>
                    <div class="mb-3"><x-field name="file" label="Berkas XLSX atau CSV" type="file" accept=".xlsx,.csv" required help="Maksimal 5 MB dan 2.000 baris. Gunakan UTF-8 untuk CSV."/></div>
                    <div class="mb-3"><x-field name="mode" label="Mode impor" :options="['create'=>'Buat data baru saja','update'=>'Perbarui data yang ada saja','upsert'=>'Buat baru dan perbarui yang ada']" value="create" required help="Pembaruan mengacu pada NIS, kode guru, kode pengawas, atau kombinasi penugasan. Kata sandi lama tetap berlaku."/></div>
                    <div data-switch-group="kind" data-show="siswa" class="mb-3">
                        <label class="form-check"><input type="checkbox" class="form-check-input" value="1" name="create_classes" @checked(old('create_classes'))> Saya menyetujui pembuatan kelas yang belum tersedia pada tahun aktif.</label>
                    </div>
                    <button class="btn btn-primary"><i class="bi bi-search" aria-hidden="true"></i>Periksa dan tampilkan pratinjau</button>
                </div>
            </form>
        </div>
        <div class="col-xl-5">
            <section class="sheet">
                <div class="sheet-heading"><h2>Templat Excel</h2></div>
                <div class="list-group list-group-flush">
                    @foreach($columns as $kind=>$headers)
                    <a class="list-group-item list-group-item-action py-3 d-flex gap-3 align-items-center" href="{{ route('imports.template',$kind) }}">
                        <i class="bi bi-file-earmark-excel text-success fs-5" aria-hidden="true"></i><div><strong>{{ ucfirst($kind) }}</strong><small class="d-block text-muted">{{ implode(', ',$headers) }}</small></div><i class="bi bi-download ms-auto" aria-hidden="true"></i>
                    </a>
                    @endforeach
                </div>
            </section>
            <p class="small text-muted mt-3">Pertahankan format teks pada NIS dan NISN. Gunakan tingkat X, XI, atau XII dan status aktif, nonaktif, lulus, atau mutasi. Semester ditulis Ganjil atau Genap.</p>
        </div>
    </div>
    @if(count($history))
        <section class="sheet"><div class="sheet-heading"><h2>Impor dua jam terakhir</h2></div>
            <div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Jenis</th><th>Diproses</th><th>Berhasil</th><th>Laporan</th></tr></thead>
            <tbody>@foreach($history as $item)<tr><td>{{ $item->created_at }}</td><td>{{ ucfirst($item->kind) }}</td><td>{{ $item->processed }} / {{ $item->total }}</td><td>{{ $item->succeeded }}</td><td><a href="{{ route('imports.show',$item->id) }}">Buka</a></td></tr>@endforeach</tbody></table></div>
        </section>
    @endif
</x-layout>
