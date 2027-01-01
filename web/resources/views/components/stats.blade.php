@props(['items'])
<dl class="summary-strip sheet mb-4">
@foreach($items as $label=>$item)
    <div><dt><i class="bi bi-{{ $item[1] }}" aria-hidden="true"></i>{{ $label }}</dt><dd>{{ $item[0] }}</dd></div>
@endforeach
</dl>
