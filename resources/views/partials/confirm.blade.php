{{-- The one confirm dialog, opened by $store.confirm.ask(). --}}
<div x-cloak x-show="$store.confirm.open" x-on:keydown.escape.window="$store.confirm.answer(false)"
     class="fixed inset-0 z-40 grid place-items-center p-5" role="alertdialog" aria-modal="true" aria-describedby="confirm-message">
    <div class="absolute inset-0 bg-deep/75" x-on:click="$store.confirm.answer(false)"></div>
    <div x-trap.noscroll="$store.confirm.open" class="relative w-full max-w-md rounded-lg bg-raised p-6 shadow-2xl">
        <p id="confirm-message" class="mb-6 leading-relaxed" x-text="$store.confirm.message"></p>
        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" class="btn btn-secondary" x-on:click="$store.confirm.answer(false)">Abbrechen</button>
            <button type="button" class="btn" :class="$store.confirm.danger ? 'btn-danger' : 'btn-primary'"
                    x-on:click="$store.confirm.answer(true)" x-text="$store.confirm.label"></button>
        </div>
    </div>
</div>
