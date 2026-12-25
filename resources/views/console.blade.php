@extends('layouts.app')
@section('title', 'Konsole')

@section('content')
<div class="console" x-data="serverConsole">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <p><span class="font-semibold" x-text="$store.server.label"></span> <span class="text-dim" x-text="$store.server.detail"></span></p>
        <label class="flex cursor-pointer items-center gap-2"><input type="checkbox" class="checkbox" x-model="problemsOnly" x-on:change="filterChanged"> Nur Warnungen und Fehler</label>
    </div>

    <div class="relative min-h-0 flex-1">
        <div class="console-log" x-ref="log" x-on:scroll.passive="scrolled" :class="problemsOnly && 'problems-only'" tabindex="0" role="log" aria-label="Ausgabe des Servers"></div>
        <p class="console-empty" x-show="message" x-text="message" x-cloak></p>
        <button type="button" class="btn btn-secondary absolute right-5 bottom-4 shadow-xl" x-show="!following" x-cloak x-on:click="follow">
            <x-ui.icon name="arrow-down" size="19" />Zum Ende
        </button>
    </div>

    <form class="mt-3 flex gap-3" x-on:submit.prevent="send">
        <input type="text" class="field flex-1 font-mono" x-model="command" x-on:keydown.up.prevent="recall(-1)" x-on:keydown.down.prevent="recall(1)"
               :disabled="!$store.server.isUp" :placeholder="$store.server.isUp ? 'Befehl, z. B. help' : 'Der Server ist aus'"
               aria-label="Befehl" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="4096">
        <button class="btn btn-primary" :disabled="!$store.server.isUp || !command.trim()">Senden</button>
    </form>
</div>
@endsection
