{{--
  Phosphor icon (https://phosphoricons.com), by its Phosphor name:
  <x-ui.icon name="house" weight="fill" size="24" />
  Only icons listed in scripts/icons.mjs are available - add there, then `npm run icons`.
--}}
@props(['name', 'weight' => 'regular', 'size' => 22])
<svg {{ $attributes->merge(['class' => 'shrink-0']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true">{!! \App\View\Icons::paths($name, $weight) !!}</svg>
