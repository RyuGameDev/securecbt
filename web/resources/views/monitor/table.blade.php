<dl class="sheet monitor-totals mb-3">
    @foreach(['total'=>'Peserta','absent'=>'Belum login','logged'=>'Sudah login','working'=>'Mengerjakan','locked'=>'Terkunci','stale'=>'Koneksi terlambat','finished'=>'Selesai','violations'=>'Pelanggaran'] as $key=>$label)
        <div><dt>{{ $label }}</dt><dd @class(['text-danger'=>$totals[$key]>0 && in_array($key,['locked','violations']),'text-warning-emphasis'=>$key==='stale' && $totals[$key]>0])>{{ $totals[$key] }}</dd></div>
    @endforeach
</dl>
@if($pending->isNotEmpty())
<section class="sheet sheet-body mb-3">
    <h2>Verifikasi terbatas Android</h2>
    <p>Periksa langsung identitas, perangkat dan aplikasi. Masukkan sidik kunci dari layar peserta. Permintaan berlaku lima menit. Attestasi perangkat keras, identitas APK, dan boot tidak tersedia.</p>
    @foreach($pending as $request)
    <details class="mb-2">
        <summary>{{ $request->name }} · {{ $request->nis }} · versi yang dilaporkan {{ $request->version }} · sampai {{ substr($request->expires_at,11) }}</summary>
        <form method="post" action="{{ route('monitor.approve',$exam) }}" class="row g-3 mt-1" data-confirm="Izinkan kunci ini hanya untuk sesi kompatibilitas tersebut?">@csrf
            <input type="hidden" name="session" value="{{ $request->id }}">
            <div class="col-md-4"><x-field name="fingerprint" :id="'fp-'.$request->id" label="Sidik kunci (12 karakter)" minlength="12" maxlength="12" required autocomplete="off"/></div>
            <div class="col-md-8"><x-field name="reason" :id="'reason-'.$request->id" label="Alasan persetujuan" minlength="5" maxlength="500" required/></div>
            <div class="col-12"><label class="form-check"><input type="checkbox" name="confirm" value="1" required class="form-check-input">Saya sudah memeriksa perangkat peserta secara langsung.</label></div>
            <div class="col-12"><button class="btn btn-primary">Setujui kunci</button></div>
        </form>
    </details>
    @endforeach
</section>
@endif
<section class="sheet mb-4">
    <div class="sheet-heading"><h2>Peserta ujian</h2><span class="small text-muted">{{ $totals['present'] }} hadir · {{ $totals['alerts'] }} kejadian untuk ditinjau</span></div>
    <div class="table-responsive">
    <table class="table table-hover mobile-table monitoring">
        <thead><tr><th>Peserta dan NIS</th><th>Kelas dan nomor</th><th>Kehadiran</th><th>Klien dan verifikasi</th><th>Status</th><th>Progres</th><th>Sisa waktu</th><th>Koneksi terakhir</th><th>Pelanggaran</th><th>Tindakan</th></tr></thead>
        <tbody>
            @forelse($items as $p)
            <tr>
                <td data-label="Peserta dan NIS"><strong>{{ $p->name }}</strong><small class="d-block">{{ $p->nis }}</small></td>
                <td data-label="Kelas dan nomor">{{ $p->classroom }}<small class="d-block">{{ $p->number }}</small></td>
                <td data-label="Kehadiran">
                    @if($actions && !$p->attempt && $exam->state==='scheduled')
                    <form action="{{ route('monitor.attendance',[$exam,$p->id]) }}" method="post" data-confirm="{{ $p->attendance_at?'Batalkan tanda hadir untuk peserta ini?':'Tandai peserta ini sudah hadir?' }}">@csrf
                    <input type="hidden" name="present" value="{{ $p->attendance_at?0:1 }}">
                    <button class="btn btn-sm btn-light text-nowrap" aria-label="{{ ($p->attendance_at?'Batalkan kehadiran ':'Tandai hadir ').$p->name }}">{{ $p->attendance_at?'Hadir ✓':'Tandai hadir' }}</button></form>
                    @else {{ $p->attendance_at?'Hadir':'Belum hadir' }} @endif
                    <small class="d-block text-muted text-nowrap">{{ $p->logged?'Sudah login':'Belum login' }}</small>
                </td>
                <td data-label="Klien dan verifikasi">{{ $p->platform }} {{ $p->client_version }}<small class="d-block text-muted">{{ $p->verified }}</small></td>
                <td data-label="Status"><span class="tag {{ $p->status==='LOCKED'?'bad':($p->status==='IN_PROGRESS'?'ok':'quiet') }}">{{ $p->label }}</span></td>
                <td data-label="Terjawab" class="text-nowrap">{{ $p->progress }}</td>
                <td data-label="Sisa waktu">@if($p->until)<span data-until="{{ $p->until }}">{{ gmdate('H:i:s',max(0,$p->until-time())) }}</span>@else — @endif</td>
                <td data-label="Koneksi">{{ $p->last_seen_at?substr($p->last_seen_at,11):'—' }}@if($p->stale)<small class="d-block text-danger">Terlambat</small>@endif</td>
                <td data-label="Pelanggaran">{{ (int)$p->violations }}@if($p->alerts)<small class="d-block text-danger">{{ $p->alerts }} tinjauan</small>@endif</td>
                <td data-label="Tindakan">@if($p->attempt)<a class="btn btn-sm btn-outline-primary" href="{{ route('monitor.attempt',[$exam,$p->attempt]) }}" aria-label="Periksa {{ $p->name }}">Periksa</a>@else — @endif</td>
            </tr>
            @empty<tr><td colspan="10">Tidak ada peserta yang sesuai dengan filter.</td></tr>@endforelse
        </tbody>
    </table>
    </div>
    {{ $items->links() }}
    <p class="px-3 py-2 small text-muted mb-0">Login menunjukkan sesi akun yang belum habis. Keterlambatan koneksi lebih dari {{ max(30,3*config('exam.heartbeat')) }} detik perlu diperiksa. Angka pelanggaran hanya mencakup kejadian yang diklasifikasikan sebagai pelanggaran kebijakan.</p>
</section>
<section class="sheet mb-4">
    <div class="sheet-heading"><h2>Catatan terbaru</h2><small class="text-muted">Seluruh catatan tersedia pada berita acara</small></div>
    <div class="table-responsive"><table class="table mobile-table"><thead><tr><th>Waktu</th><th>Pengawas</th><th>Peserta</th><th>Tindakan</th><th>Keterangan</th></tr></thead>
    <tbody>
        @forelse($notes as $note)<tr>
        <td data-label="Waktu">{{ $note->created_at }}</td><td data-label="Pengawas">{{ $note->name }}</td><td data-label="Peserta">{{ $note->number??'Seluruh sesi' }}</td>
        <td data-label="Tindakan">{{ \App\Http\Controllers\MonitorController::description($note->action) }} {{ $note->minutes?$note->minutes.' menit':'' }}</td><td data-label="Keterangan">{{ $note->reason }}</td>
        </tr>@empty<tr><td colspan="5">Belum ada catatan.</td></tr>@endforelse
    </tbody></table></div>
</section>
