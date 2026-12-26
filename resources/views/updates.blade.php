@extends('layouts.app')
@section('title', 'Updates')

@section('content')
@if ($installable)
    @include('partials.setup')
@elseif (!$ready)
    <h2 class="section-title">Zuerst bei Hytale anmelden</h2>
    <p class="hint">Updates kommen über den offiziellen Hytale-Downloader. Er braucht einmalig die Anmeldung mit einem Hytale-Konto, dem das Spiel gehört.</p>
    <button type="button" class="btn btn-primary mt-6" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/updates/signin')">Anmelden</button>
@else
    {{-- Looks for a new version by itself, at most once an hour. Installing is always a click. --}}
    <section @if ($checked_at === null || $checked_at < time() - 3600) x-data x-init="if (!sessionStorage.getItem('update-check')) { sessionStorage.setItem('update-check', 1); $store.actions.send('/updates/check') }" @endif>
        @if ($latest !== null && $latest !== $installed)
            <p class="text-4xl font-extrabold tracking-tight">Version {{ $latest }} ist da</p>
            <p class="hint mt-2">Installiert ist {{ $installed ?? 'eine unbekannte Version' }}. Spieler brauchen danach dieselbe Version im Spiel.</p>
            <button type="button" class="btn btn-primary mt-6" :disabled="$store.actions.locked"
                    x-on:click="$store.actions.send('/updates/install', {}, { message: @js("Auf $latest aktualisieren? Der Server lädt im Hintergrund und ist nur für Backup und Neustart kurz weg.") + ($store.server.players.length ? ' Wer online ist, wird dabei getrennt.' : ''), label: 'Aktualisieren' })">
                <x-ui.icon name="cloud-arrow-down" size="19" />Aktualisieren
            </button>
            <p class="hint mt-6">Vorher werden die Welten gesichert. Startet die neue Version nicht, kommt die alte samt Welten von selbst zurück. Mods können nach einem Update ausfallen, bis es auch für sie eines gibt.</p>
        @else
            <p class="text-4xl font-extrabold tracking-tight">Version {{ $installed ?? 'unbekannt' }}</p>
            <p class="hint mt-2">@if ($latest === null) Es wurde noch nicht nach Updates gesucht. @else Das ist die neueste. Zuletzt geprüft am {{ date('d.m.Y \u\m H:i', $checked_at) }} Uhr. @endif</p>
        @endif
        <button type="button" class="btn btn-secondary mt-6" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/updates/check')">Nach Updates suchen</button>
    </section>
@endif

@if ($previous)
    <section class="mt-12">
        <h2 class="section-title">Zurück zu {{ $previous['version'] ?? 'zur vorigen Version' }}</h2>
        <p class="hint">Holt die Version von vor dem Update vom {{ date('d.m.Y', $previous['time']) }} zurück, mit den Welten und Einstellungen von damals. Der jetzige Stand wird vorher gesichert.</p>
        <button type="button" class="btn btn-secondary mt-4" :disabled="$store.actions.locked"
                x-on:click="$store.actions.send('/updates/rollback', {}, { message: @js('Alles, was seit dem ' . date('d.m.Y, H:i', $previous['time']) . ' gebaut wurde, ist danach nur noch im Backup. Trotzdem zurück?'), label: 'Zurückholen', danger: true })">
            <x-ui.icon name="arrow-counter-clockwise" size="19" />Alte Version zurückholen
        </button>
    </section>
@endif
@endsection
