<x-layout :title="$exam->title" parent="Hasil ujian" :parent-url="route('student.results')" :subtitle="'Nilai '.(float)$attempt->score.' dari '.$exam->max_score">
@foreach($items as $item)
<section class="sheet mb-4"><div class="sheet-heading"><h2>Soal {{ $item->position }}</h2><span class="tag">{{ (float)$item->points }} / {{ (float)$item->weight }} poin</span></div>
<div class="sheet-body">
    <div class="rich-content mb-3" data-math>{!! $item->body !!}</div>
    @foreach($item->prompts as $row)<div class="rich-content" data-math>{{ $loop->iteration }}. {!! $row['html'] !!}</div>@endforeach
    @if($item->options)<details class="mb-3"><summary>Daftar pilihan dalam urutan asli</summary>@foreach($item->options as $o)<div class="rich-content" data-math>{{ chr($loop->index+65) }}. {!! $o['html'] !!}</div>@endforeach</details>@endif
    <h3>Jawaban Anda</h3><p class="preserve-lines">{{ $item->display }}</p>
    @if($item->feedback)<h3>Catatan guru</h3><p class="preserve-lines">{{ $item->feedback }}</p>@endif
    @if($item->explanation)<h3>Pembahasan</h3><div class="rich-content" data-math>{!! $item->explanation !!}</div>@endif
</div></section>
@endforeach</x-layout>
