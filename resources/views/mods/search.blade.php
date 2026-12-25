@extends('layouts.app')
@section('title', 'Mods')

@section('content')
@include('mods.tabs')

<form action="/mods/search" class="mb-8 flex max-w-xl gap-3">
    <input type="search" name="q" value="{{ $text }}" class="field flex-1" placeholder="Bei CurseForge suchen" aria-label="Mods suchen" autofocus>
    <button class="btn btn-primary"><x-ui.icon name="magnifying-glass" size="19" />Suchen</button>
</form>

@if ($error)
    <p class="notice"><x-ui.icon name="warning-circle" /><span>{{ $error }}</span></p>
@else
    @if ($text === '' && $page === 1)<h2 class="section-title">Am beliebtesten</h2>@endif
    <ul class="list">
        @forelse ($mods as $mod)
            <li class="!flex-nowrap max-md:!flex-wrap">
                @if ($mod['logo'])<img src="{{ $mod['logo'] }}" alt="" width="56" height="56" loading="lazy" referrerpolicy="no-referrer" class="size-14 rounded object-cover">@else<span class="size-14 shrink-0 rounded bg-raised"></span>@endif
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">@if ($mod['url'])<a class="link" href="{{ $mod['url'] }}" target="_blank" rel="noopener">{{ $mod['name'] }}</a>@else{{ $mod['name'] }}@endif @if ($mod['author'])<span class="font-normal text-dim">von {{ $mod['author'] }}</span>@endif</p>
                    <p class="line-clamp-2">{{ $mod['summary'] }}</p>
                    <p class="text-dim">{{ number_format($mod['downloads'], 0, ',', '.') }} Downloads{{ $mod['games'] ? ", für Hytale {$mod['games']}" : '' }}</p>
                    @if ($mod['loadable'] && !$mod['fits'])<p class="text-torch">Noch keine Datei für deine Serverversion {{ $version }}, kann Probleme machen.</p>@endif
                </div>
                @if ($mod['installed'])
                    <p class="shrink-0 text-grass">Installiert</p>
                @elseif ($mod['loadable'])
                    <button type="button" class="btn btn-secondary btn-small shrink-0" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/mods/install', { mod: '{{ $mod['id'] }}' })">Installieren</button>
                @elseif ($mod['url'])
                    <a class="btn btn-secondary btn-small shrink-0" href="{{ $mod['url'] }}" target="_blank" rel="noopener" title="Diese Mod erlaubt keinen Download über andere Programme"><x-ui.icon name="arrow-square-out" size="18" />Bei CurseForge laden</a>
                @endif
            </li>
        @empty
            <li class="text-dim">Nichts gefunden. Versuche einen kürzeren oder englischen Begriff.</li>
        @endforelse
    </ul>
    @if ($pages > 1)
        <nav class="mt-8 flex items-center gap-4" aria-label="Seiten">
            @if ($page > 1)<a class="btn btn-secondary" href="/mods/search?{{ http_build_query(['q' => $text, 'page' => $page - 1]) }}">Zurück</a>@endif
            <span class="text-dim">Seite {{ $page }} von {{ $pages }}</span>
            @if ($page < $pages)<a class="btn btn-secondary" href="/mods/search?{{ http_build_query(['q' => $text, 'page' => $page + 1]) }}">Weiter</a>@endif
        </nav>
    @endif
@endif
@endsection
