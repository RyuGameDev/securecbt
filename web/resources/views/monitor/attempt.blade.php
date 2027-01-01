<x-layout :title="$participant->name" :subtitle="$exam->title.' · '.$participant->classroom.' · '.$participant->number" parent="Pengawasan" :parent-url="Route::has('monitor.show')?route('monitor.show',$exam):route('dashboard')">
@php($labels=\App\Services\Security\Incidents::class)
<x-stats :items="['Status'=>[$item::LABELS[$item->status],'shield-lock'],'Batas waktu'=>[$item->deadline->format('H:i:s'),'clock'],'Terjawab'=>[$item->answered.' / '.$item->policy['question_count'],'list-check'],'Tambahan'=>[$item->extra_minutes.' menit','stopwatch']]"/>
<div class="row g-4">
    <div class="col-xl-8">
        <section class="sheet mb-4">
            <div class="sheet-heading"><h2>Riwayat keamanan</h2><a class="btn btn-sm btn-light" href="{{ route('monitor.attempt',[$exam,$item]) }}"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Perbarui</a></div>
            <div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Kejadian</th><th>Klasifikasi</th><th>Hasil</th></tr></thead>
            <tbody>
            @forelse($events as $event)
            <tr><td>{{ substr($event->created_at,11,8) }}</td><td>{{ $labels::TYPES[$event->type]??$event->type }}
            <div class="small text-muted">{{ $event->source }} @if($event->duration_ms!==null) · {{ number_format($event->duration_ms/1000,1,',','.') }} detik @endif</div></td>
            <td>{{ $labels::LEVELS[$event->severity] }}</td>
            <td><span class="tag {{ $event->effect==='locked'?'bad':'' }}">{{ $labels::EFFECTS[$event->effect] }}</span></td></tr>
            @empty<tr><td colspan="4">Belum ada kejadian.</td></tr>@endforelse
            </tbody></table></div>
            {{ $events->links() }}
        </section>
        <section class="sheet">
            <div class="sheet-heading"><h2>Catatan pengawas</h2></div>
            <div class="sheet-body">
            @forelse($notes as $note)
                <p><strong>{{ \App\Http\Controllers\InterventionController::ACTIONS[$note->action]??$note->action }} @if($note->minutes) · {{ $note->minutes }} menit @endif</strong><br>{{ $note->reason }}<br><small class="text-muted">{{ $note->name }} · {{ $note->created_at }}</small></p>
            @empty Belum ada catatan. @endforelse
            </div>
        </section>
    </div>
    <div class="col-xl-4">
        <section class="sheet sheet-body">
            <h2>Pemeriksaan sesi</h2>
            <p>{{ ucfirst($item->client) }} {{ $item->client_version }} · {{ $item->policy['mode'] }}<br>Koneksi terakhir {{ $item->last_seen_at?->format('H:i:s')??'—' }}</p>
            @if($item->transfer_pending)<div class="alert alert-warning">Menunggu kode pindah di perangkat baru. Perbarui halaman setelah peserta memasukkannya.</div>@endif
            <p class="small text-muted">Sinyal teknis memerlukan tinjauan. Pastikan identitas peserta dan periksa kondisi perangkat sebelum mengambil tindakan.</p>
            @can('supervise',$exam)
            <form method="post" action="{{ route('monitor.act',[$exam,$item]) }}" data-confirm="Laksanakan tindakan ini untuk peserta yang dipilih?">@csrf
                <input type="hidden" name="generation" value="{{ $item->lock_generation }}">
                <div class="mb-3"><x-field name="action" label="Tindakan" :options="$actions" data-switch="action" required/></div>
                <div data-switch-group="action" data-show="extend" class="mb-3" hidden><x-field name="minutes" label="Menit tambahan" type="number" min="1" max="30" required help="Maksimal 30 menit per tindakan, 60 menit seluruhnya."/></div>
                <div data-switch-group="action" data-show="transfer" class="alert alert-warning" hidden>Sesi lama langsung dicabut. Berikan kode pindah pada siswa, kemudian buka sesi setelah memeriksa perangkat baru.</div>
                <div data-switch-group="action" data-show="invalidate" class="mb-3" hidden>
                    <p class="alert alert-danger">Percobaan yang terkunci akan dibatalkan dan tidak dihitung. Peserta hanya dapat memulai ulang bila jadwal masih mengizinkan.</p>
                    <x-field name="confirmation_number" label="Ketik nomor peserta" autocomplete="off" required/>
                </div>
                <div class="mb-3"><x-field name="reason" label="Alasan atau catatan" type="textarea" minlength="5" maxlength="500" rows="3" required help="Hindari data pribadi dan kode rahasia."/></div>
                <label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="confirm" value="1" required>Saya telah memeriksa peserta dan tindakan yang dipilih.</label>
                <button class="btn btn-primary">Konfirmasi tindakan</button>
            </form>
            @endcan
        </section>
    </div>
</div>
</x-layout>
