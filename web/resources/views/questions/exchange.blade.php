<x-layout title="Impor dan ekspor soal" parent="Bank soal" :parent-url="route('questions.index')">
<div class="row g-4">
<div class="col-xl-7">
    <form action="{{ route('questions.import') }}" method="post" enctype="multipart/form-data" class="sheet">@csrf
        <div class="sheet-heading"><h2>Impor sebagai draf</h2><a class="btn btn-sm btn-light" href="{{ route('questions.export',['template'=>1]) }}">Unduh templat XLSX</a></div>
        <div class="sheet-body">
            <div class="mb-3"><x-field name="assignment_id" label="Penugasan tujuan" :options="$assignments" required/></div>
            <div class="mb-3"><x-field name="topic" label="Materi bawaan" required/></div>
            <div class="mb-3"><x-field name="rubric" type="textarea" label="Rubrik untuk esai tanpa pedoman" rows="3"/></div>
            <div class="mb-3"><x-field name="file" label="Berkas soal" type="file" accept=".xlsx,.csv,.gift,.txt,.xml" help="Maksimal 2 MB dan 200 soal. Jika ada kesalahan, seluruh impor dibatalkan." required/></div>
            <button class="btn btn-primary" data-confirm="Tambahkan soal sebagai draf? Mengimpor berkas yang sama akan membuat salinan baru.">Impor draf</button>
        </div>
    </form>
</div>
<div class="col-xl-5">
    <section class="sheet sheet-body mb-4">
        <h2>Aturan berkas</h2>
        <p>Isi kolom jenis dengan single, multiple, boolean, matching, short, numeric, atau essay. Untuk pilihan ganda gunakan huruf A–J. Pisahkan beberapa kunci dengan koma.</p>
        <p>Untuk menjodohkan, tulis satu pasangan di setiap kolom pilihan dengan format <code>pernyataan =&gt; jawaban</code>. Untuk isian, pisahkan alternatif dengan <code>|</code>. Isi rubrik esai di kolom kunci.</p>
        <p class="mb-0">GIFT dan Moodle XML hanya mendukung sebagian format. Berkas tersemat, nilai pecahan khusus, dan umpan balik per opsi tidak dipindahkan. Periksa kembali seluruh draf.</p>
    </section>
    <section class="sheet sheet-body"><h2>Ekspor bank pribadi</h2>
        <p>Ekspor versi terbaru dari soal yang belum diarsipkan. Berkas berisi kunci dan rujukan gambar privat. Simpan di lokasi terbatas.</p>
        <a class="btn btn-light" href="{{ route('questions.export') }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Unduh XLSX</a>
    </section>
</div></div>
</x-layout>
