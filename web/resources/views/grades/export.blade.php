<div class="actions">
    @foreach(['xlsx'=>'Excel','csv'=>'CSV','pdf'=>'PDF'] as $format=>$label)
    <a class="btn btn-light btn-sm" href="{{ route('grades.export',['format'=>$format]+$filters) }}"><i class="bi bi-file-earmark-{{ ['xlsx'=>'excel','csv'=>'spreadsheet','pdf'=>'pdf'][$format] }}" aria-hidden="true"></i>{{ $label }}</a>
    @endforeach
</div>
