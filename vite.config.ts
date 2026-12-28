import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/js/app.ts'], ssr: 'resources/js/ssr.ts', refresh: true }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
    ],
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
    ssr: { noExternal: true },
    build: { target: 'es2022', assetsInlineLimit: 0 },
    server: { host: '127.0.0.1', strictPort: true, fs: { deny: ['.env', '.env.*', '**/.git/**', '**/phase1/**', '**/output/**', '**/storage/**'] } },
})
