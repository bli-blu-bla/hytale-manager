/**
 * Copies the Phosphor icons the app uses from node_modules into
 * resources/icons/<weight>/<name>.svg, where <x-ui.icon> reads them. The
 * copies are committed, so PHP never depends on node_modules at runtime.
 *
 * Need a new icon? Add its name here (https://phosphoricons.com) and run
 * `npm run icons`.
 */
import { copyFileSync, mkdirSync, rmSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const NAV = ['house', 'terminal-window', 'puzzle-piece', 'globe-hemisphere-west', 'users', 'clock-counter-clockwise', 'cloud-arrow-down', 'gear']
const ICONS = {
    regular: [...NAV, 'list', 'sign-out', 'play', 'stop', 'moon', 'bell-ringing', 'arrows-clockwise', 'warning-circle', 'eye', 'eye-slash', 'arrow-down', 'plus', 'trash', 'arrow-counter-clockwise', 'arrow-square-out', 'magnifying-glass', 'x'],
    fill: NAV, // the active navigation entry
}

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const target = join(root, 'resources/icons')
rmSync(target, { recursive: true, force: true })
for (const [weight, names] of Object.entries(ICONS)) {
    mkdirSync(join(target, weight), { recursive: true })
    for (const name of names) {
        const file = weight === 'regular' ? `${name}.svg` : `${name}-${weight}.svg`
        copyFileSync(join(root, 'node_modules/@phosphor-icons/core/assets', weight, file), join(target, weight, `${name}.svg`))
    }
}
