<x-layout title="Log audit" subtitle="Riwayat akses sensitif dan perubahan administratif.">
<section class="sheet">
    <form method="get" class="sheet-heading"><div class="actions"><label for="q" class="fw-semibold">Aktivitas</label><input class="form-control w-auto" type="search" id="q" name="q" value="{{ request('q') }}"><button class="btn btn-light">Cari</button></div><span>{{ $logs->total() }} catatan</span></form>
    <div class="table-responsive"><table class="table"><thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Referensi</th><th>Keterangan</th></tr></thead><tbody>
    @forelse($logs as $log)<tr><td class="text-nowrap">{{ $log->created_at }}</td><td>{{ $log->name??'Sistem' }}</td><td>{{ \App\Support\AuditLabels::action($log->action) }}</td><td>{{ $log->target }}</td><td>@foreach(json_decode($log->context??'{}',true) as $key=>$value)<div>{{ \App\Support\AuditLabels::field($key) }} · {{ $value }}</div>@endforeach</td></tr>
    @empty<x-empty cols="5" message="Tidak ada aktivitas yang cocok."/>@endforelse
    </tbody></table></div><div class="pager">{{ $logs->links() }}</div>
</section>
</x-layout>
