@extends('layouts.app')
@section('title', 'Whitelist')

@section('content')
<div class="mb-8 flex flex-wrap items-center justify-between gap-4">
    <div>
        <p class="text-lg font-semibold">{{ $enabled ? 'Die Whitelist ist an' : 'Die Whitelist ist aus' }}</p>
        <p class="text-dim">{{ $enabled ? 'Nur wer hier steht, kann beitreten.' : 'Jeder kann beitreten, der die Adresse und das Passwort kennt.' }}</p>
    </div>
    <button type="button" class="btn btn-secondary" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/players/{{ $enabled ? 'disable' : 'enable' }}')">{{ $enabled ? 'Ausschalten' : 'Einschalten' }}</button>
</div>

<form class="flex max-w-lg gap-3" x-data="{ name: '' }" x-on:submit.prevent="$store.actions.send('/players/add', { name: name.trim() })">
    <input type="text" class="field flex-1" x-model="name" placeholder="Spielername" aria-label="Spielername" autocomplete="off" autocapitalize="off" spellcheck="false" required :disabled="$store.server.state !== 'running'">
    <button class="btn btn-primary" :disabled="$store.actions.locked || $store.server.state !== 'running'"><x-ui.icon name="plus" size="19" />Hinzufügen</button>
</form>
<p class="hint mt-2" x-show="$store.server.state && $store.server.state !== 'running'" x-cloak>Ändern geht nur, während der Server läuft. Er schlägt die Namen bei Hytale nach.</p>

<ul class="list mt-8">
    @forelse ($players as $player)
        <li>
            <div class="min-w-0 flex-1">
                <p class="font-medium">{{ $player['name'] ?? 'Unbekannter Name' }}@if ($player['admin']) <span class="font-normal text-dim">(Admin)</span>@endif</p>
                @if ($player['name'] === null)<p class="truncate font-mono text-sm text-dim">{{ $player['uuid'] }}</p>@endif
            </div>
            <button type="button" class="btn btn-secondary btn-small" :disabled="$store.actions.locked || $store.server.state !== 'running'"
                    x-on:click="$store.actions.send('/players/remove', { uuid: @js($player['uuid']) }, { message: @js(($player['name'] ?? $player['uuid']) . ' von der Whitelist entfernen?'), label: 'Entfernen', danger: true })">Entfernen</button>
        </li>
    @empty
        <li class="text-dim">Noch niemand auf der Whitelist.</li>
    @endforelse
</ul>
@endsection
