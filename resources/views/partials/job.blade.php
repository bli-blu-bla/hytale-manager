{{-- Update, backup … in the background; the same on every page. --}}
<section class="job" x-show="$store.server.working || $store.server.job?.state === 'failed'" x-cloak :class="$store.server.job?.state === 'failed' && 'job-failed'" role="status">
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="font-semibold" x-text="$store.server.job?.title + ($store.server.working ? '' : ' fehlgeschlagen')"></p>
            <p class="mt-0.5 break-words" x-text="$store.server.job?.message"></p>
            <template x-if="$store.server.signInCode">
                <div class="mt-5">
                    <p class="text-dim">Auf der Anmeldeseite muss derselbe Code stehen:</p>
                    <p class="code-tiles" role="img" :aria-label="$store.server.signInCode">
                        <template x-for="(char, i) in [...$store.server.signInCode]" :key="i"><span :class="char === '-' && 'code-dash'" x-text="char"></span></template>
                    </p>
                </div>
            </template>
            <a class="btn btn-primary mt-5" target="_blank" rel="noopener" x-show="$store.server.job?.link" :href="$store.server.job?.link"><x-ui.icon name="arrow-square-out" size="19" />Anmeldeseite öffnen</a>
        </div>
        <button type="button" class="icon-btn -mt-2 -mr-2" x-show="!$store.server.working" x-on:click="$store.server.dismiss()" aria-label="Meldung schließen"><x-ui.icon name="x" size="20" /></button>
    </div>
    <div class="job-bar" x-show="$store.server.working" :class="$store.server.job?.percent === null && 'job-bar-open'"><span :style="{ width: ($store.server.job?.percent ?? 30) + '%' }"></span></div>
</section>
