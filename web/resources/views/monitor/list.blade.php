<div class="table-responsive"><table class="table table-hover mobile-table">
<thead><tr><th>Nama ujian</th><th>Ruang dan kelas</th><th>Jadwal</th><th>Peserta</th><th>Status</th><th>Pengawasan</th></tr></thead>
<tbody>
@forelse($items as $row)
<tr><td data-label="Ujian"><strong>{{ $row->title }}</strong><small class="d-block text-muted">{{ $row->subject }}</small></td>
<td data-label="Ruang">{{ $row->room }} · {{ $row->classroom }}</td>
<td data-label="Jadwal">{{ $row->starts_at->translatedFormat('d M Y, H:i') }} – {{ $row->ends_at->translatedFormat($row->starts_at->isSameDay($row->ends_at)?'H:i':'d M Y, H:i') }}</td>
<td data-label="Peserta">{{ $row->active_count }} aktif / {{ $row->total }}@if($row->locked_count)<small class="d-block text-danger">{{ $row->locked_count }} terkunci</small>@endif</td>
<td data-label="Status"><span class="tag {{ $row->phase()==='open'?'ok':'' }}">{{ $row::STATES[$row->phase()] }}</span></td>
<td data-label="Tindakan"><div class="actions"><a class="btn btn-sm btn-outline-primary" href="{{ route('monitor.show',$row->id) }}">Pantau sesi</a>
@if(auth()->user()->has('developer') && $row->phase()==='scheduled')<a class="btn btn-light btn-sm" href="{{ route('sessions.edit',$row->id) }}">Atur sesi</a>@endif
</div></td></tr>
@empty<tr><td colspan="6">Tidak ada sesi yang sesuai. Periksa jadwal dan penugasan pengawas.</td></tr>@endforelse
</tbody></table></div>
