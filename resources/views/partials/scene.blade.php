{{--
  A cut through the world: day while the server runs, dawn while it starts,
  night when it is off. Everyone online stands on the grass. The colours come
  from the classes on .scene (app.css), the players from server.js.
--}}
@php
    // Ground height per column, in blocks.
    $heights = [5,5,6,6,6,7,7,6,6,5,5,4,4,3,3,3,3,3,4,4,5,5,5,6,7,8,8,9,9,8,8,7,6,6,5,5,5,5,4,4,4,5,5,6,6,6,5,5,4,4,4,4,5,5,6,7,7,8,8,8,7,6,6,5];
    $rows = 20;
    $water = 4;
    $trees = [2, 21, 35, 45, 53];
@endphp
<svg class="scene-svg" viewBox="0 0 {{ count($heights) }} {{ $rows }}" preserveAspectRatio="xMidYMax slice" shape-rendering="crispEdges" aria-hidden="true">
    <g class="scene-stars">
        @foreach ([[22,8],[27,4],[33,2],[38,6],[44,3],[58,7],[61,2],[24,1]] as [$x, $y])<rect x="{{ $x }}" y="{{ $y }}" width=".25" height=".25" />@endforeach
    </g>
    <rect class="scene-sun" x="50" y="3" width="3" height="3" />
    <g class="scene-far">
        @foreach ($heights as $x => $h)<rect x="{{ $x }}" y="{{ $rows - 6 - intdiv($heights[($x * 3 + 17) % 64 >> 1] + $heights[($x + 40) % 64], 2) }}" width="1.02" height="20" />@endforeach
    </g>
    @foreach ($trees as $x)
        @php $ground = $rows - $heights[$x]; @endphp
        <rect class="scene-trunk" x="{{ $x }}" y="{{ $ground - 3 }}" width="1" height="3" />
        <path class="scene-leaf" d="M{{ $x - 1 }} {{ $ground - 5 }}h1v-1h1v1h1v2h-3z" />
    @endforeach
    @foreach ($heights as $x => $h)
        @if ($h < $water)<rect class="scene-water" x="{{ $x }}" y="{{ $rows - $water + .25 }}" width="1.02" height="{{ $water }}" />@endif
        <rect class="scene-stone" x="{{ $x }}" y="{{ $rows - $h }}" width="1.02" height="{{ $h }}" />
        <rect class="scene-dirt" x="{{ $x }}" y="{{ $rows - $h }}" width="1.02" height="{{ 2 + $x * 7 % 3 % 2 }}" />
        <rect class="{{ $h < $water ? 'scene-sand' : 'scene-grass' }}" x="{{ $x }}" y="{{ $rows - $h }}" width="1.02" height="1" />
        @if ($x * 5 % 7 === 0)<rect class="scene-ore" x="{{ $x }}" y="{{ $rows - 1 - $x % 2 }}" width="1" height="1" />@endif
    @endforeach
    <g x-html="$store.server.figures(@js($heights), {{ $rows }})"></g>
</svg>
