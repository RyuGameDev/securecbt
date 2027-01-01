<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
@page{margin:30pt 32pt 42pt}
body{font:9pt "DejaVu Sans",sans-serif;color:#162b40}
header{border-bottom:2pt solid {{ config('school.primary') }};padding-bottom:5pt;margin-bottom:8pt}
header img{float:left;margin:0 12pt 0 0}
h1,h2{font-size:14pt;margin:0 0 5pt}
h2{font-size:12pt}
p{margin:0 0 6pt}table{width:100%;border-collapse:collapse;margin:6pt 0}
tr{page-break-inside:avoid}thead{display:table-header-group}
th,td{padding:2.35pt 4pt;border:.5pt solid #b8c7d5;text-align:left;vertical-align:top;font-size:8pt;overflow-wrap:anywhere}
th{font-weight:bold;background:#e9f0f6;padding:3.8pt 4pt}
tr.even td{background:#f6f9fc}
td.number{text-align:right;white-space:nowrap}
.notes{white-space:pre-wrap;overflow-wrap:anywhere}
.signatures{margin:8pt 0 0;page-break-inside:avoid}
.signatures td{border:0;padding:0;text-align:center;color:#162b40;font-size:9pt}
.signatures .line{width:58%;border-top:.6pt solid #768da2;margin:35pt auto 0}
.muted{color:#455c6f;font-size:8pt}
footer{position:fixed;bottom:-21pt;color:#455c6f;font-size:8pt}
</style></head>
<body>
<footer>{{ config('school.name') }} · {{ config('app.name') }} · Dokumen internal · {{ now()->format('d/m/Y H:i T') }}</footer>
<header>@if($logo)<img src="{{ $logo }}" height="38" alt="">@endif<h1>{{ config('school.name') }}</h1>
<div class="muted">{{ config('school.address') }} @if(config('school.npsn')) · NPSN {{ config('school.npsn') }}@endif</div></header>
<h2>{{ $title }}</h2>
@foreach(array_chunk($summary, 5, true) as $group)
<p>@foreach($group as $label => $value){{ $label }} <strong>{{ is_float($value) ? number_format($value, 2, ',', '.') : ($value ?? '—') }}</strong>@unless($loop->last) &nbsp; · &nbsp; @endunless @endforeach</p>
@endforeach
<table><thead><tr>@foreach($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
<tbody>@forelse($rows as $row)
<tr @class(['even' => $loop->even])>
    @foreach($row as $field)
    <td @class(['number' => is_float($field) || is_int($field)])>{{ is_float($field) ? number_format($field, 2, ',', '.') : ($field ?? '—') }}</td>
    @endforeach
</tr>
@empty<tr><td colspan="{{ count($headers) }}">Tidak ada data untuk ditampilkan.</td></tr>@endforelse</tbody>
</table>
@if($notes)<p class="muted notes">{{ $notes }}</p>@endif
@if($signatures)
<table class="signatures"><tbody><tr>
    @foreach($signatures as $label)
    <td>{{ $label }}<div class="line"></div></td>
    @endforeach
</tr></tbody></table>
@endif
</body></html>
