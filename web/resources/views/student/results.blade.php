<x-layout title="Hasil ujian" subtitle="Nilai tampil setelah guru menyelesaikan koreksi dan memublikasikan hasil.">
<section class="sheet"><div class="sheet-heading"><h2>Riwayat pengerjaan</h2></div>
<div class="table-responsive"><table class="table mobile-table"><thead><tr><th>Ujian</th><th>Dikumpulkan</th><th>Status nilai</th><th>Nilai akhir</th><th>Ketuntasan</th><th>Tinjauan</th></tr></thead>
<tbody>@forelse($items as $i)
<tr><td data-label="Ujian"><strong>{{ $i->title }}</strong><small class="text-muted d-block">Percobaan {{ $i->sequence }} · {{ \App\Models\ExamAttempt::LABELS[$i->status] }}</small></td><td data-label="Waktu">{{ $i->submitted_at }}</td>
<td data-label="Status">{{ $i->grade_status==='published'?'Dipublikasikan':($i->grade_status==='pending'?'Menunggu koreksi':'Belum dipublikasikan') }}</td>
<td data-label="Nilai">{{ $i->score===null?'—':(float)$i->score.' / '.(float)$i->max_score }}</td>
<td data-label="Hasil">@if($i->score!==null)<span class="tag {{ $i->score>=$i->minimum_score?'ok':'warn' }}">{{ $i->score>=$i->minimum_score?'Tuntas':'Perlu remedial' }}</span>@else — @endif</td>
<td data-label="Tinjauan">@if($i->allow_review && $i->score!==null)<a class="btn btn-sm btn-light" href="{{ route('student.result',$i->id) }}">Lihat jawaban</a>@else — @endif</td></tr>
@empty<x-empty cols="6" message="Anda belum menyelesaikan ujian."/>@endforelse</tbody>
</table></div><div class="pager">{{ $items->links() }}</div>
</section></x-layout>
