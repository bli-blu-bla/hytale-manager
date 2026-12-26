@extends('layouts.app')
@section('title', 'Übersicht')

@section('content')
<section class="scene" :data-sky="$store.server.sky" data-sky="night">
    @include('partials.scene')
    <div class="relative p-6 md:p-8">
        <p class="scene-title" x-text="$store.server.label" role="status">&nbsp;</p>
        <p class="mt-1 text-lg" x-text="$store.server.detail">&nbsp;</p>
    </div>
</section>

<div class="mt-6">@include('partials.server-actions')</div>

<section class="mt-6" x-show="$store.server.installable && !$store.server.working" x-cloak>
    @include('partials.setup')
</section>

<div class="notice mt-6" x-show="$store.server.culprits.length" x-cloak>
    <x-ui.icon name="warning-circle" />
    <div class="min-w-0">
        <template x-for="culprit in $store.server.culprits" :key="culprit"><p class="break-words" x-text="culprit"></p></template>
        <p class="mt-2 text-fg">Entferne oder aktualisiere sie unter <a class="link" href="/mods">Mods</a>, dann startet der Server wieder.</p>
    </div>
</div>

<p class="notice mt-6" x-show="$store.server.staged" x-cloak>
    <x-ui.icon name="warning-circle" />
    <span>Das Update auf <span x-text="$store.server.staged"></span> ist heruntergeladen. Es wird beim nächsten Start installiert.</span>
</p>

<div class="mt-10 grid gap-10 md:grid-cols-[1fr_1.2fr]">
    <section>
        <h2 class="section-title">Server</h2>
        <dl class="facts">
            <div><dt>Version</dt><dd x-text="$store.server.version ?? 'unbekannt'"></dd></div>
            <div><dt>Arbeitsspeicher</dt><dd x-text="$store.server.memoryText"></dd></div>
            <div><dt>Prozessor</dt><dd x-text="$store.server.cpuText"></dd></div>
        </dl>
    </section>
    <section>
        <h2 class="section-title">Spieler <span class="font-normal text-dim" x-show="$store.server.isUp" x-text="$store.server.playersText"></span></h2>
        <ul class="space-y-2" x-show="$store.server.players.length">
            <template x-for="player in $store.server.players" :key="player">
                <li class="flex items-center gap-3"><span class="size-3" :style="{ background: $store.server.color(player) }"></span><span x-text="player"></span></li>
            </template>
        </ul>
        <p class="text-dim" x-show="!$store.server.players.length" x-text="$store.server.emptyText"></p>
    </section>
</div>
@endsection
