@extends('layouts.app')
@section('title', 'Mods')

@section('content')
@include('mods.tabs')

@unless ($configured)
    <p class="notice mb-6"><x-ui.icon name="warning-circle" /><span>Für Suche und Updates fehlt der API-Key: <code class="font-mono text-sm">CURSEFORGE_API_KEY</code> in der <code class="font-mono text-sm">.env</code> eintragen und das Dashboard neu starten.</span></p>
@endunless

@if ($pending)
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-lg bg-raised p-5">
        <p>Die Änderungen wirken erst nach einem Neustart des Servers.</p>
        <button type="button" class="btn btn-primary btn-small" :disabled="$store.server.locked" x-on:click="$store.server.act('restart').then(() => location.reload())">Neu starten</button>
    </div>
@endif

@php $updates = count(array_filter($mods, fn($mod) => $mod['update']['loadable'] ?? false)); @endphp
@if ($mods)
    <div class="mb-6 flex flex-wrap items-center gap-3">
        @if ($updates > 0)
            <button type="button" class="btn btn-primary" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/mods/update')">{{ $updates === 1 ? 'Update installieren' : "Alle $updates Updates installieren" }}</button>
        @endif
        <button type="button" class="btn btn-secondary" :disabled="$store.actions.locked || {{ $configured ? 'false' : 'true' }}" x-on:click="$store.actions.send('/mods/check')">Nach Updates suchen</button>
        @if ($checked_at)<p class="text-dim">Zuletzt am {{ date('d.m.Y \u\m H:i', $checked_at) }} Uhr</p>@endif
    </div>
@endif

<ul class="list">
    @forelse ($mods as $mod)
        <li>
            <div class="min-w-0 flex-1 basis-64">
                <p class="font-semibold">@if ($mod['url'])<a class="link" href="{{ $mod['url'] }}" target="_blank" rel="noopener">{{ $mod['name'] }}</a>@else{{ $mod['name'] }}@endif</p>
                <p class="break-words text-dim">
                    @if ($mod['mod'] === null) Von Hand hinzugefügt @if ($checked_at)und bei CurseForge nicht bekannt @endif
                    @else {{ $mod['version'] }}@endif
                </p>
                @if ($mod['start'] === null)
                    <p class="mt-1 text-dim">Noch nicht geladen, erst nach dem nächsten Start.</p>
                @elseif ($mod['start']['error'])
                    <p class="mt-1 flex items-start gap-2 break-words text-danger"><x-ui.icon name="warning-circle" size="20" class="mt-0.5" />{{ $mod['start']['error'] }}</p>
                @elseif ($mod['start']['warning'])
                    <p class="mt-1 break-words text-torch">{{ $mod['start']['warning'] }}</p>
                @endif
                @if ($mod['update'])
                    <p class="mt-1 break-words text-torch">Neu: {{ $mod['update']['version'] }}@if ($mod['update']['games']), für Hytale {{ $mod['update']['games'] }}@endif @unless ($mod['update']['fits'] ?? true)(noch keine für deine Serverversion)@endunless</p>
                @endif
            </div>
            @if ($mod['update'])
                @if ($mod['update']['loadable'])
                    <button type="button" class="btn btn-secondary btn-small" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/mods/update', { file: @js($mod['file']) })">Aktualisieren</button>
                @elseif ($mod['url'])
                    <a class="btn btn-secondary btn-small" href="{{ $mod['url'] }}" target="_blank" rel="noopener"><x-ui.icon name="arrow-square-out" size="18" />Bei CurseForge laden</a>
                @endif
            @endif
            @if ($mod['previous'])
                <button type="button" class="icon-btn" :disabled="$store.actions.locked" aria-label="Vorige Version von {{ $mod['name'] }} zurückholen" title="Vorige Version zurückholen"
                        x-on:click="$store.actions.send('/mods/revert', { file: @js($mod['file']) }, { message: @js("Zurück zu {$mod['previous']['file']}?"), label: 'Zurückholen' })"><x-ui.icon name="arrow-counter-clockwise" size="20" /></button>
            @endif
            <button type="button" class="icon-btn" :disabled="$store.actions.locked" aria-label="{{ $mod['name'] }} entfernen" title="Entfernen"
                    x-on:click="$store.actions.send('/mods/remove', { file: @js($mod['file']) }, { message: @js("{$mod['name']} entfernen? Was die Mod in den Welten angelegt hat, kann danach fehlen."), label: 'Entfernen', danger: true })"><x-ui.icon name="trash" size="20" /></button>
        </li>
    @empty
        <li class="block">
            <p>Noch keine Mods installiert.</p>
            <a href="/mods/search" class="btn btn-primary mt-4">Mods suchen</a>
        </li>
    @endforelse
</ul>
@endsection
