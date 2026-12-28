import '../css/app.css'
import { createInertiaApp } from '@inertiajs/vue3'
import { createApp, createSSRApp, h } from 'vue'
import { resolve, title } from './inertia'
import { captureOwnerFragment } from './lib/ownerEdit'
import { observeModals } from './lib/modalFocus'

captureOwnerFragment()
observeModals()

void createInertiaApp({
    resolve,
    title,
    progress: { color: '#6554ef', showSpinner: false },
    setup({ el, App, props, plugin }) {
        const app = el.hasChildNodes() ? createSSRApp : createApp
        app({ render: () => h(App, props) }).use(plugin).mount(el)
    },
})
