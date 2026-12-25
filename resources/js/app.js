import '../styles/app.css'
import Alpine from 'alpinejs'
import focus from '@alpinejs/focus'
import toasts from './stores/toasts'
import confirm from './stores/confirm'
import sidebar from './stores/sidebar'
import server from './stores/server'
import actions from './stores/actions'
import toastHost from './components/toast-host'
import reveal from './components/reveal'
import serverConsole from './components/server-console'

Alpine.plugin(focus)
Alpine.store('toasts', toasts)
Alpine.store('confirm', confirm)
Alpine.store('sidebar', sidebar)
Alpine.store('server', server)
Alpine.store('actions', actions)
Alpine.data('toastHost', toastHost)
Alpine.data('reveal', reveal)
Alpine.data('serverConsole', serverConsole)
Alpine.start()

Alpine.store('toasts').restore()

// Only pages with the sidebar are signed in.
if (document.getElementById('sidebar')) Alpine.store('server').watch()
