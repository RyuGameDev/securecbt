@if ($errors->any())
    <div class="alert alert-danger" role="alert"><strong>Periksa kembali isian Anda.</strong>
    <ul class="mb-0 mt-1 ps-3">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
@foreach(['success'=>'success','notice'=>'info','warning'=>'warning'] as $key=>$color)
    @if(session($key))<div class="alert alert-{{ $color }}" role="status">{{ session($key) }}</div>@endif
@endforeach
