import { computed, onMounted, onBeforeUnmount, ref, shallowRef, watch, type ComputedRef, type Ref } from 'vue'
import { annotations, defaultHub, detailArea, featuredMarks, hubView, markHeight, maximum, nearest, overviewView, visibleMarks, type Frame, type Hub, type Mode } from './data'
import { between, clamp, EUROPE, BENELUX, longitude, MAX_ZOOM, MIN_ZOOM, pan, pinch, type Point, type View } from './projection'
import { canvasLand, fetchLand, type LandCloud, type Renderer } from './renderer'

export function useGlobe(hubs: ComputedRef<Hub[]>, country: ComputedRef<string>, mode: Ref<Mode>) {
    const stage = ref<HTMLElement>(), canvas = ref<HTMLCanvasElement>(), flatCanvas = ref<HTMLCanvasElement>()
    const size = shallowRef({width: 1200, height: 456}), measured = ref(false)
    const view = shallowRef<View>(EUROPE)
    const area = ref<'europe' | 'benelux' | null>('europe')
    const flat = ref(false), immersive = ref(false), loading = ref(false), failed = ref(false), blocked = ref(false)
    const visible = ref(false), reduced = ref(false), rotating = ref(false), touch = ref(false), grabbed = ref(false)
    const selected = ref(defaultHub(hubs.value, country.value)?.id || '')
    const hover = ref('')
    const active = computed(() => hubs.value.find(h => h.id === (hover.value || selected.value)))
    const domain = computed(() => maximum(hubs.value, mode.value))
    const heights = () => Object.fromEntries(hubs.value.map(h => [h.id, markHeight(h, mode.value, domain.value)]))
    const levels = shallowRef<Record<string, number>>(heights())
    const frame = computed<Frame>(() => ({
        size: size.value, view: view.value, selected: active.value?.id || '',
        marks: featuredMarks(visibleMarks(hubs.value, view.value, size.value, levels.value), view.value.zoom, size.value.width, selected.value),
    }))
    const overlay = computed(() => annotations(frame.value.marks, frame.value.selected, size.value))
    const ready = computed(() => flat.value || immersive.value)
    const mobile = computed(() => size.value.width < 760)
    const canDrag = computed(() => ready.value && (!mobile.value || touch.value))
    let cloud: LandCloud | undefined, renderer: Renderer | undefined
    let disposed = false, drawing = 0, cycle = 0, generation = 0
    let previousDraw = 0, slow = 0, lowerDetail = false
    let geometryRequest: AbortController | undefined
    let resize: ResizeObserver | undefined, visibility: IntersectionObserver | undefined
    let preference: MediaQueryList | undefined
    let flight: { from: View, to: View, start: number } | undefined
    let growing: { from: Record<string, number>, to: Record<string, number>, start: number } | undefined
    const pointers = new Map<number, Point>()
    let gesture: {view: View, centre: Point, distance: number, anchor: Point, target?: string} | undefined
    let moved = false

    function still() {
        flight = undefined
        rotating.value = false
        hover.value = ''
    }
    function paint(now: number) {
        drawing = 0
        if (!renderer || disposed || document.hidden || !visible.value) return
        if (immersive.value && (grabbed.value || rotating.value)) {
            const interval = now - previousDraw
            slow = interval > 55 && interval < 750 ? slow + 1 : Math.max(0, slow - 1)
            if (slow >= 10) {
                slow = 0
                if (lowerDetail) { still(); fallback(); return }
                renderer.reduce?.()
                lowerDetail = true
            }
        } else slow = 0
        previousDraw = now
        try { renderer.draw(frame.value) }
        catch {
            if (flat.value) { disposeRenderer(); failed.value = true; view.value = EUROPE }
            else fallback(true)
        }
    }
    function schedule() {
        if (renderer && !drawing && !disposed && visible.value) drawing = requestAnimationFrame(paint)
    }
    function disposeRenderer() {
        renderer?.dispose()
        renderer = undefined
        immersive.value = false
        flat.value = false
    }
    function fallback(error = false) {
        generation++
        loading.value = false
        if (error) blocked.value = true
        disposeRenderer()
        if (!cloud || !flatCanvas.value || disposed) return
        renderer = canvasLand(flatCanvas.value, cloud)
        flat.value = !!renderer
        if (!renderer) failed.value = true
        else schedule()
    }
    async function enable() {
        if (!cloud || !canvas.value || disposed || loading.value || blocked.value) return
        const current = ++generation
        const target = canvas.value
        const maxWait = window.setTimeout(() => {
            if (generation === current && loading.value) fallback(true)
        }, 4000)
        loading.value = true
        try {
            // Both shaders antialias their own edges. Preserve the idle frame
            // through tab switches, captures and compositor surface changes.
            const context = target.getContext('webgl2', {
                alpha: true, depth: false, stencil: false, antialias: false,
                preserveDrawingBuffer: true, powerPreference: 'low-power',
            })
            if (!context) { fallback(true); return }
            const {webgl} = await import('./webgl')
            if (current !== generation || disposed) return
            disposeRenderer()
            lowerDetail = false
            slow = 0
            renderer = webgl(target, cloud, context)
            renderer.draw(frame.value)
            immersive.value = true
        } catch {
            if (current === generation) fallback(true)
        } finally {
            window.clearTimeout(maxWait)
            if (current === generation) loading.value = false
        }
    }
    async function start() {
        if (geometryRequest || disposed) return
        geometryRequest = new AbortController()
        const timer = window.setTimeout(() => geometryRequest?.abort(), 5000)
        try {
            cloud = await fetchLand(geometryRequest.signal)
            if (disposed) return
            const saveData = (navigator as Navigator & {connection?: {saveData?: boolean}}).connection?.saveData
            if (saveData || reduced.value || window.matchMedia('(forced-colors: active)').matches) fallback()
            else await enable()
        } catch { if (!disposed) failed.value = true }
        finally { window.clearTimeout(timer) }
    }
    function lost(event: Event) {
        event.preventDefault()
        still()
        fallback(true)
    }
    function restored() { blocked.value = false }
    function motion() {
        reduced.value = !!preference?.matches
        if (reduced.value) {
            still()
            growing = undefined
            levels.value = heights()
            cancelAnimationFrame(cycle)
            cycle = 0
            if (immersive.value || loading.value) fallback()
        }
    }
    function visibilityChange() {
        if (document.hidden || !visible.value) {
            still()
            growing = undefined
            levels.value = heights()
            cancelAnimationFrame(cycle)
            cycle = 0
            touch.value = false
        } else {
            void start()
            schedule()
        }
    }
    function measure() {
        if (!stage.value) return
        const {width, height} = stage.value.getBoundingClientRect()
        if (width > 0 && height > 0) {
            size.value = {width, height}
            measured.value = true
        }
    }
    onMounted(() => {
        preference = window.matchMedia('(prefers-reduced-motion: reduce)')
        motion()
        preference.addEventListener('change', motion)
        measure()
        if (typeof ResizeObserver !== 'undefined') {
            resize = new ResizeObserver(measure)
            resize.observe(stage.value!)
        } else window.addEventListener('resize', measure)
        canvas.value?.addEventListener('webglcontextlost', lost)
        canvas.value?.addEventListener('webglcontextrestored', restored)
        document.addEventListener('visibilitychange', visibilityChange)
        if (typeof IntersectionObserver !== 'undefined') {
            visibility = new IntersectionObserver(([entry]) => {
                visible.value = entry.isIntersecting
                visibilityChange()
            })
            visibility.observe(stage.value!)
        } else {
            visible.value = true
            visibilityChange()
        }
    })
    onBeforeUnmount(() => {
        disposed = true
        generation++
        geometryRequest?.abort()
        cancelAnimationFrame(cycle)
        cancelAnimationFrame(drawing)
        resize?.disconnect()
        visibility?.disconnect()
        window.removeEventListener('resize', measure)
        document.removeEventListener('visibilitychange', visibilityChange)
        preference?.removeEventListener('change', motion)
        canvas.value?.removeEventListener('webglcontextlost', lost)
        canvas.value?.removeEventListener('webglcontextrestored', restored)
        disposeRenderer()
        cloud = undefined
    })

    let last = 0
    function animate(now: number) {
        cycle = 0
        if (!visible.value || document.hidden || disposed) return
        const delta = Math.min(42, Math.max(0, now - last))
        last = now
        const ease = (start: number, duration = 450) => 1 - (1 - clamp((now - start) / duration, 0, 1)) ** 3
        if (flight) {
            const t = ease(flight.start)
            view.value = between(flight.from, flight.to, t)
            if (t >= 1) flight = undefined
        } else if (rotating.value) {
            view.value = {...view.value, lon: longitude(view.value.lon + delta * .0028 / view.value.zoom)}
        }
        if (growing) {
            const t = ease(growing.start, 220)
            const values: Record<string, number> = {}
            for (const [id, n] of Object.entries(growing.to)) {
                const before = growing.from[id] || 0
                values[id] = before + (n - before) * t
            }
            levels.value = values
            if (t >= 1) growing = undefined
        }
        if (rotating.value || flight || growing) cycle = requestAnimationFrame(animate)
    }
    function play() {
        if (!cycle && !disposed && visible.value) {
            last = performance.now()
            cycle = requestAnimationFrame(animate)
        }
    }
    function fly(to: View) {
        if (!ready.value) return
        still()
        if (reduced.value || !visible.value || document.hidden) { view.value = to; return }
        flight = {from: view.value, to, start: performance.now()}
        play()
    }
    function region(preset: 'europe' | 'benelux') {
        area.value = preset
        if (preset === 'benelux' && !detailArea(hubs.value.find(h => h.id === selected.value)?.country)) selected.value = ''
        fly(preset === 'benelux' ? BENELUX : EUROPE)
    }
    function reset() {
        const hub = defaultHub(hubs.value, country.value)
        selected.value = hub?.id || ''
        area.value = 'europe'
        fly(overviewView(hub, size.value))
    }
    function rotate() {
        if (reduced.value) return
        flight = undefined
        hover.value = ''
        rotating.value = !rotating.value
        if (rotating.value) { area.value = null; play() }
    }
    function zoom(factor: number) {
        const base = flight?.to || view.value
        const zoom = clamp(base.zoom * factor, MIN_ZOOM, MAX_ZOOM)
        const target = hubs.value.find(h => h.id === selected.value)
        // Keep a visible selection in view when the user asks for more detail.
        // Preserve the camera when they have dragged to another part of the map.
        if (target && frame.value.marks.some(m => m.id === target.id) && zoom > base.zoom && zoom >= 1.5) {
            area.value = detailArea(target.country)
            fly(hubView(target, zoom))
        } else if (zoom < base.zoom && zoom <= 1.65 && area.value !== 'europe') {
            area.value = 'europe'
            fly({...overviewView(target, size.value), zoom})
        } else fly({...base,zoom})
    }
    function pick(id?: string, locate = false) {
        const hub = hubs.value.find(h => h.id === id)
        if (!hub) return
        still()
        selected.value = hub.id
        if (locate && ready.value) {
            const z = Math.max(BENELUX.zoom, view.value.zoom)
            area.value = detailArea(hub.country)
            fly(hubView(hub, z))
        }
    }
    function key(event: KeyboardEvent) {
        const map: Record<string, () => void> = {
            ArrowLeft: () => fly(pan(view.value, 62, 0, size.value)),
            ArrowRight: () => fly(pan(view.value, -62, 0, size.value)),
            ArrowDown: () => fly(pan(view.value, 0, -62, size.value)),
            ArrowUp: () => fly(pan(view.value, 0, 62, size.value)),
            Home: reset, '+': () => zoom(1.3), '=': () => zoom(1.3), '-': () => zoom(1 / 1.3),
            Escape: () => { still(); touch.value = false },
        }
        if (map[event.key] && !event.ctrlKey && !event.metaKey && !event.altKey) {
            event.preventDefault()
            if (event.key.startsWith('Arrow')) area.value = null
            map[event.key]()
        }
    }
    function at(event: PointerEvent) {
        const box = stage.value!.getBoundingClientRect()
        return {x: event.clientX - box.left, y: event.clientY - box.top}
    }
    function down(event: PointerEvent) {
        if (!ready.value || event.button !== 0 || pointers.size >= 2 || (event.pointerType !== 'mouse' && !touch.value)) return
        still()
        if (pointers.size === 0) moved = false
        const target = event.currentTarget as HTMLElement
        target.setPointerCapture(event.pointerId)
        pointers.set(event.pointerId, at(event))
        grabbed.value = true
        if (pointers.size === 2) {
            const {centre, distance} = pair()
            // Stems have a fixed screen height. A pinch on the tip should
            // keep its geographic foot in view as the level of detail changes.
            const mark = nearest(frame.value.marks, centre.x, centre.y, 18)
            const anchor = mark ? {x: mark.foot, y: mark.y} : centre
            gesture = {view: view.value, centre, distance, anchor, target: mark?.id}
            moved = true
        }
    }
    function pair() {
        const [a,b] = Array.from(pointers.values())
        return {
            centre: {x: (a.x + b.x)/2, y: (a.y + b.y)/2},
            distance: Math.max(1, Math.hypot(a.x - b.x, a.y - b.y)),
        }
    }
    function move(event: PointerEvent) {
        const p = at(event)
        const prior = pointers.get(event.pointerId)
        if (!prior) {
            if (event.pointerType === 'mouse') hover.value = nearest(frame.value.marks, p.x, p.y)?.id || ''
            return
        }
        if (gesture) {
            pointers.set(event.pointerId, p)
            const {centre, distance} = pair()
            const {anchor, target} = gesture
            const next = {
                x: anchor.x + centre.x - gesture.centre.x,
                y: anchor.y + centre.y - gesture.centre.y,
            }
            if (target) selected.value = target
            view.value = pinch(gesture.view, size.value, anchor, next, distance / gesture.distance)
            area.value = view.value.zoom < 1.65 ? 'europe' : detailArea(hubs.value.find(h => h.id === target)?.country)
        } else {
            const dx = p.x - prior.x, dy = p.y - prior.y
            if (!moved && Math.abs(dx) + Math.abs(dy) < 3) return
            moved = true
            area.value = null
            view.value = pan(view.value, dx, dy, size.value)
            pointers.set(event.pointerId, p)
        }
    }
    function up(event: PointerEvent) {
        const wasDown = pointers.delete(event.pointerId)
        if (wasDown) gesture = undefined
        grabbed.value = pointers.size > 0
        const tap = !touch.value && event.pointerType !== 'mouse'
        if (((wasDown && !moved) || tap) && event.type === 'pointerup') {
            const p = at(event)
            pick(nearest(frame.value.marks, p.x, p.y, event.pointerType === 'mouse' ? 16 : 25)?.id)
        }
    }

    watch(touch, on => {
        if (on) return
        gesture = undefined
        pointers.clear()
        grabbed.value = false
    })
    watch(frame, schedule, {flush: 'post'})
    watch(ready, on => {
        if (on && view.value === EUROPE) view.value = overviewView(active.value, size.value)
    })
    watch([hubs, country, mode], (_, [, previousCountry, previousMode]) => {
        hover.value = ''
        if (country.value !== previousCountry || !hubs.value.some(h => h.id === selected.value)) reset()
        if (mode.value !== previousMode && !reduced.value && visible.value && ready.value) {
            growing = {from: levels.value, to: heights(), start: performance.now()}
            play()
        } else {
            growing = undefined
            levels.value = heights()
        }
    })

    return {
        stage, canvas, flatCanvas, size, measured, view, frame, overlay, domain, active, selected, hover, area,
        immersive, flat, ready, blocked, failed, loading, reduced, mobile, grabbed, canDrag, rotating, touch,
        enable, fallback, rotate, reset, zoom, region, pick, down, move, up, key,
    }
}
