<x-layout title="Token masuk ujian" :subtitle="$exam->title">
<section class="sheet sheet-body state-pane text-center mx-auto"><p>Bagikan kepada peserta di ruang ujian. Token lama telah dicabut.</p>
<p class="fs-1 font-monospace">{{ $token }}</p>
<a href="{{ route('monitor.show',$exam) }}" class="btn btn-primary">Kembali ke pengawasan</a></section>
</x-layout>
