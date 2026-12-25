/**
 * The single confirm dialog (partials/confirm.blade.php).
 *     if (await $store.confirm.ask({ message: 'Löschen?', label: 'Löschen', danger: true })) …
 */
export default {
    open: false,
    message: '',
    label: 'Bestätigen',
    danger: false,
    resolve: null,

    ask({ message, label = 'Bestätigen', danger = false }) {
        this.resolve?.(false)
        Object.assign(this, { message, label, danger, open: true })
        return new Promise((resolve) => (this.resolve = resolve))
    },

    answer(value) {
        this.open = false
        this.resolve?.(value)
        this.resolve = null
    },
}
