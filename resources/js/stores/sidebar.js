const wide = matchMedia('(min-width: 56rem)')
const root = document.documentElement

/**
 * One burger button, two behaviours: on wide screens the sidebar is open
 * unless closed (remembered), on narrow ones it slides over the page.
 */
export default {
    visible: false,

    init() {
        this.sync()
        wide.addEventListener('change', () => {
            root.classList.remove('sidebar-open')
            this.sync()
        })
    },

    toggle() {
        if (wide.matches) {
            const closed = root.classList.toggle('sidebar-closed')
            localStorage.setItem('sidebar', closed ? 'closed' : 'open')
        } else {
            root.classList.toggle('sidebar-open')
        }
        this.sync()
    },

    /** Backdrop and escape: only the one lying over the page. */
    close() {
        root.classList.remove('sidebar-open')
        this.sync()
    },

    sync() {
        this.visible = wide.matches ? !root.classList.contains('sidebar-closed') : root.classList.contains('sidebar-open')
    },
}
