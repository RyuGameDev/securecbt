<section class="sheet mb-4">
    <div class="sheet-heading"><h2>APK Android</h2><span class="tag">Kode minimum {{ config('exam.android.minimum') }}</span></div>
    <div class="table-responsive">
        <table class="table mobile-table"><thead><tr><th>Versi</th><th>Ukuran</th><th>SHA-256</th><th>Status</th><th>Tindakan</th></tr></thead>
        <tbody>
        @forelse($releases as $file)
        @php($live=$file->published_at && !$file->revoked_at)
        @php($approved=in_array($file->sha256,config('exam.android.releases'),true) && $file->version_code>=config('exam.android.minimum') && config('exam.android.enabled'))
        <tr><td data-label="Versi">{{ $file->version_name }} ({{ $file->version_code }})</td>
            <td data-label="Ukuran">{{ number_format($file->size/1048576,2,',','.') }} MB</td>
            <td data-label="SHA-256"><code class="text-break small">{{ $file->sha256 }}</code></td>
            <td data-label="Status"><span class="tag {{ $live && $approved?'ok':'quiet' }}">{{ !$approved?'Tidak diizinkan':($live?'Terbit':($file->revoked_at?'Dicabut':'Draf')) }}</span></td>
            <td data-label="Tindakan">
            @if($live || $approved)
            <form method="post" action="{{ route('distribution.publish',$file->id) }}" data-confirm="{{ $live?'Tarik rilis ini dari portal unduhan?':'Ganti rilis aktif dengan versi ini?' }}">@csrf
                <button class="btn btn-light btn-sm" name="action" value="{{ $live?'revoke':'publish' }}">{{ $live?'Tarik':'Terbitkan' }}</button></form>
            @else — @endif
            </td>
        </tr>
        @empty<tr><td colspan="5">Belum ada APK rilis. Unduhan akan tersedia setelah penerbitan.</td></tr>@endforelse
        </tbody></table>
    </div>{{ $releases->links() }}
    <details class="sheet-body border-top">
        <summary class="fw-semibold">Unggah rilis Android</summary>
        <p class="small mt-3">Verifikasi dengan apksigner dan apkanalyzer di komputer tepercaya. Daftarkan SHA-256 berkas rilis di ANDROID_RELEASE_SHA256, serta sidik sertifikat resmi secara terpisah. Server memeriksa checksum yang disetujui operator.</p>
        <form method="post" enctype="multipart/form-data" action="{{ route('distribution.apk') }}" class="row g-3">@csrf
            <div class="col-lg-3"><x-field name="version_code" type="number" min="1" label="Kode versi" required/></div>
            <div class="col-lg-3"><x-field name="version_name" label="Nama versi" required placeholder="1.0.0"/></div>
            <div class="col-lg-6"><x-field name="apk" type="file" label="Berkas rilis" accept=".apk" required help="Maksimal 64 MB, mengikuti batas hosting."/></div>
            <div class="col-12"><x-field name="notes" type="textarea" label="Catatan rilis" required maxlength="3000"/></div>
            <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="approved" value="1" required>Identitas paket, versi, tanda tangan rilis, dan izin sudah diperiksa di luar server.</label></div>
            <div class="col-12"><button class="btn btn-primary">Simpan draf rilis</button></div>
        </form>
    </details>
</section>
