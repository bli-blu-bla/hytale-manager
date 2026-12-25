@extends('layouts.app')
@section('title', 'Welten')

@section('content')
<section>
    <ul class="list">
        @forelse ($worlds as $world)
            <li>
                <div class="min-w-0 flex-1 basis-56">
                    <p class="truncate text-lg font-semibold">{{ $world['name'] }}</p>
                    <p class="text-dim">{{ \App\Helper\Files::readable($world['size']) }}@if ($world['default']), hier starten neue Spieler @endif</p>
                </div>
                <a class="btn btn-secondary btn-small" href="/worlds/settings?world={{ urlencode($world['name']) }}">Einstellungen</a>
                @unless ($world['default'])
                    <button type="button" class="btn btn-secondary btn-small" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/worlds/default', { name: @js($world['name']) })">Zur Startwelt machen</button>
                    <button type="button" class="btn btn-secondary btn-small" :disabled="$store.actions.locked"
                            x-on:click="$store.actions.send('/worlds/delete', { name: @js($world['name']) }, { message: @js("Welt „{$world['name']}“ löschen? Vorher wird ein Backup angelegt."), label: 'Löschen', danger: true })">Löschen</button>
                @endunless
            </li>
        @empty
            <li class="text-dim">Noch keine Welten. Der Server legt beim ersten Start eine an.</li>
        @endforelse
    </ul>
    <form class="mt-6 flex max-w-lg gap-3" x-data="{ name: '' }" x-on:submit.prevent="$store.actions.send('/worlds/create', { name })">
        <input type="text" class="field flex-1" x-model="name" placeholder="Name der neuen Welt" aria-label="Name der neuen Welt" pattern="[A-Za-z0-9_\-]{1,40}" title="Buchstaben, Ziffern, - und _" required :disabled="$store.server.state !== 'running'">
        <button class="btn btn-secondary" :disabled="$store.actions.locked || $store.server.state !== 'running'"><x-ui.icon name="plus" size="19" />Anlegen</button>
    </form>
    <p class="hint mt-2" x-show="$store.server.state && $store.server.state !== 'running'" x-cloak>Neue Welten lassen sich nur anlegen, während der Server läuft.</p>
</section>

<section class="mt-12">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-semibold">Backups</h2>
        <button type="button" class="btn btn-primary btn-small" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/worlds/backup')">Backup anlegen</button>
    </div>
    <ul class="list">
        @forelse ($backups as $backup)
            <li>
                <div class="min-w-0 flex-1">
                    <p class="font-medium tabular-nums">{{ date('d.m.Y, H:i', $backup['time']) }}</p>
                    <p class="text-dim">{{ $backup['label'] }}, {{ \App\Helper\Files::readable($backup['size']) }}</p>
                </div>
                <button type="button" class="btn btn-secondary btn-small" :disabled="$store.actions.locked"
                        x-on:click="$store.actions.send('/worlds/restore', { id: @js($backup['id']) }, { message: @js('Alle Welten und Spielerdaten auf den Stand vom ' . date('d.m.Y, H:i', $backup['time']) . ' zurücksetzen? Der jetzige Stand wird vorher gesichert, der Server startet dabei neu.'), label: 'Wiederherstellen', danger: true })">Wiederherstellen</button>
                <button type="button" class="icon-btn" :disabled="$store.actions.locked" aria-label="Backup löschen" title="Backup löschen"
                        x-on:click="$store.actions.send('/worlds/delete-backup', { id: @js($backup['id']) }, { message: @js('Backup vom ' . date('d.m.Y, H:i', $backup['time']) . ' endgültig löschen?'), label: 'Löschen', danger: true })"><x-ui.icon name="trash" size="20" /></button>
            </li>
        @empty
            <li class="text-dim">Noch keine Backups.</li>
        @endforelse
    </ul>
    <p class="hint mt-6">Ein Backup enthält alle Welten, Spielerdaten und Einstellungen, aber keine Mods. Es liegt im Serverordner unter <code class="font-mono text-sm">backups</code>, also auf derselben Festplatte.</p>
</section>
@endsection
