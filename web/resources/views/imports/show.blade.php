<x-layout :title="'Pratinjau impor '.ucfirst($batch->kind)" parent="Impor data" :parent-url="route('imports.index')" :subtitle="'Berkas tersedia hingga '.$batch->expires_at.' · '.(['create'=>'Data baru saja','update'=>'Pembaruan saja','upsert'=>'Buat dan perbarui'][$batch->mode])">
    <x-slot:actions>@if($errors)<a class="btn btn-light" href="{{ route('imports.errors',$batch->id) }}"><i class="bi bi-download" aria-hidden="true"></i>Unduh baris bermasalah</a>@endif
        <a class="btn btn-light" href="{{ route('imports.index') }}">Kembali ke impor</a>
    </x-slot:actions>
    <x-stats :items="['Total baris'=>[$batch->total,'file-earmark'],'Valid'=>[$batch->total-$errors,'check-circle'],'Bermasalah'=>[$errors,'exclamation-circle'],'Berhasil'=>[$batch->succeeded,'database-check']]"/>
    @if($batch->processed<$batch->total && $batch->total>$errors)
        <section class="sheet sheet-body mb-4" id="import-process">
            <h2>Konfirmasi impor</h2>
            <p>Hanya baris valid yang akan diproses. @if($batch->create_classes) Kelas baru akan dibuat sesuai pratinjau. @endif Jangan tutup halaman hingga proses selesai. Cetak kartu akun baru sebelum beralih halaman.</p>
            <form action="{{ route('imports.apply',$batch->id) }}" method="post" data-import data-offset="{{ $batch->processed }}" data-total="{{ $batch->total }}">@csrf
                <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> Saya telah meninjau data serta mode impor dan menyetujui perubahan ini.</label>
                <button class="btn btn-primary" type="submit">Proses baris valid</button>
            </form>
            <div role="status" id="import-message" class="mt-2"></div>
            <div class="actions mt-2">
                <button class="btn btn-light" type="button" data-print id="print-cards" hidden>Cetak kartu baru</button>
                <a href="{{ route('imports.show',$batch->id) }}" id="reload-import" hidden>Lihat laporan terbaru</a>
            </div>
        </section>
        <div class="access-grid mb-4" id="import-cards"></div>
    @elseif($batch->processed===$batch->total)
        <p class="alert alert-success">Pemrosesan selesai. {{ $batch->succeeded }} berhasil dan {{ $batch->total-$batch->succeeded }} gagal. Kata sandi awal tidak dapat ditampilkan kembali.</p>
    @else<p class="alert alert-warning">Semua baris bermasalah. Perbaiki berkas dan ulangi pemeriksaan.</p>@endif
    <div class="sheet no-print">
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Baris</th><th>Pemeriksaan</th>@foreach($headers as $header)<th>{{ ucfirst(str_replace('_',' ',$header)) }}</th>@endforeach</tr></thead>
    <tbody>@foreach($records as $record)
        <tr><td>{{ $record->line }}</td><td>
            @if($record->error)<span class="text-danger">{{ $record->error }}</span>
            @elseif($records->firstItem()+$loop->index<=$batch->processed)<span class="tag ok">Berhasil</span>
            @else<span class="tag">{{ ucfirst(str_replace('+kelas',' + kelas baru',$record->operation)) }}</span>@endif
        </td>
        @foreach($record->values as $value)<td>{{ $value }}</td>@endforeach
        </tr>
    @endforeach</tbody></table></div><div class="pager">{{ $records->links() }}</div></div>
</x-layout>
