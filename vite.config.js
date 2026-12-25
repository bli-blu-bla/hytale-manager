import { defineConfig } from 'vite'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig(({ mode }) => ({
    base: '/build/',
    publicDir: false,
    plugins: [tailwindcss()],
    build: {
        // Straight into public/, where FrankenPHP serves it as static files.
        outDir: 'public/build',
        emptyOutDir: true,
        manifest: true,
        sourcemap: mode === 'development',
        rollupOptions: { input: 'resources/js/app.js' },
    },
}))
