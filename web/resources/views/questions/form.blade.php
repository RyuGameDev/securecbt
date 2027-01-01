@php
    $kind=old('kind',$version?->kind??'single');
    $key=$version?->key_data??[];
    $options=in_array($version?->kind,['boolean',null],true)?[]:$version->options;
    $assignment=$item ? $assignments->firstWhere('semester_id',$item->semester_id)?->id : $assignments->first()?->id;
    $classes=$assignments->mapWithKeys(fn($a)=>[$a->id=>$a->subject.' · '.$a->classroom.' · '.$a->semester.' '.$a->year]);
    $optionCount=min(10,max(2,count((array)old('options',$options?:array_fill(0,5,[])))));
@endphp
<x-layout :title="$item?'Ubah soal':'Buat soal'" parent="Bank soal" :parent-url="route('questions.index')" :subtitle="$item?'Perubahan disimpan sebagai versi baru. Ujian sebelumnya tidak berubah.':'Pilih jenis soal, isi pertanyaan, lalu periksa kunci dan bobot.'">
@if(!$assignments->count())<div class="alert alert-info">Penugasan mengajar yang sesuai belum tersedia.</div>
@else
<form method="post" action="{{ route('questions.save',$item?->id) }}" id="question-editor" data-upload="{{ route('questions.upload') }}">@csrf
    @if($item)<input type="hidden" name="version" value="{{ $item->version }}">@endif
    <div class="row g-4">
        <div class="col-xl-8">
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Isi pertanyaan</h2>@if($version)<span class="tag">Versi {{ $version->version }}</span>@endif</div>
                <div class="sheet-body">
                    <div class="mb-3"><x-field name="kind" label="Jenis soal" :options="$types" :value="$kind" :empty="false" data-switch="questionType" required/></div>
                    <x-field name="body" label="Pertanyaan" type="textarea" :value="$version?->body" rows="5" data-rich/>
                    <div class="form-text">Gunakan tombol rumus untuk menulis LaTeX, misalnya \(x^2 + y^2\). Unggah gambar hanya dari bahan yang diizinkan sekolah.</div>
                </div>
            </section>
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Jawaban dan penilaian</h2></div>
                <div class="sheet-body">
                    <div data-switch-group="questionType" data-show="single,multiple,matching" id="option-area">
                        <p class="text-muted" data-switch-group="questionType" data-show="single,multiple">Centang jawaban benar. Pilihan kosong yang tidak ditandai akan dilewati.</p>
                        <p class="text-muted" data-switch-group="questionType" data-show="matching">Tuliskan pernyataan beserta pasangan yang tepat. Urutan pasangan akan diacak.</p>
                        <div id="option-rows">
                        @for($i=0;$i<10;$i++)
                        @php
                            $opt=$options[$i]??[];
                            $prompt=$version?->prompts[$i]??[];
                            $selected=in_array($opt['id']??'', $key['answers']??[],true);
                        @endphp
                        <fieldset class="option-edit" data-option-row @if($i>=$optionCount)hidden @endif>
                            <legend class="fs-6">Pilihan {{ chr(65+$i) }}</legend>
                            <input type="hidden" name="options[{{ $i }}][id]" value="{{ old('options.'.$i.'.id',$opt['id']??'') }}">
                            <div data-switch-group="questionType" data-show="matching" class="mb-2">
                                <input type="hidden" name="options[{{ $i }}][prompt_id]" value="{{ old('options.'.$i.'.prompt_id',$prompt['id']??'') }}">
                                <label for="left{{ $i }}" class="form-label">Pernyataan {{ $i+1 }}</label>
                                <textarea class="form-control" rows="2" id="left{{ $i }}" name="options[{{ $i }}][left]" data-rich>{{ old('options.'.$i.'.left',$prompt['html']??'') }}</textarea>
                            </div>
                            <label for="opt{{ $i }}" class="visually-hidden">Isi pilihan {{ chr(65+$i) }}</label>
                            <textarea class="form-control" rows="2" id="opt{{ $i }}" name="options[{{ $i }}][html]" data-rich>{{ old('options.'.$i.'.html',$opt['html']??'') }}</textarea>
                            <div class="actions mt-2" data-switch-group="questionType" data-show="single,multiple">
                                <label class="form-check mb-0"><input class="form-check-input" name="options[{{ $i }}][correct]" type="checkbox" value="1" @checked(old('options.'.$i.'.correct',old('kind')?false:$selected))>Jawaban benar</label>
                                <label class="form-check mb-0"><input class="form-check-input" name="options[{{ $i }}][fixed]" type="checkbox" value="1" @checked(old('options.'.$i.'.fixed',old('kind')?false:($opt['fixed']??false)))>Posisi tetap</label>
                            </div>
                        </fieldset>
                        @endfor
                        </div>
                        <div class="actions mb-3"><button type="button" class="btn btn-sm btn-light" data-add-option>+ Tambah pilihan</button><button type="button" class="btn btn-sm btn-light" data-remove-option>Hapus pilihan terakhir</button></div>
                    </div>
                    <div data-switch-group="questionType" data-show="boolean">
                        <x-field name="truth" label="Kunci" :options="['true'=>'Benar','false'=>'Salah']" :value="$version?->kind==='boolean'?($key['answers'][0]??''):''"/>
                    </div>
                    <div data-switch-group="questionType" data-show="short">
                        <x-field name="accepted" label="Jawaban yang diterima" type="textarea" rows="4" :value="$version?->kind==='short'?implode(PHP_EOL,$key['answers']):''" help="Masukkan satu jawaban per baris."/>
                        <label class="form-check mt-2"><input class="form-check-input" name="case_sensitive" type="checkbox" value="1" @checked(old('case_sensitive',$key['case_sensitive']??false))>Bedakan huruf besar dan kecil</label>
                    </div>
                    <div data-switch-group="questionType" data-show="numeric" class="row g-3">
                        <div class="col-sm-6"><x-field name="number" label="Nilai acuan" type="number" step="any" :value="$key['number']??null"/></div>
                        <div class="col-sm-6"><x-field name="tolerance" label="Toleransi absolut" type="number" min="0" step="any" :value="$key['tolerance']??0"/></div>
                    </div>
                    <div data-switch-group="questionType" data-show="essay"><x-field name="rubric" label="Rubrik penilaian" type="textarea" rows="5" :value="$key['rubric']??null" help="Uraikan kriteria dan alokasi poin untuk koreksi manual."/></div>
                    <div data-switch-group="questionType" data-show="single,multiple" class="mt-3">
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="shuffle" value="1" @checked(old('shuffle',!old('kind') && ($version?->shuffle??true)))>Acak pilihan yang tidak memiliki posisi tetap</label>
                    </div>
                    <div data-switch-group="questionType" data-show="multiple,matching" class="mt-2">
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="partial" value="1" @checked(old('partial',$key['partial']??false))>Berikan nilai parsial</label>
                    </div>
                    <div data-switch-group="questionType" data-show="single,multiple,boolean,matching,short,numeric" class="mt-3">
                        <x-field name="penalty" label="Pengurangan untuk jawaban salah (%)" type="number" step="0.01" min="0" max="100" :value="$key['penalty']??0" help="Berlaku pada jawaban salah tanpa kredit parsial. Jawaban kosong selalu bernilai 0."/>
                    </div>
                    <div class="mt-3"><x-field name="explanation" label="Pembahasan (opsional)" type="textarea" :value="$version?->explanation" rows="3" data-rich/></div>
                </div>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Pengelompokan</h2></div>
                <div class="sheet-body">
                    <div class="mb-3"><x-field name="assignment_id" label="Penugasan" :options="$classes" :value="$assignment" required/></div>
                    <div class="mb-3"><x-field name="topic" label="Materi" :value="$item?->topic" required/></div>
                    <div class="mb-3"><x-field name="competency" label="Kompetensi" :value="$item?->competency"/></div>
                    <div class="mb-3"><x-field name="tags" label="Tag" :value="$item?->tags" help="Pisahkan dengan koma."/></div>
                    <div class="mb-3"><x-field name="difficulty" label="Tingkat kesulitan" :options="['mudah'=>'Mudah','sedang'=>'Sedang','sulit'=>'Sulit']" :value="$item?->difficulty??'sedang'" required/></div>
                    <div class="mb-3"><x-field name="weight" type="number" label="Bobot (poin)" min="0.01" step="0.01" max="1000" :value="$version?->weight??1" required/></div>
                    <x-field name="state" label="Status" :options="['draft'=>'Draf','ready'=>'Siap digunakan']" :value="$item?->state==='ready'?'ready':'draft'" required/>
                    @if($colleagues->count())
                    <fieldset class="mt-3"><legend class="fs-6">Bagikan kepada guru</legend>
                    @foreach($colleagues as $colleague)<label class="form-check"><input class="form-check-input" type="checkbox" name="shares[]" value="{{ $colleague->user_id }}" @checked(in_array($colleague->user_id,(array)old('shares',$shares)))>{{ $colleague->teacher }}</label>@endforeach
                    <div class="form-text">Guru yang dipilih dapat membaca, memakai, dan menyalin soal beserta kunci.</div></fieldset>@endif
                </div>
            </section>
            <div class="actions mb-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check2" aria-hidden="true"></i>Simpan dan tinjau</button><a class="btn btn-light" href="{{ route('questions.index') }}">Batal</a></div>
        </div>
    </div>
</form>
@endif
</x-layout>
