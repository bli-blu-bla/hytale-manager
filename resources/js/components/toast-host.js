import Alpine from 'alpinejs'

/** Seeds the toast store with the flash messages the server rendered. */
export default (messages = []) => ({
    init() {
        messages.forEach(({ type, message }) => Alpine.store('toasts').push(message, type))
        Alpine.store('toasts').restore()
    },
})
