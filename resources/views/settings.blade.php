@extends('layouts.app')
@section('title', 'Einstellungen')

@section('content')
<form class="max-w-2xl space-y-6" x-data="{ data: @js(['name' => $name, 'motd' => $motd, 'password' => $password, 'max_players' => (string) $max_players, 'view_radius' => (string) $view_radius]) }"
      x-on:submit.prevent="$store.actions.send('/settings/save', data, $store.server.isUp ? { message: 'Der Server startet dafür neu.' + ($store.server.players.length ? ' Wer online ist, wird getrennt.' : ''), label: 'Speichern und neu starten' } : null)">
    <div class="form-row">
        <label for="name">Servername</label>
        <input id="name" class="field w-full" x-model="data.name" maxlength="100" required>
    </div>
    <div class="form-row">
        <label for="motd">Begrüßung</label>
        <div><input id="motd" class="field w-full" x-model="data.motd" maxlength="500" aria-describedby="motd-hint"><p id="motd-hint" class="mt-1.5 text-dim">Steht in der Serverliste unter dem Namen.</p></div>
    </div>
    <div class="form-row">
        <label for="password">Passwort zum Beitreten</label>
        <div><input id="password" class="field w-full" x-model="data.password" maxlength="100" autocomplete="off" aria-describedby="password-hint"><p id="password-hint" class="mt-1.5 text-dim">Leer lassen für keines.</p></div>
    </div>
    <div class="form-row">
        <label for="max_players">Spieler höchstens</label>
        <input id="max_players" type="number" min="1" max="1000" class="field w-28" x-model="data.max_players" required>
    </div>
    <div class="form-row">
        <label for="view_radius">Sichtweite in Chunks</label>
        <div><input id="view_radius" type="number" min="2" max="64" class="field w-28" x-model="data.view_radius" required aria-describedby="view-hint"><p id="view-hint" class="mt-1.5 text-dim">Braucht am meisten Arbeitsspeicher und Rechenzeit. Hytale rät zu höchstens 12.</p></div>
    </div>
    <button class="btn btn-primary" :disabled="$store.actions.locked" x-text="$store.actions.busy ? 'Speichert' : 'Speichern'">Speichern</button>
</form>
@endsection
