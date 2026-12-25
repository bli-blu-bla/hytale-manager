@props(['variant' => 'primary', 'size' => null, 'href' => null, 'icon' => null])
@php
    $classes = 'btn btn-' . $variant . ($size === 'sm' ? ' btn-sm' : '');
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" :size="$size === 'sm' ? 16 : 19" />@endif
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['type' => 'submit', 'class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" :size="$size === 'sm' ? 16 : 19" />@endif
        {{ $slot }}
    </button>
@endif
