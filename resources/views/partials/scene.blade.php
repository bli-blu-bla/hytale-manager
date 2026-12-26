{{--
  A cut through the world: day while the server runs, dawn while it starts,
  night when it is off. Everyone online stands on the grass. One unit is one
  block, details are halves and less. The colours come from the classes on
  .scene (app.css), the players from server.js.
--}}
@php
    // Ground height per column, in blocks.
    $heights = [5,5,6,6,6,7,7,6,6,5,5,4,4,3,3,3,3,3,4,4,5,5,5,6,7,8,8,9,9,8,8,7,6,6,5,5,5,5,4,4,4,5,5,6,6,6,5,5,4,4,4,4,5,5,6,7,7,8,8,8,7,6,6,5];
    $rows = 20;
    $water = 4;
    $trees = [2, 21, 35, 53];
    $tufts = [5, 9, 19, 20, 32, 39, 48, 50, 57, 61];
    $flowers = [8 => '#f5e3a0', 24 => '#f0b4c8', 42 => '#f5e3a0', 54 => '#bcd0f5'];
    // Top edge of the hills in the distance.
    $far = array_map(fn($x) => $rows - 6 - intdiv($heights[($x * 3 + 17) % 64 >> 1] + $heights[($x + 40) % 64], 2), array_keys($heights));
    // The highest one on the right gets snow.
    $peak = min(array_slice($far, 48, 14));
    // The overgrown ruin: blocks per column, of three quarters of a block each.
    $ruin = [5, 6, 4, 5, 2];
@endphp
<svg class="scene-svg" viewBox="0 0 {{ count($heights) }} {{ $rows }}" preserveAspectRatio="xMidYMax slice" shape-rendering="crispEdges" aria-hidden="true">
    <g class="scene-stars">
        @foreach ([[22,8],[27,4],[33,2],[38,6],[44,3],[58,7],[61,2],[24,1]] as [$x, $y])<rect x="{{ $x }}" y="{{ $y }}" width=".25" height=".25" />@endforeach
    </g>
    <g class="scene-sun">
        @foreach ([1, 2, 3, 3, 2, 1] as $i => $w)<rect x="{{ 51.5 - $w / 2 }}" y="{{ 3 + $i * .5 }}" width="{{ $w }}" height=".52" />@endforeach
    </g>
    <g class="scene-cloud">
        @foreach ([[25, 3], [40.5, 5.5]] as [$x, $y])
            <rect x="{{ $x + 1 }}" y="{{ $y }}" width="1.5" height=".52" /><rect x="{{ $x + .5 }}" y="{{ $y + .5 }}" width="3" height=".52" /><rect x="{{ $x }}" y="{{ $y + 1 }}" width="4.5" height=".5" />
        @endforeach
    </g>
    <g class="scene-far">
        @foreach ($far as $x => $y)<rect x="{{ $x }}" y="{{ $y }}" width="1.02" height="20" />@endforeach
    </g>
    <g class="scene-snow">
        @foreach (array_slice($far, 48, 14, true) as $x => $y)
            @if ($y === $peak)<rect x="{{ $x }}" y="{{ $y }}" width="1.02" height=".4" /><rect x="{{ $x }}" y="{{ $y + .4 }}" width=".5" height="{{ $x % 2 ? .3 : .15 }}" />@endif
        @endforeach
    </g>
    @foreach ($trees as $x)
        @php $ground = $rows - $heights[$x]; @endphp
        <path class="scene-trunk" d="M{{ $x }} {{ $ground - 3.5 }}h1v3.15h.25v.85h-1.5v-.85h.25z" />
        <rect class="scene-shade" x="{{ $x + .6 }}" y="{{ $ground - 3.5 }}" width=".4" height="3.5" />
        @foreach ([3, 5, 7, 8, 8, 6] as $row => $cells)
            @for ($c = 0; $c < $cells; $c++)
                <rect class="scene-leaf{{ ($row < 2 && $c < $cells * .65) || ($row === 2 && $c < 2) ? '-light' : ($row > 3 || $c === $cells - 1 ? '-dark' : '') }}"
                      x="{{ $x + .5 - $cells / 4 + $c / 2 }}" y="{{ $ground - 4.9 + $row / 2 }}" width=".52" height=".52" />
            @endfor
        @endforeach
    @endforeach
    {{-- Behind the ground, which covers whatever reaches into it. --}}
    @foreach ($ruin as $c => $blocks)
        @for ($k = -1; $k < $blocks; $k++)
            <rect class="scene-ruin{{ ($c + $k) % 3 ? '' : '-dark' }}" x="{{ 43 + $c * .75 }}" y="{{ 14 - ($k + 1) * .75 }}" width=".77" height=".77" />
            <rect class="scene-ruin-light" x="{{ 43 + $c * .75 }}" y="{{ 14 - ($k + 1) * .75 }}" width=".77" height=".12" />
        @endfor
    @endforeach
    <rect class="scene-window" x="44.35" y="11.75" width=".5" height="1" />
    @foreach ([[43, 10.25, 6], [43.75, 9.5, 3], [45.25, 10.25, 4]] as [$x, $y, $length])
        @for ($k = 0; $k < $length; $k++)<rect class="scene-leaf{{ $k % 3 ? '' : '-light' }}" x="{{ $x + $k * 7 % 3 * .12 }}" y="{{ $y + $k * .36 }}" width=".36" height=".38" />@endfor
    @endforeach
    @foreach ($heights as $x => $h)
        @if ($h < $water)
            <rect class="scene-water" x="{{ $x }}" y="{{ $rows - $water + .25 }}" width="1.02" height="{{ $water }}" />
            <rect class="scene-glint" x="{{ $x }}" y="{{ $rows - $water + .25 }}" width="1.02" height=".18" />
        @endif
        <rect class="scene-stone" x="{{ $x }}" y="{{ $rows - $h }}" width="1.02" height="{{ $h }}" />
        @foreach ([0, .5] as $half)
            @php $i = $x * 2 + (int) ($half * 2); @endphp
            <rect class="scene-dirt" x="{{ $x + $half }}" y="{{ $rows - $h }}" width=".52" height="{{ intdiv($i, 2) % 3 === 1 ? 2.5 : 2 }}" />
            @if ($h < $water)
                <rect class="scene-sand" x="{{ $x + $half }}" y="{{ $rows - $h }}" width=".52" height="1" />
            @else
                <rect class="scene-grass" x="{{ $x + $half }}" y="{{ $rows - $h }}" width=".52" height="{{ .88 + ($i * 7 + 3) % 11 % 4 * .12 }}" />
                <rect class="scene-grass-light" x="{{ $x + $half }}" y="{{ $rows - $h }}" width=".52" height=".15" />
            @endif
        @endforeach
        @if ($x * 5 % 7 === 0)
            <rect class="scene-ore" x="{{ $x }}" y="{{ $rows - 1 - $x % 2 }}" width="1" height="1" />
            <rect class="scene-ore-light" x="{{ $x }}" y="{{ $rows - 1 - $x % 2 }}" width=".5" height=".5" />
        @endif
    @endforeach
    <g class="scene-grass-light">
        @foreach ($tufts as $x)
            @foreach ([[.15, .27], [.39, .45], [.63, .24]] as [$dx, $tall])<rect x="{{ $x + $dx }}" y="{{ $rows - $heights[$x] - $tall }}" width=".16" height="{{ $tall }}" />@endforeach
        @endforeach
    </g>
    <g class="scene-flowers">
        @foreach ($flowers as $x => $color)
            <rect class="scene-leaf" x="{{ $x + .45 }}" y="{{ $rows - $heights[$x] - .3 }}" width=".12" height=".3" />
            <rect x="{{ $x + .36 }}" y="{{ $rows - $heights[$x] - .55 }}" width=".3" height=".27" fill="{{ $color }}" />
        @endforeach
    </g>
    <g x-html="$store.server.figures(@js($heights), {{ $rows }})"></g>
</svg>
