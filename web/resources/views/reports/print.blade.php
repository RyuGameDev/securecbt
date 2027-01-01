<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
@page{margin:30pt 32pt 42pt}
body{font:9pt "DejaVu Sans",sans-serif;color:#162b40}
header{border-bottom:2pt solid {{ config('school.primary') }};padding-bottom:7pt;margin-bottom:12pt}
header img{float:left;margin:0 12pt 0 0}
h1,h2{font-size:14pt;margin:0 0 5pt}
h2{font-size:12pt}
p{margin:0 0 9pt}table{width:100%;border-collapse:collapse;margin:10pt 0}
tr{page-break-inside:avoid}thead{display:table-header-group}
th,td{padding:5pt;border:.5pt solid #b8c7d5;text-align:left;vertical-align:top;font-size:8pt;overflow-wrap:anywhere}
th{font-weight:bold;background:#edf2f7}
.muted{color:#455c6f;font-size:8pt}
footer{position:fixed;bottom:-21pt;color:#455c6f;font-size:8pt}
</style></head>
<body>
<footer>{{ config('school.name') }} · {{ config('app.name') }} · Dokumen internal · {{ now()->format('d/m/Y H:i') }}</footer>
<header>@if($logo)<img src="{{ $logo }}" height="38" alt="">@endif<h1>{{ config('school.name') }}</h1>
<div class="muted">{{ config('school.address') }} @if(config('school.npsn')) · NPSN {{ config('school.npsn') }}@endif</div></header>
<h2>{{ $title }}</h2>
@if($summary)<p>@foreach($summary as $label=>$value){{ $label }} <strong>{{ $value??'—' }}</strong>@unless($loop->last) &nbsp; · &nbsp; @endunless @endforeach</p>@endif
<table><thead><tr>@foreach($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
<tbody>@forelse($rows as $row)<tr>@foreach($row as $field)<td>{{ $field??'—' }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($headers) }}">Tidak ada data untuk ditampilkan.</td></tr>@endforelse</tbody>
</table>
@if($notes)<p class="muted" style="white-space:pre-wrap">{{ $notes }}</p>@endif
</body></html>
