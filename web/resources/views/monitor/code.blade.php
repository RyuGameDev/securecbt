<x-layout :title="$purpose==='transfer'?'Kode pindah sesi':'Kode buka ujian'" :subtitle="$exam->title">
<section class="sheet sheet-body mx-auto text-center state-pane">
    <h2>Khusus untuk peserta {{ DB::table('exam_participants as p')->join('exam_attempts as a','a.exam_participant_id','=','p.id')->where('a.id',$attempt)->value('p.number') }}</h2>
    <p class="fs-1 fw-semibold font-monospace my-3">{{ $code }}</p>
    <p>Berlaku satu kali hingga pukul {{ $expires }}. Sampaikan langsung kepada peserta setelah memeriksa identitas. Kode sebelumnya telah dicabut.</p>
    @if($purpose==='transfer')<p>Di perangkat baru, buka jadwal ujian dan masukkan kode pindah. Sesi tetap terkunci sampai Anda menyetujui pembukaan.</p>@endif
    <a href="{{ route('monitor.attempt',[$exam,$attempt]) }}" class="btn btn-primary">Kembali ke peserta</a>
</section>
</x-layout>
