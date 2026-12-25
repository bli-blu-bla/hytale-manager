{{-- Flash messages of this request become toasts; JS adds more via $store.toasts.push(). --}}
<div x-data="toastHost(@js(flash()->messages()))" class="pointer-events-none fixed inset-x-4 bottom-5 z-50 flex flex-col items-center gap-2" aria-live="polite">
    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <button type="button" x-show="toast.visible" x-transition.opacity.duration.200ms x-on:click="$store.toasts.dismiss(toast.id)"
                class="toast" :class="toast.type === 'error' && 'toast-error'" x-text="toast.message"></button>
    </template>
</div>
