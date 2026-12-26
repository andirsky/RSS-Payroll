@props(['label', 'name' => null, 'value' => null, 'type' => 'text', 'help' => null, 'kelas' => '', 'opsi' => null, 'rp' => false, 'pilih' => null])
@php
    $v = $name && $type !== 'password' ? old($name, $value) : $value;
    if ($v instanceof DateTimeInterface) { $v = $v->format('Y-m-d'); }
    $e = $name ? $errors->first($name) : '';
@endphp
<label class="isian {{ $kelas }}">{{ $label }}
    @if ($opsi !== null)
        <select name="{{ $name }}" {{ $attributes->class(['salah' => $e]) }}>@if ($pilih)<option value="">{{ $pilih }}</option>@endif @foreach ($opsi as $k => $t)<option value="{{ $k }}" @selected((string) $k === (string) $v)>{{ $t }}</option>@endforeach</select>
    @elseif ($type === 'textarea')
        <textarea name="{{ $name }}" {{ $attributes->class(['salah' => $e]) }}>{{ $v }}</textarea>
    @else
        <input type="{{ $type }}" name="{{ $name }}" @if ($type !== 'file') value="{{ $v }}" @endif {{ $attributes->merge(["autocomplete" => "off"])->class(['salah' => $e, 'rp' => $rp]) }}>
    @endif
    @if ($e)<small class="e">{{ $e }}</small>@elseif ($help)<small>{{ $help }}</small>@endif
</label>
