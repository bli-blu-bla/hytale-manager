import Alpine from 'alpinejs'
import { postJson } from '../lib/http'

/**
 * Buttons of the server-rendered pages:
 *     x-on:click="$store.actions.send('/worlds/delete', { name }, { message: '…?', label: 'Löschen', danger: true })"
 * The answer is { message } (page reloads and shows it), { job: true } (the
 * job banner takes over) or an error.
 */
export default {
    busy: false,

    async send(url, data = {}, confirm = null) {
        if (this.busy || (confirm && !(await Alpine.store('confirm').ask(confirm)))) return
        this.busy = true
        try {
            const answer = await postJson(url, data)
            if (answer.job) {
                await Alpine.store('server').refresh()
                window.scrollTo({ top: 0 })
            } else {
                if (answer.message) Alpine.store('toasts').pushAfterReload(answer.message)
                location.reload()
                return
            }
        } catch (error) {
            Alpine.store('toasts').push(error.message, 'error')
        }
        this.busy = false
    },

    get locked() {
        return this.busy || Alpine.store('server').working
    },
}
