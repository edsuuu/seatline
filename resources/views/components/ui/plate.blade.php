@props(['label', 'detail' => '', 'small' => false])
<label @class(['plate', 'plate-small' => $small])>
    <input type="radio" {{ $attributes }}>
    <span class="plate-top">{{ $label }}</span>
    @if ($detail !== '') <span class="max-w-40 text-note">{{ $detail }}</span> @endif
</label>
