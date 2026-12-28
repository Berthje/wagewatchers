import { createInertiaApp } from '@inertiajs/vue3'
import createServer from '@inertiajs/vue3/server'
import { createSSRApp, h } from 'vue'
import { renderToString } from '@vue/server-renderer'
import { resolve, title } from './inertia'

createServer((page) => createInertiaApp({
    page,
    render: renderToString,
    resolve,
    title,
    setup({ App, props, plugin }) {
        return createSSRApp({ render: () => h(App, props) }).use(plugin)
    },
}), { host: '0.0.0.0', port: 13714, cluster: false })
