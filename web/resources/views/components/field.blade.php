@props(['name','label','value'=>null,'type'=>'text','help'=>null,'options'=>null,'empty'=>'Pilih…'])
@php($id=$attributes->get('id',str_replace(['[',']','.'],['_','','-'],$name)))
<label for="{{ $id }}" class="form-label">{{ $label }} @if($attributes->has('required'))<span aria-hidden="true" class="text-danger">*</span>@endif</label>
@if($options!==null)
<select name="{{ $name }}" id="{{ $id }}" {{ $attributes->except('id')->class(['form-select','is-invalid'=>$errors->has($name)]) }}>
    @if($empty!==false)<option value="">{{ $empty }}</option>@endif
    @foreach($options as $key=>$text)<option value="{{ $key }}" @selected((string)old($name,$value)===(string)$key)>{{ $text }}</option>@endforeach
</select>
@elseif($type==='textarea')
<textarea id="{{ $id }}" name="{{ $name }}" {{ $attributes->except('id')->class(['form-control','is-invalid'=>$errors->has($name)]) }}>{{ old($name,$value) }}</textarea>
@else
<input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @unless(in_array($type,['password','file'])) value="{{ old($name,$value) }}" @endunless {{ $attributes->except('id')->class(['form-control','is-invalid'=>$errors->has($name)]) }}>
@endif
@if($help)<div class="form-text">{{ $help }}</div>@endif
@error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
