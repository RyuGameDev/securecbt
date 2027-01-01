<x-layout title="Data akademik" subtitle="Siapkan tahun ajaran, kelas, serta pembagian tugas mengajar.">
    <nav class="tabbar" aria-label="Data akademik">@foreach($sections as $key=>$title)<a href="{{ route('academic.index',$key) }}" @if($section===$key)aria-current="page"@endif>{{ $title }}</a>@endforeach</nav>
    <div class="row g-4">
        <div class="{{ $section==='tingkat'?'col-12':'col-xl-8' }}">
            <section class="sheet">
                <div class="sheet-heading"><h2>{{ $sections[$section] }}</h2><span class="text-muted">{{ $items->total() }} data</span></div>
                <div class="table-responsive">
                    <table class="table"><thead><tr>
                    <th>{{ ['kelas'=>'Kode kelas','penugasan'=>'Guru','tahun'=>'Tahun ajaran','semester'=>'Semester','tingkat'=>'Tingkat'][$section]??'Kode' }}</th>
                    @if(in_array($section,['kelas','semester','penugasan']))<th>Periode</th>@endif
                    @if(in_array($section,['mapel','ruang','kelas','penugasan']))<th>{{ ['kelas'=>'Tingkat','penugasan'=>'Kelas dan pelajaran'][$section]??'Nama' }}</th>@endif
                    <th>Status</th><th>Tindakan</th></tr></thead><tbody>
                    @forelse($items as $item)
                    <tr>
                        <td class="fw-semibold">{{ $item->teacher??$item->code??$item->name }}</td>
                        @if(isset($item->year))<td class="text-nowrap">{{ $item->year }} {{ $item->semester??'' }}</td>@endif
                        @if(in_array($section,['mapel','ruang']))<td>
                            <details><summary>{{ $item->name }}</summary><form class="actions mt-2" method="post" action="{{ route('academic.change',[$section,$item->id]) }}">@csrf
                            <input name="name" class="form-control" aria-label="Ubah nama" value="{{ $item->name }}" required><button name="action" value="ubah" class="btn btn-sm btn-light">Simpan</button></form></details>
                        </td>@elseif($section==='kelas')<td>{{ $item->level }}</td>@elseif($section==='penugasan')<td>{{ $item->classroom }} · {{ $item->subject }}</td>@endif
                        <td>@if($item->archived_at)<span class="tag quiet">Diarsipkan</span>@elseif($section==='tahun' && !$item->active)<span class="tag">Tersedia</span>@else<span class="tag ok">Aktif</span>@endif</td>
                        <td><form class="actions" method="post" action="{{ route('academic.change',[$section,$item->id]) }}">@csrf
                        @if($section==='tahun' && !$item->archived_at && !$item->active)<button name="action" value="aktifkan" data-confirm="Jadikan tahun ini sebagai tahun ajaran aktif?" class="btn btn-sm btn-outline-primary">Aktifkan</button>@endif
                        @if($item->archived_at)<button class="btn btn-sm btn-light" name="action" value="pulihkan">Pulihkan</button>
                        @elseif(!($item->active??false))<button class="btn btn-sm btn-light" data-confirm="Arsipkan data ini? Data terkait tidak akan tersedia untuk penugasan baru." name="action" value="arsip">Arsipkan</button>
                        @else<span class="text-muted">Tahun berjalan</span>@endif</form></td>
                    </tr>
                    @empty<x-empty cols="5" message="Belum ada data. Gunakan formulir untuk menambah entri pertama."/>@endforelse
                    </tbody></table>
                </div><div class="pager">{{ $items->links() }}</div>
            </section>
        </div>
        @if($section!=='tingkat')
        <div class="col-xl-4">
            <form class="sheet" method="post" action="{{ route('academic.store',$section) }}">@csrf
                <div class="sheet-heading"><h2>Tambah {{ strtolower($sections[$section]) }}</h2></div>
                <div class="sheet-body">
                @foreach($options as $field=>[$label,$values])
                    <div class="mb-3"><x-field :name="$field" :label="$label" :options="$values" required/>
                        @if(!count($values))<div class="form-text">Tambahkan data {{ strtolower($label) }} terlebih dahulu.</div>@endif
                    </div>
                @endforeach
                @if(in_array($section,['mapel','ruang','kelas']))<div class="mb-3"><x-field name="code" label="Kode" maxlength="32" required/></div>@endif
                @if($section==='tahun')<div class="mb-3"><x-field name="name" label="Tahun ajaran" placeholder="2026/2027" required/></div>
                @elseif(in_array($section,['mapel','ruang']))<div class="mb-3"><x-field name="name" label="Nama" required/></div>@endif
                <button class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Tambah data</button>
                </div>
            </form>
        </div>
        @endif
    </div>
</x-layout>
