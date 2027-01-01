@php
    $titles=\App\Models\Exam::KINDS;
    $kind=$variant??$source?->kind??'harian';
    $name=$exam?->title??($source?(($titles[$variant]??'Salinan').' · '.$source->title):'');
    $selection=$rules?'pool':'manual';
    $picked=old('question_ids',array_keys($chosen));
@endphp
<x-layout :title="$exam?'Ubah draf ujian':'Buat ujian'" parent="Ujian" :parent-url="route('exams.index')" subtitle="Satu jadwal berlaku untuk satu kelas dan ruang.">
    @if(!$assignments->count())<div class="alert alert-info">Hubungi administrator untuk menambahkan penugasan mengajar.</div>
    @else
    <form method="get" class="sheet sheet-body mb-4">
        <div class="row align-items-end g-3">
            <div class="col-md-8"><label for="assignment" class="form-label">Penugasan mengajar</label>
            <select id="assignment" name="assignment" class="form-select">@foreach($assignments as $id=>$label)<option value="{{ $id }}" @selected($selected===$id)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-4"><button class="btn btn-light" data-confirm="Muat kelas yang dipilih? Isian yang belum disimpan akan dihapus.">Muat kelas dan soal</button></div>
        </div>
    </form>
    @if(!$rooms->count() || !$proctors->count() || !$bank->count() || !$students->count())
        <div class="alert alert-warning">Kelas {{ $assignment->classroom }} belum siap. Pastikan tersedia minimal satu ruang ujian, satu pengawas, satu siswa aktif, serta soal berstatus siap pada mata pelajaran dan tingkat ini.</div>
    @endif
    @if($source)<p class="alert alert-info">Penyimpanan draf memakai versi terbaru soal yang berstatus siap. Periksa kembali pilihan dan kuota sebelum menyimpan.</p>@endif
    <form method="post" action="{{ route('exams.save',$exam?->id) }}" id="exam-builder">@csrf
        <input type="hidden" name="assignment_id" value="{{ $selected }}">
        @if($exam?->parent_id || ($variant && $source))<input type="hidden" name="parent_id" value="{{ $exam?->parent_id??$source?->id }}">@endif
        <section class="sheet mb-4">
            <div class="sheet-heading"><h2>1. Informasi ujian</h2><span class="tag">{{ $assignment->subject }} · {{ $assignment->classroom }}</span></div>
            <div class="sheet-body"><div class="row g-3">
                <div class="col-md-8"><x-field name="title" label="Judul ujian" maxlength="180" :value="$name" required/></div>
                <div class="col-md-4"><x-field name="kind" label="Jenis ujian" :options="$titles" :value="$kind" required/></div>
                <div class="col-md-6"><x-field name="starts_at" label="Tanggal dan waktu mulai" type="datetime-local" :value="$exam?->starts_at?->format('Y-m-d\TH:i')" required/></div>
                <div class="col-md-6"><x-field name="ends_at" label="Tanggal dan waktu berakhir" type="datetime-local" :value="$exam?->ends_at?->format('Y-m-d\TH:i')" required/></div>
                <div class="col-md-4"><x-field name="duration" label="Durasi (menit)" type="number" min="1" max="480" :value="$source?->duration??60" required/></div>
                <div class="col-md-4"><x-field name="late_minutes" label="Toleransi terlambat (menit)" type="number" min="1" :value="$source?->late_minutes" help="Kosongkan agar siswa dapat mulai sampai jadwal berakhir."/></div>
                <div class="col-md-4"><x-field name="max_attempts" label="Jumlah percobaan" type="number" min="1" max="10" :value="$source?->max_attempts??1" required/></div>
                <div class="col-12"><x-field name="instructions" label="Petunjuk pengerjaan" type="textarea" rows="3" :value="$source?->instructions"/></div>
            </div></div>
        </section>
        <section class="sheet mb-4">
            <div class="sheet-heading"><h2>2. Peserta dan pengawasan</h2><span class="text-muted">{{ $students->count() }} siswa aktif</span></div>
            <div class="sheet-body">
                <div class="row g-3">
                    <div class="col-md-6"><x-field name="room_id" label="Ruang ujian" :options="$rooms" :value="$source?->exam_room_id" required/></div>
                    <div class="col-md-6"><x-field name="subset" label="Cakupan peserta" :options="[0=>'Seluruh kelas',1=>'Siswa tertentu']" :value="$subset===null?0:1" :empty="false" data-switch="subset" required/></div>
                    <div class="col-12" data-switch-group="subset" data-show="1">
                        <fieldset><legend class="fs-6">Daftar peserta terpilih</legend>
                            <div class="selection-list">@foreach($students as $student)
                            <label class="form-check"><input type="checkbox" class="form-check-input" name="participants[]" value="{{ $student->user_id }}" @checked(in_array($student->user_id,(array)old('participants',$subset??[])))>{{ $student->name }} · {{ $student->nis }}</label>
                            @endforeach</div>
                        </fieldset>
                    </div>
                    <div class="col-12"><fieldset><legend class="fs-6">Pengawas yang ditugaskan</legend>
                        <div class="selection-list">@foreach($proctors as $proctor)
                        <label class="form-check"><input type="checkbox" class="form-check-input" name="proctors[]" value="{{ $proctor->id }}" @checked(in_array($proctor->id,(array)old('proctors',$supervisors)))>{{ $proctor->name }} · {{ $proctor->proctor_code }}</label>
                        @endforeach</div>
                    </fieldset></div>
                    <div class="col-md-6"><x-field name="mode" label="Kebijakan klien" :options="$modes" :value="$source?->mode??'STRICT'" required/></div>
                    <div class="col-md-6"><x-field name="token" label="Token masuk (opsional)" type="password" autocomplete="new-password" minlength="6" maxlength="64" :help="$exam?->token_hash?'Kosongkan untuk mempertahankan token yang ada.':'Gunakan 6–64 karakter. Sampaikan langsung kepada pengawas.'"/>
                        @if($exam?->token_hash)<label class="form-check mt-2"><input type="checkbox" name="remove_token" class="form-check-input" value="1">Hapus token yang ada</label>@endif
                    </div>
                    <div class="col-12"><label class="form-check"><input name="allow_extra_time" type="checkbox" class="form-check-input" value="1" @checked(old('allow_extra_time',$source?->allow_extra_time))>Izinkan pengawas menambah waktu dengan alasan tercatat.</label></div>
                </div>
            </div>
        </section>
        <section class="sheet mb-4">
            <div class="sheet-heading"><h2>3. Pemilihan soal</h2><span class="tag" id="question-total" aria-live="polite">{{ $bank->count() }} tersedia</span></div>
            <div class="sheet-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><x-field name="selection" label="Metode pemilihan" :options="['manual'=>'Pilih soal secara manual','pool'=>'Acak berdasarkan kisi-kisi']" :value="$selection" :empty="false" data-switch="selection"/></div>
                    <div class="col-md-6"><x-field name="navigation" label="Navigasi" :options="['free'=>'Bebas','sequential'=>'Berurutan tanpa kembali']" :value="$source?->navigation??'free'" :empty="false"/></div>
                </div>
                <div class="actions">
                    <label class="form-check"><input name="shuffle_questions" type="checkbox" value="1" class="form-check-input" @checked(old('shuffle_questions',$source?->shuffle_questions??true))>Acak urutan soal</label>
                    <label class="form-check"><input name="shuffle_options" type="checkbox" value="1" class="form-check-input" @checked(old('shuffle_options',$source?->shuffle_options??true))>Acak pilihan yang diizinkan</label>
                </div>
            </div>
            <div class="table-responsive selection-table" data-switch-group="selection" data-show="manual">
                <table class="table"><thead><tr><th>Pilih</th><th>Soal</th><th>Materi</th><th>Kesulitan</th><th>Bobot</th></tr></thead>
                <tbody>@forelse($bank as $q)
                <tr>
                    <td><input type="checkbox" name="question_ids[]" class="form-check-input" value="{{ $q->id }}" @checked(in_array($q->id,(array)$picked)) aria-label="Pilih soal {{ $q->id }}"></td>
                    <td class="bank-snippet"><a href="{{ route('questions.show',$q->id) }}" target="_blank" rel="noopener">{{ Str::limit(trim(html_entity_decode(strip_tags($q->body)))?:'Soal bergambar',104) }}</a> <small>v{{ $q->version }}</small></td>
                    <td>{{ $q->topic }}</td><td>{{ ucfirst($q->difficulty) }}</td>
                    <td><input name="weights[{{ $q->id }}]" aria-label="Bobot soal {{ $q->id }}" type="number" step="0.01" min="0.01" max="1000" class="form-control weight-input" value="{{ old('weights.'.$q->id,$chosen[$q->id]??$q->weight) }}"></td>
                </tr>
                @empty<x-empty cols="5" message="Belum tersedia soal siap pakai."/>@endforelse
                </tbody></table>
            </div>
            <div class="table-responsive selection-table" data-switch-group="selection" data-show="pool">
                <table class="table"><thead><tr><th>Materi</th><th>Kesulitan</th><th>Tersedia</th><th>Jumlah diambil</th><th>Bobot per soal</th></tr></thead><tbody>
                @foreach($groups as $key=>$group)
                @php($i=$loop->index)
                <tr><td>{{ $group->first()->topic }}<input type="hidden" name="rules[{{ $i }}][topic]" value="{{ $group->first()->topic }}"></td>
                    <td>{{ ucfirst($group->first()->difficulty) }}<input type="hidden" name="rules[{{ $i }}][difficulty]" value="{{ $group->first()->difficulty }}"></td>
                    <td>{{ $group->count() }}</td>
                    <td><input type="number" name="rules[{{ $i }}][quota]" class="form-control weight-input" min="0" max="{{ $group->count() }}" value="{{ old('rules.'.$i.'.quota',$rules[$key]->quota??0) }}" aria-label="Kuota {{ $key }}" data-quota></td>
                    <td><input type="number" name="rules[{{ $i }}][weight]" class="form-control weight-input" min="0.01" max="1000" step="0.01" value="{{ old('rules.'.$i.'.weight',$rules[$key]->override_weight??$group->first()->weight) }}" aria-label="Bobot {{ $key }}"></td>
                </tr>
                @endforeach
                </tbody></table>
            </div>
        </section>
        <section class="sheet mb-4">
            <div class="sheet-heading"><h2>4. Nilai dan akses hasil</h2></div>
            <div class="sheet-body">
                <div class="row g-3 mb-3">
                    <div class="col-sm-6"><x-field name="max_score" label="Nilai maksimum" type="number" step="0.01" min="1" max="1000" :value="$source?->max_score??100" required/></div>
                    <div class="col-sm-6"><x-field name="minimum_score" label="Batas ketuntasan (KKM/KKTP)" type="number" step="0.01" min="0" max="1000" :value="$source?->minimum_score??75" required/></div>
                </div>
                <p class="text-muted">Nilai ditahan sampai guru memublikasikannya. Tinjauan tersedia setelah jadwal selesai dan nilai dipublikasikan.</p>
                <label class="form-check"><input name="allow_review" type="checkbox" class="form-check-input" value="1" @checked(old('allow_review',$source?->allow_review))>Izinkan siswa melihat kembali jawaban dan poin per soal.</label>
                <label class="form-check"><input name="show_explanation" type="checkbox" class="form-check-input" value="1" @checked(old('show_explanation',$source?->show_explanation))>Sertakan pembahasan pada tinjauan.</label>
            </div>
        </section>
        <div class="actions">
            <button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i>Simpan draf</button><a class="btn btn-light" href="{{ route('exams.index') }}">Batal</a>
        </div>
    </form>
    @endif
</x-layout>
