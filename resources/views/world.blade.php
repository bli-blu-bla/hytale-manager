@extends('layouts.app')
@section('title', $world)

@section('content')
<p class="mb-6"><a class="link" href="/worlds">Alle Welten</a></p>

<form class="max-w-2xl space-y-6"
      x-data="{
          data: @js($form),
          saved: @js($form),
          get restart() { return $store.server.isUp && ['fall_damage', 'death', 'death_items', 'death_durability', 'day', 'night'].some((key) => this.data[key] !== this.saved[key]) },
      }"
      x-on:submit.prevent="$store.actions.send('/worlds/settings', { world: @js($world), ...data }, restart ? { message: 'Der Server startet dafür neu.' + ($store.server.players.length ? ' Wer online ist, wird getrennt.' : ''), label: 'Speichern und neu starten' } : null)">
    <div class="form-row">
        <label for="game_mode">Spielmodus</label>
        <div>
            <select id="game_mode" class="field w-full" x-model="data.game_mode" aria-describedby="mode-hint">
                <option value="Adventure">Abenteuer</option>
                <option value="Creative">Kreativ</option>
            </select>
            <p id="mode-hint" class="mt-1.5 text-dim">Gilt nur für Spieler, die neu dazukommen. Wer schon da war, behält seinen Modus.</p>
        </div>
    </div>
    <div class="form-row">
        <label for="death">Beim Tod verlieren Spieler</label>
        <select id="death" class="field w-full" x-model="data.death">
            <option value="Configured">einen Teil ihrer Ressourcen</option>
            <option value="None">keine Gegenstände</option>
            <option value="All">alle Gegenstände</option>
        </select>
    </div>
    @foreach (['death_items' => ['Ressourcenverlust beim Tod', "data.death === 'Configured'"], 'death_durability' => ['Haltbarkeitsverlust beim Tod', 'true']] as $key => [$label, $shown])
        <div class="form-row" x-show="{{ $shown }}">
            <label for="{{ $key }}">{{ $label }}</label>
            <div class="flex h-11 items-center gap-4">
                <input id="{{ $key }}" type="range" min="0" max="100" class="min-w-0 flex-1 accent-grass" x-model="data.{{ $key }}" :aria-valuetext="data.{{ $key }} + ' Prozent'">
                <output for="{{ $key }}" class="w-14 text-right tabular-nums" x-text="data.{{ $key }}.replace('.', ',') + ' %'"></output>
            </div>
        </div>
    @endforeach
    <fieldset class="form-row">
        <legend class="contents"><span class="md:pt-0.5">Regeln</span></legend>
        <div class="space-y-3">
            @foreach ([
                'pvp' => 'Spieler können einander verletzen',
                'fall_damage' => 'Stürze verursachen Schaden',
                'creatures' => 'Tiere und Monster erscheinen',
                'time_paused' => 'Tageszeit anhalten',
            ] as $key => $label)
                <label class="flex items-start gap-3"><input type="checkbox" class="checkbox mt-1" x-model="data.{{ $key }}">{{ $label }}</label>
            @endforeach
        </div>
    </fieldset>
    @foreach (['day' => ['Dauer des Tages', 29], 'night' => ['Dauer der Nacht', 19]] as $key => [$label, $usual])
        <div class="form-row">
            <label for="{{ $key }}">{{ $label }}</label>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <input id="{{ $key }}" type="number" min="1" max="1440" step="any" class="field w-28" x-model="data.{{ $key }}" placeholder="{{ $usual }}" aria-describedby="{{ $key }}-hint">
                <span id="{{ $key }}-hint" class="text-dim">Minuten, leer für die üblichen {{ $usual }}</span>
            </div>
        </div>
    @endforeach
    <button class="btn btn-primary" :disabled="$store.actions.locked" x-text="$store.actions.busy ? 'Speichert' : 'Speichern'">Speichern</button>
</form>

@if ($seed !== '')
    <p class="mt-10 text-dim">Startwert der Welt (Seed): <span class="select-all font-mono text-sm text-fg">{{ $seed }}</span></p>
@endif
@endsection
