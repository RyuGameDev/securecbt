<section class="sheet mb-4">
    <div class="sheet-heading"><h2>Penugasan mengajar</h2><span class="text-muted">{{ count($assignments) }} penugasan aktif</span></div>
    <div class="table-responsive">
    <table class="table"><thead><tr><th>Kelas</th><th>Mata pelajaran</th><th>Tahun ajaran</th><th>Semester</th></tr></thead><tbody>
    @forelse ($assignments as $item)
    <tr><td>{{ $item->classroom }}</td><td>{{ $item->subject }}</td><td>{{ $item->year }}</td><td>{{ $item->semester }}</td></tr>
    @empty<x-empty cols="4" message="Belum ada penugasan. Hubungi administrator sekolah untuk menambahkan kelas."/>@endforelse
    </tbody></table></div>
</section>
