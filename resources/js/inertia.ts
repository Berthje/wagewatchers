import type { DefineComponent } from 'vue'

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/**/*.vue')

export const resolve = async (name: string) => {
    const page = pages[`./pages/${name}.vue`]
    if (!page) throw new Error('Unrecognised page')
    return (await page()).default
}

export const title = (name: string) => name ? `${name} · WageWatchers` : 'WageWatchers'
