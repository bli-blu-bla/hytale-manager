import Alpine from 'alpinejs'
import { getJson, postJson } from '../lib/http'

const MAX_LINES = 3000
const LINE = /^\[(\d{4})\/(\d\d)\/(\d\d) (\d\d:\d\d:\d\d)\s+([A-Z]+)\]\s+\[([^\]]+)\]\s*(.*)$/s
const LEVELS = { WARN: 'warn', WARNING: 'warn', SEVERE: 'error', ERROR: 'error' }

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const clock = (date) => date.toLocaleTimeString('de-DE')

/**
 * Live output through long polling: each request waits on the server until
 * there is something new. Lines are plain DOM nodes, not Alpine state, so
 * thousands of them stay cheap.
 */
export default () => ({
    command: '',
    problemsOnly: false,
    following: true,
    message: '',
    cursor: null,
    level: 'info',
    history: [],
    position: 0,
    alive: true,

    init() {
        this.poll()
    },

    destroy() {
        this.alive = false
    },

    async poll() {
        while (this.alive) {
            if (document.visibilityState !== 'visible') {
                await new Promise((resolve) => document.addEventListener('visibilitychange', resolve, { once: true }))
                continue
            }
            try {
                const chunk = await getJson('/console/lines' + (this.cursor === null ? '' : `?since=${this.cursor}`))
                // procd was restarted and counts from the beginning again.
                if (this.cursor !== null && chunk.next < this.cursor) {
                    this.cursor = null
                    this.$refs.log.replaceChildren()
                    continue
                }
                this.cursor = chunk.next
                if (chunk.dropped && this.$refs.log.childElementCount) this.append([{ text: '… einige Zeilen fehlen …', time: null, stream: 'stdout' }])
                this.append(chunk.lines)
                this.message = this.$refs.log.childElementCount ? '' : 'Noch keine Ausgabe. Sie erscheint hier, sobald der Server startet.'
            } catch (error) {
                if (!this.$refs.log.childElementCount) this.message = error.message
                await sleep(3000)
            }
        }
    },

    append(lines) {
        if (!lines.length) return
        const log = this.$refs.log
        log.append(...lines.map((line) => this.element(line)))
        while (log.childElementCount > MAX_LINES) log.firstElementChild.remove()
        if (this.following) log.scrollTop = log.scrollHeight
    },

    element({ text, time, stream }) {
        const row = document.createElement('div')
        const add = (tag, className, content, parent) => {
            const node = document.createElement(tag)
            node.className = className
            node.textContent = content
            parent.append(node)
            return node
        }
        row.className = 'line'

        const match = LINE.exec(text)
        let when = time ? new Date(time) : null
        let source = ''
        if (stream === 'stdin') {
            row.dataset.level = 'input'
            text = `> ${text}`
        } else {
            if (match) {
                const [, year, month, day, at, level, logger, message] = match
                when = new Date(`${year}-${month}-${day}T${at}Z`)
                this.level = LEVELS[level] ?? 'info'
                source = logger
                text = message
            }
            // Lines without a prefix (stack traces) belong to the one before.
            row.dataset.level = this.level
        }

        add('time', '', when ? clock(when) : '', row)
        const body = add('span', '', '', row)
        if (source) add('span', 'source', `${source} `, body)
        add('span', 'text', text, body)
        return row
    },

    scrolled() {
        const log = this.$refs.log
        this.following = log.scrollHeight - log.scrollTop - log.clientHeight < 30
    },

    follow() {
        this.following = true
        this.$refs.log.scrollTop = this.$refs.log.scrollHeight
    },

    filterChanged() {
        this.$nextTick(() => this.follow())
    },

    async send() {
        const command = this.command.trim()
        if (!command) return
        this.command = ''
        if (this.history.at(-1) !== command) this.history.push(command)
        this.position = this.history.length
        this.follow()
        try {
            await postJson('/console/send', { command })
        } catch (error) {
            this.command = command
            Alpine.store('toasts').push(error.message, 'error')
        }
    },

    /** Arrow keys walk through the commands sent before. */
    recall(step) {
        this.position = Math.min(this.history.length, Math.max(0, this.position + step))
        this.command = this.history[this.position] ?? ''
    },
})
