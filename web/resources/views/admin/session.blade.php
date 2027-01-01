<x-layout title="Atur sesi ujian" parent="Pengawasan" :parent-url="route('monitor.index')" :subtitle="$exam->title">
    <form method="post" action="{{ route('sessions.update',$exam) }}" class="row g-4">
        @csrf
        <input type="hidden" name="revision" value="{{ old('revision',$revision) }}">
        <div class="col-xl-8">
            <section class="sheet mb-4">
                <div class="sheet-heading"><h2>Waktu dan ruang</h2><span class="tag">{{ $exam->duration }} menit</span></div>
                <div class="sheet-body">
                    <p>Gunakan zona waktu {{ config('app.timezone') }}. Jendela pengerjaan harus mencakup seluruh durasi ujian.</p>
                    <div class="row g-3">
                        <div class="col-lg-6"><x-field name="starts_at" type="datetime-local" step="1" label="Mulai" :value="$exam->starts_at->format('Y-m-d\TH:i:s')" required/></div>
                        <div class="col-lg-6"><x-field name="ends_at" type="datetime-local" step="1" label="Berakhir" :value="$exam->ends_at->format('Y-m-d\TH:i:s')" required/></div>
                        <div class="col-12"><x-field name="room_id" label="Ruang ujian" :options="$rooms" :value="$exam->exam_room_id" required/></div>
                    </div>
                </div>
            </section>
            <section class="sheet">
                <div class="sheet-heading"><h2>Penugasan pengawas</h2></div>
                <div class="sheet-body">
                    <fieldset>
                        <legend class="fs-6 mb-3">Pilih 1 hingga 20 pengawas aktif</legend>
                        <div class="row gy-2">
                            @forelse($proctors as $person)
                            <div class="col-md-6">
                                <label class="d-flex gap-2 align-items-start p-2">
                                    <input class="form-check-input flex-shrink-0" type="checkbox" name="proctors[]" value="{{ $person->id }}"
                                        @checked(in_array($person->id,(array)old('proctors',$selected)))>
                                    <span>{{ $person->name }}<small class="d-block text-muted">{{ $person->proctor_code ?: $person->username }}</small></span>
                                </label>
                            </div>
                            @empty
                            <p class="text-muted">Belum ada akun pengawas aktif. Periksa daftar pengguna.</p>
                            @endforelse
                        </div>
                        @error('proctors')<div class="text-danger">{{ $message }}</div>@enderror
                    </fieldset>
                    @if($exam->token_hash)
                    <p class="alert alert-warning mt-3 mb-0">Jika daftar pengawas berubah, token lama akan dicabut. Pengawas yang ditugaskan perlu membuat token baru sebelum ujian.</p>
                    @endif
                </div>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="sheet">
                <div class="sheet-heading"><h2>Konfirmasi perubahan</h2></div>
                <div class="sheet-body">
                    <strong>{{ $session->subject }} · {{ $session->classroom }}</strong>
                    <p class="text-muted">{{ $teacher }} · {{ $session->total }} peserta</p>
                    <p>Perubahan hanya berlaku sebelum sesi dibuka. Soal, peserta, durasi dan kebijakan ujian tetap sama. Beri tahu semua pihak dan minta peserta yang sudah memeriksa perangkat mengulang verifikasi.</p>
                    <x-field name="reason" type="textarea" label="Alasan perubahan" rows="3" minlength="5" maxlength="500" required/>
                    @if($errors->has('share') || old('share'))
                    <label class="d-flex gap-2 mt-3"><input type="checkbox" class="form-check-input flex-shrink-0" name="share" value="1">
                        <span>Saya sudah memeriksa jadwal yang beririsan dan menyetujui penggunaan bersama.</span></label>
                    @endif
                    <label class="d-flex gap-2 my-3"><input type="checkbox" class="form-check-input flex-shrink-0" name="confirm" value="1" required>
                        <span>Waktu, ruang dan pengawas sudah dikonfirmasi.</span></label>
                    <div class="actions"><button class="btn btn-primary" type="submit" @disabled($proctors->isEmpty() || $rooms->isEmpty())>Simpan perubahan</button>
                        <a href="{{ route('monitor.index') }}" class="btn btn-light">Batal</a></div>
                </div>
            </section>
        </div>
    </form>
</x-layout>
