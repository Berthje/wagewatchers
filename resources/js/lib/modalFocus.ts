// Reka masks the background of stacked portals for assistive technology.
// Match the same scope for keyboard users, including selects inside drawers.
const masked = new WeakSet<HTMLElement>()
let observer: MutationObserver | undefined

function sync(records: MutationRecord[]) {
    for (const {target} of records) {
        if (!(target instanceof HTMLElement)) continue
        if (target.hasAttribute('data-aria-hidden')) {
            if (!target.inert) {
                masked.add(target)
                target.inert = true
            }
        } else if (masked.delete(target)) {
            target.inert = false
        }
    }
}

export function observeModals() {
    // A pointer click in WebKit need not focus a button. Give the dialog a
    // real return target before its focus scope masks the page.
    document.addEventListener('click', event => {
        if (!(event.target instanceof Element) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
        const trigger = event.target.closest<HTMLElement>('[aria-haspopup="dialog"]')
        if (trigger && document.activeElement !== trigger) trigger.focus({preventScroll:true})
    }, true)
    observer = new MutationObserver(sync)
    observer.observe(document.body, {subtree:true, attributes:true, attributeFilter:['data-aria-hidden']})
}

// Before the focus scope restores the trigger, consume mask removals from
// this same unmount. Waiting one microtask would leave focus on the body.
export function releaseFocus() {
    if (observer) sync(observer.takeRecords())
}
