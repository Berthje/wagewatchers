import type { PageData } from '../types'

type Season = Pick<PageData, 'edition' | 'editionEndsAt' | 'preview'>

/** The server chooses the year and UTC cutoff. The browser only retires stale content. */
export function visibleEdition(page: Season, now = Date.now()) {
    if (page.edition == null) return null
    if (page.preview && page.editionEndsAt === null) return page.edition
    return page.editionEndsAt != null && now < page.editionEndsAt ? page.edition : null
}

/** Background tabs can suspend timers. Check again on wake and on back/forward restoration. */
export function watchExpiry(end: number, expire: () => void) {
    let timer: ReturnType<typeof setTimeout>
    function stop() {
        clearTimeout(timer)
        window.removeEventListener('pageshow', check)
        window.removeEventListener('focus', check)
        document.removeEventListener('visibilitychange', check)
    }
    function check() {
        clearTimeout(timer)
        const wait = end - Date.now()
        if (wait > 0) timer = setTimeout(check, Math.min(wait, 2_147_483_647))
        else {
            stop()
            expire()
        }
    }
    window.addEventListener('pageshow', check)
    window.addEventListener('focus', check)
    document.addEventListener('visibilitychange', check)
    check()
    return stop
}
