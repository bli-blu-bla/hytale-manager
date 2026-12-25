let nextId = 1

/** $store.toasts.push('Gespeichert.', 'success' | 'error' | 'info') */
export default {
    items: [],

    push(message, type = 'success', duration = 4500) {
        const toast = { id: nextId++, message, type, visible: true }
        this.items.push(toast)
        setTimeout(() => this.dismiss(toast.id), type === 'error' ? duration * 1.6 : duration)
    },

    /** Shows the message on the next page load (e.g. right before location.reload()). */
    pushAfterReload(message, type = 'success') {
        try {
            sessionStorage.setItem('toast', JSON.stringify({ message, type }))
        } catch {}
    },

    /** Picks up a message left by pushAfterReload(). */
    restore() {
        try {
            const saved = JSON.parse(sessionStorage.getItem('toast') ?? 'null')
            sessionStorage.removeItem('toast')
            if (saved) this.push(saved.message, saved.type)
        } catch {}
    },

    dismiss(id) {
        const toast = this.items.find((t) => t.id === id)
        if (!toast) return
        toast.visible = false
        setTimeout(() => (this.items = this.items.filter((t) => t.id !== id)), 300)
    },
}
