{{-- No server in the folder yet. --}}
<h2 class="section-title">Neuen Server einrichten</h2>
<p class="hint">Du brauchst ein Hytale-Konto, dem das Spiel gehört. Du meldest dich zweimal an (für den Download und für den Server), den Rest macht das Dashboard. Geladen werden mehrere Gigabyte.</p>
<button type="button" class="btn btn-primary mt-6" :disabled="$store.actions.locked" x-on:click="$store.actions.send('/server/setup')">
    <x-ui.icon name="cloud-arrow-down" size="19" />Server installieren
</button>
