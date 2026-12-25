<div class="flex flex-wrap gap-3">
    <button type="button" class="btn btn-primary" x-show="$store.server.canStart" x-cloak :disabled="$store.server.busy" x-on:click="$store.server.act('start')">
        <x-ui.icon name="play" size="19" />Starten
    </button>
    <button type="button" class="btn btn-secondary" x-show="$store.server.isUp" x-cloak :disabled="$store.server.busy || $store.server.state === 'stopping'" x-on:click="$store.server.act('restart')">
        <x-ui.icon name="arrows-clockwise" size="19" />Neu starten
    </button>
    <button type="button" class="btn btn-secondary" x-show="$store.server.isUp" x-cloak :disabled="$store.server.busy || $store.server.state === 'stopping'" x-on:click="$store.server.act('stop')">
        <x-ui.icon name="stop" size="19" />Stoppen
    </button>
</div>
