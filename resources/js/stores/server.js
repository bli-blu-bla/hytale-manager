import Alpine from 'alpinejs'
import { getJson, postJson } from '../lib/http'

const POLL_EVERY = 3000
const UP = ['running', 'starting', 'stopping']
const LABELS = {
    running: 'Läuft',
    starting: 'Startet',
    stopping: 'Stoppt',
    stopped: 'Aus',
    crashed: 'Abgestürzt',
    failed: 'Abgestürzt',
    external: 'Läuft woanders',
    unavailable: 'Nicht erreichbar',
}
const PLAYER_COLORS = ['#f3c26b', '#ff9b87', '#d7b4f3', '#9fe0e6', '#f6f1df', '#f2a0c4']
const HAIR_COLORS = ['#7a4a2e', '#3a4468', '#e8d28c', '#a4492f', '#2f2a2c']

/** A number that stays the same for a name. */
const hashOf = (name) => [...name].reduce((hash, char) => (hash * 31 + char.codePointAt(0)) >>> 0, 0)

/** State of the Hytale server on every page: polled, plus start/stop/restart. */
export default {
    state: null,
    name: '',
    error: null,
    /** No server yet: the dashboard can install one */
    installable: false,
    version: null,
    staged: null,
    uptime: null,
    memory: null,
    cpu: null,
    exit: null,
    /** Mods that kept the server from starting, with the reason */
    culprits: [],
    players: [],
    max_players: null,
    /** Power saving: when it will stop the empty server (unix time), or { time, minutes } of when it did */
    idle_stop_at: null,
    idle_stopped: null,
    /** Off, but a join starts it */
    wakes: false,
    /** Update, backup … in the background: title, state, message, percent, link */
    job: null,
    /** Action under way, until its request answers. */
    busy: null,

    watch() {
        this.refresh()
        setInterval(() => document.visibilityState === 'visible' && this.refresh(), POLL_EVERY)
        document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && this.refresh())
    },

    async refresh() {
        try {
            const before = this.job
            Object.assign(this, await getJson('/server/state'))
            this.jobChanged(before)
        } catch {
            Object.assign(this, { state: 'unavailable', error: 'Das Dashboard antwortet nicht.', players: [] })
        }
    },

    get working() {
        return this.job?.state === 'running'
    },

    /** The device code in a sign-in link; Hytale's page asks to compare it. */
    get signInCode() {
        return this.job?.link ? new URL(this.job.link).searchParams.get('user_code') : null
    },

    /** The page's lists are rendered by the server, so they are loaded afresh once a job is through. */
    jobChanged(before) {
        if (before?.state !== 'running' || before.id !== this.job?.id || this.job.state === 'running') return
        const done = this.job.state === 'done'
        if (location.pathname === '/console' || location.pathname === '/') {
            if (done) Alpine.store('toasts').push(this.job.message)
            return
        }
        if (done) Alpine.store('toasts').pushAfterReload(this.job.message)
        location.reload()
    },

    async dismiss() {
        Object.assign(this, await postJson('/server/dismiss'))
    },

    async act(action) {
        if (this.busy || !(await this.agreed(action))) return
        this.busy = action
        // Shown at once; the next poll brings the real state.
        this.state = action === 'start' ? 'starting' : 'stopping'
        try {
            Object.assign(this, await postJson(`/server/${action}`, { install_staged: this.staged ? '1' : '' }))
            if (action === 'stop') Alpine.store('toasts').push('Server gestoppt.')
        } catch (error) {
            Alpine.store('toasts').push(error.message, 'error')
        } finally {
            this.busy = null
            this.refresh()
        }
    },

    /** Asks first when players get thrown out or an update would be installed. */
    async agreed(action) {
        const sentences = []
        if (action !== 'start' && this.players.length) {
            sentences.push(`${new Intl.ListFormat('de').format(this.players)} ${this.players.length === 1 ? 'wird' : 'werden'} dabei getrennt.`)
        }
        if (action !== 'stop' && this.staged) {
            sentences.push(`Dabei wird das Update auf ${this.staged} installiert, ohne vorheriges Backup der Welten.`)
        }
        if (!sentences.length) return true
        const [question, label] = { start: ['Server starten?', 'Starten'], stop: ['Server stoppen?', 'Stoppen'], restart: ['Server neu starten?', 'Neu starten'] }[action]
        return Alpine.store('confirm').ask({ message: [question, ...sentences].join(' '), label, danger: action === 'stop' })
    },

    get isUp() {
        return UP.includes(this.state)
    },

    get canStart() {
        return ['stopped', 'crashed', 'failed'].includes(this.state) && this.busy !== 'restart' && !this.working
    },

    get label() {
        if (this.busy === 'restart') return 'Startet neu'
        if (this.asleep) return 'Schläft'
        if (this.installable) return this.working ? 'Wird eingerichtet' : 'Noch kein Server'
        return LABELS[this.state] ?? '\u00a0'
    },

    /** What needs a stopped or running server says so itself; this is only for the start buttons. */
    get locked() {
        return this.busy !== null || this.working || this.state === 'stopping'
    },

    get sky() {
        if (this.state === 'running' && !this.busy) return 'day'
        return this.state === 'starting' || this.busy === 'restart' || this.busy === 'start' ? 'dawn' : 'night'
    },

    get detail() {
        if (this.error) return this.error
        if (this.installable) return this.working ? 'Du kannst die Seite offen lassen oder später wiederkommen.' : 'In diesem Ordner ist noch keiner installiert.'
        if (this.busy === 'restart') return 'Die Welten werden gespeichert, danach startet der Server wieder.'
        switch (this.state) {
            case 'running': return `seit ${this.duration(this.uptime)}`
            case 'starting': return 'Das dauert einige Sekunden.'
            case 'stopping': return 'Die Welten werden gespeichert.'
            case 'stopped': if (this.asleep) return 'Ein Beitrittsversuch startet den Server. Etwa 15 Sekunden später noch einmal verbinden.'
                if (this.idle_stopped) return `${this.clock(this.idle_stopped.time)} gestoppt, weil ${this.idle_stopped.minutes} Minuten niemand online war.`
                return 'Niemand kann beitreten.'
            case 'external': return 'Der Server wurde nicht über das Dashboard gestartet. Beende ihn dort, dann kannst du ihn hier starten.'
            case 'crashed':
            case 'failed': if (this.culprits.length) return 'Eine Mod verhindert den Start.'
                return `Beendet mit ${typeof this.exit === 'number' ? `Code ${this.exit}` : this.exit}. Die letzten Zeilen stehen in der Konsole.`
            default: return '\u00a0'
        }
    },

    get memoryText() {
        return this.memory === null ? '–' : `${(this.memory / 1024 ** 3).toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} GB`
    },

    /** 100 % = one core, as in top. */
    get cpuText() {
        return this.cpu === null ? '–' : `${Math.round(this.cpu)} %`
    },

    get playersText() {
        return this.max_players ? `${this.players.length} von ${this.max_players}` : String(this.players.length)
    },

    get asleep() {
        return this.state === 'stopped' && this.wakes
    },

    get emptyText() {
        if (this.state === 'stopped' && this.idle_stopped) return `Der Server ist aus, weil ${this.idle_stopped.minutes} Minuten niemand online war.`
        if (!this.isUp) return 'Der Server ist aus.'
        return 'Gerade ist niemand online.' + (this.idle_stop_at ? ` Bleibt es dabei, stoppt der Server ${this.clock(this.idle_stop_at).replace(/^[AU]/, (c) => c.toLowerCase())}.` : '')
    },

    /** "Um 14:32 Uhr", with the date unless it is today */
    clock(time) {
        const date = new Date(time * 1000)
        const at = `${date.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' })} Uhr`
        return date.toDateString() === new Date().toDateString() ? `Um ${at}` : `Am ${date.toLocaleDateString('de-DE', { day: 'numeric', month: 'long' })} um ${at}`
    },

    duration(seconds) {
        const minutes = Math.floor(seconds / 60)
        if (minutes < 1) return 'wenigen Sekunden'
        if (minutes < 60) return `${minutes} min`
        const hours = Math.floor(minutes / 60)
        if (hours < 24) return `${hours} h ${minutes % 60} min`
        return `${Math.floor(hours / 24)} T ${hours % 24} h`
    },

    color(player) {
        return PLAYER_COLORS[hashOf(player) % PLAYER_COLORS.length]
    },

    /** One small figure per player for the scene, spread out from the middle; drawn from numbers and fixed colours only. */
    figures(heights, rows) {
        const spots = [29, 37, 41, 32, 47, 23, 50, 19, 55, 9, 58, 6]
        return this.players.slice(0, spots.length).map((player, i) => {
            const [x, y] = [spots[i], rows - heights[spots[i]]]
            const hair = HAIR_COLORS[(hashOf(player) >>> 3) % HAIR_COLORS.length]
            // left, above the ground, width, height, colour
            return [
                [0.16, 0.42, 0.27, 0.42, '#43424f'], [0.57, 0.42, 0.27, 0.42, '#43424f'],
                [0.07, 1.26, 0.87, 0.84, this.color(player)], [0.67, 1.26, 0.27, 0.84, '#0000001f'], [0.07, 0.66, 0.87, 0.15, '#5b4030'],
                [0.04, 2.1, 0.93, 0.84, '#f2cfa8'], [-0.05, 2.22, 1.11, 0.33, hair], [-0.05, 1.89, 0.24, 0.39, hair],
                [0.31, 1.74, 0.15, 0.21, '#33394a'], [0.67, 1.74, 0.15, 0.21, '#33394a'],
            ].map(([left, up, width, height, fill]) => `<rect x="${x + left}" y="${y - up}" width="${width}" height="${height}" fill="${fill}"/>`).join('')
        }).join('')
    },
}
