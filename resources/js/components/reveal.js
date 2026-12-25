/** Show/hide toggle of a password field. */
export default () => ({
    shown: false,
    toggle() {
        this.shown = !this.shown
    },
})
