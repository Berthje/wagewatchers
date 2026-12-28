import { onBeforeUnmount, onMounted, ref } from 'vue'

// Post URLs use document links. Inertia can nevertheless restore an earlier
// page from its history when a visitor returns through the main navigation.
let visited = false
export function usePublicPosts() {
    const current = ref(true)
    const hide = () => { current.value = false }
    const refresh = () => {
        hide()
        window.location.reload()
    }
    const returned = (event: PageTransitionEvent) => { if (event.persisted) refresh() }
    const pop = () => {
        if (/^\/(en|nl|fr|de)\/posts(?:\/|$)/.test(window.location.pathname)) refresh()
    }
    onMounted(() => {
        const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined
        if (visited || nav?.type === 'back_forward') return refresh()
        visited = true
        window.addEventListener('popstate',pop)
        window.addEventListener('pagehide',hide)
        window.addEventListener('pageshow',returned)
    })
    onBeforeUnmount(() => {
        window.removeEventListener('popstate',pop)
        window.removeEventListener('pagehide',hide)
        window.removeEventListener('pageshow',returned)
    })
    return current
}
