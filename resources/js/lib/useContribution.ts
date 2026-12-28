import { computed, nextTick, provide, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { currencyContext } from './displayCurrency'
import { loadProfiles } from './directory'
import { router } from '@inertiajs/vue3'
import { api, describe, Problem } from './api'
import { consumeEdit, listenOwnerChanges, notifyOwnerChange, type EditIntent } from './ownerEdit'
import { copy, initial, prepare, reopen } from './entry'
import type { Entry, Filters, Input, Labels, Preview } from './types'
import { useUI } from './ui'
import { shareCopy } from '@/copy/share'

export function useContribution(p: { filters: Filters, compare: boolean }) {
    const initialData = useUI(shareCopy)
    const input = ref<Input>(initial(p.filters, initialData.props.value.currentMonth, p.compare, initialData.catalog.value.packs[p.filters.country]?.period))
    const display = computed(() => ({code: initialData.catalog.value.countries[input.value.country].currency,rate:'1'}))
    provide(currencyContext,display)
    const shared = useUI(shareCopy, display)
    const { props, locale, t, catalog } = shared
    const preview = ref<Preview>()
    const result = ref<Entry>()
    const secret = ref('')
    const edit = shallowRef<EditIntent | null>(null)
    const correcting = computed(() => edit.value?.mode === 'correct')
    const step = ref(0)
    const offer = ref(!p.compare)
    const busy = ref(false)
    const dirty = ref(false)
    const reviewYear = ref(false)
    const adult = ref(false)
    const consent = ref(false)
    const warningsConfirmed = ref(false)
    const error = ref('')
    const errors = ref<Labels>({})
    const trap = ref('')
    const interrupted = ref(false)
    const stopped = ref(false)
    const sheet = ref<'benefits' | 'context' | null>(null)
    const sheetInput = ref<Input>()
    const saved = ref<Input>()
    const autosave = ref(false)
    const saving = ref(false)
    const leaveFor = ref('')
    const locked = computed(() => busy.value || interrupted.value)
    const confirmed = computed(() => (!preview.value?.warnings.length || warningsConfirmed.value)
        && (correcting.value || (adult.value && consent.value)))
    const title = computed(() => correcting.value ? t.value.correctTitle : edit.value ? t.value.appendTitle
        : p.compare ? t.value.compareTitle : t.value.submitTitle)
    let id = ''
    let dispose: (() => void)[] = []
    let timer: ReturnType<typeof setTimeout> | null = null
    let cancelled = false
    let draftVersion = 0

    function problems(e: unknown) {
        error.value = describe(e,locale.value)
        errors.value = e instanceof Problem ? e.fields() : {}
    }
    function clear() { error.value = ''; errors.value = {} }
    async function focusStep() {
        await nextTick()
        document.getElementById('form-step')?.focus({ preventScroll: true })
        window.scrollTo({ top: 0, behavior:'instant' })
    }
    async function focusError() {
        await nextTick()
        for (const host of document.querySelectorAll<HTMLElement>('[data-field]')) {
            if (errors.value[host.dataset.field || '']) {
                host.scrollIntoView({ block: 'center' })
                const control = host.querySelector<HTMLElement>('[aria-invalid=true]:is(input,textarea,button)') ||
                    host.querySelector<HTMLElement>('input:not([type=hidden]),textarea,button:not(.tip-trigger,.mode)')
                control?.focus({ preventScroll: true })
                return
            }
        }
        document.querySelector<HTMLElement>('[role="alert"]')?.focus()
    }
    function move(next: number) {
        if (locked.value) return
        clear()
        step.value = next
        offer.value = !p.compare || Boolean(edit.value)
        warningsConfirmed.value = consent.value = adult.value = false
        if (next < 2) preview.value = undefined
        void focusStep()
    }
    function nextWork() {
        clear()
        const d = input.value
        for (const k of ['role','region']) if (!d[k]) errors.value[k] = t.value.required
        if (!catalog.value.packs[d.country]) errors.value.country = t.value.required
        const hasYears = (value?: string) => value !== undefined && String(value).trim() !== ''
        if (!hasYears(d.experience_years) && !d.experience) errors.value.experience = t.value.required
        if (!hasYears(d.age_years) && !d.age) d.age = 'withheld'
        if (!d.education) d.education = 'withheld'
        if (hasYears(d.experience_years) && (!/^\d{1,3}$/.test(d.experience_years!) || Number(d.experience_years) > 110))
            errors.value.experience_years = t.value.wholeYears
        if (hasYears(d.age_years) && (!/^\d{1,3}$/.test(d.age_years!) || Number(d.age_years) < 18 || Number(d.age_years) > 120))
            errors.value.age_years = t.value.adultYears
        if (hasYears(d.experience_years) && hasYears(d.age_years) && Number(d.experience_years) > Number(d.age_years))
            errors.value.experience_years = t.value.tooMany
        d.additional_degrees?.forEach((degree,i) => { if (!degree.education) errors.value['additional_degrees.'+i+'.education'] = t.value.required })
        if (d.role === 'other' && !d.raw_title?.trim()) errors.value.raw_title = t.value.requiredTitle
        if (Object.keys(errors.value).length) { void focusError(); return }
        move(1)
    }
    function openSheet(kind: 'context'|'benefits') {
        if (locked.value) return
        clear()
        sheetInput.value = copy(input.value)
        sheet.value = kind
    }
    function closeSheet() {
        if (busy.value) return
        sheet.value = null
        sheetInput.value = undefined
        clear()
    }
    async function calculate() {
        if (locked.value || stopped.value) return
        clear()
        const d = sheet.value ? sheetInput.value! : input.value
        const packet = prepare(d,catalog.value)
        if (packet.errors.length) {
            errors.value = Object.fromEntries(packet.errors.map(k => [k,t.value.number]))
            await focusError()
            return
        }
        if (edit.value?.mode === 'append' && d.effective_month <= edit.value.entry.input.effective_month) {
            errors.value.effective_month = t.value.timeline
            await focusError()
            return
        }
        busy.value = true
        const inSheet = sheet.value
        try {
            const response = await api<Preview>(locale.value,'preview','POST',{input:packet.data})
            if (cancelled || stopped.value) return
            if (inSheet) input.value = d
            if (inSheet === 'benefits' && d.package_complete) reviewYear.value = false
            preview.value = response
            warningsConfirmed.value = consent.value = false
            id = crypto.randomUUID()
            step.value = 2
            sheet.value = null
            sheetInput.value = undefined
            if (!inSheet) void focusStep()
        } catch (e) {
            problems(e)
            if (['role','region','province','city','experience','experience_years','study','education','age','age_years','raw_title'].some(k => errors.value[k])
                || Object.keys(errors.value).some(k => k.startsWith('additional_degrees'))) { sheet.value = null; step.value = 0 }
            void focusError()
        } finally { busy.value = false }
    }
    function next() { if (step.value === 0) nextWork(); else if (step.value === 1) void calculate() }

    async function send() {
        if (busy.value || !preview.value || !confirmed.value || props.value.preview || stopped.value) return
        clear()
        busy.value = true
        clearDraftTimer()
        const intent = edit.value
        const old = intent?.entry
        const base = old ? 'entries/' + old.series_id : 'entries'
        const endpoint = old ? base + (correcting.value ? '/' + old.observation_id : '/periods') : base
        const common = { input: preview.value.input, confirmed_warnings: preview.value.warnings }
        const payload = correcting.value ? { ...common, expected_revision: old!.revision }
            : { ...common, idempotency_key: id, adult: adult.value, consent: consent.value, website: trap.value }
        try {
            const r = await api<{ entry: Entry, recovery_key?: string }>(locale.value,endpoint,correcting.value ? 'PATCH' : 'POST',payload)
            if (cancelled || stopped.value) return
            draftVersion++
            autosave.value = false
            saved.value = undefined
            secret.value = r.recovery_key || ''
            result.value = r.entry
            preview.value = undefined
            dirty.value = false
            interrupted.value = false
            step.value = 3
            notifyOwnerChange()
            void focusStep()
        } catch (e) {
            if (!(e instanceof Problem) || e.status >= 500) interrupted.value = true
            problems(e)
        } finally { busy.value = false }
    }

    function clearDraftTimer() {
        if (timer !== null) clearTimeout(timer)
        timer = null
    }
    async function saveDraft() {
        if (edit.value || props.value.preview || busy.value || result.value || stopped.value) return
        clearDraftTimer()
        const operation = ++draftVersion
        saving.value = true
        try {
            const clean = copy(input.value)
            if (!clean.net_basis || clean.net_basis === 'unknown') delete clean.net_amount
            if (clean.net_basis !== 'deposit') {
                delete clean.included_expenses
                delete clean.included_mobility
                delete clean.included_other
            }
            await api(locale.value,'draft','PUT',{input:clean})
            if (operation === draftVersion && !result.value) {
                autosave.value = true
                saved.value = clean
            }
        } catch (e) { autosave.value = false; error.value = describe(e,locale.value) }
        finally { if (operation === draftVersion) saving.value = false }
    }
    async function discardDraft() {
        clearDraftTimer()
        draftVersion++
        saving.value = true
        autosave.value = false
        try { await api(locale.value,'draft','DELETE'); saved.value = undefined }
        catch (e) { error.value = describe(e,locale.value) }
        finally { saving.value = false }
    }
    function resume() {
        if (!saved.value) return
        input.value = reopen(saved.value, catalog.value)
        autosave.value = true
        move(0)
    }
    function clearPrivate() {
        draftVersion++
        clearDraftTimer()
        stopped.value = true
        dirty.value = false
        edit.value = null
        input.value = initial(p.filters,props.value.currentMonth,false)
        result.value = preview.value = saved.value = sheetInput.value = undefined
        sheet.value = null
        secret.value = ''
    }
    function guard(e: BeforeUnloadEvent) {
        if (!secret.value && (!dirty.value || autosave.value && !saving.value && !timer)) return
        e.preventDefault()
        e.returnValue = true
    }
    function leave() {
        const url = leaveFor.value
        leaveFor.value = ''
        clearPrivate()
        if (url) window.location.assign(url)
    }
    async function revalidate() {
        const entry = result.value || edit.value?.entry
        if (!entry || document.hidden) return
        try {
            const { entries } = await api<{ entries: Entry[] }>(locale.value,'entries')
            if (!entries.some(r => r.series_id === entry.series_id && r.observation_id === entry.observation_id && r.revision === entry.revision)) clearPrivate()
        } catch { clearPrivate() }
    }
    function cameBack(e: PageTransitionEvent) { if (e.persisted) window.location.reload() }
    watch(() => input.value.effective_month.slice(0,4), (year, previous) => {
        if (stopped.value || step.value !== 1 || previous === year || input.value.track !== 'employee') return
        if (!Object.keys(input.value.benefits).length && !input.value.package_complete) return
        input.value.package_complete = false
        reviewYear.value = true
    }, {flush:'sync'})
    watch(input, () => {
        if (stopped.value || cancelled || result.value) return
        dirty.value = true
        if (autosave.value && !edit.value) {
            clearDraftTimer()
            timer = setTimeout(() => { void saveDraft() },1000)
        }
    }, { deep:true, flush:'sync' })
    watch(() => ({...(sheetInput.value ?? input.value)}), (values, prior) => {
        const keys = Object.keys(errors.value)
        if (!keys.length) return
        for (const key of keys) {
            if (prior[key] !== values[key] && !key.startsWith('benefits.')) delete errors.value[key]
        }
        if (!Object.keys(errors.value).length && !interrupted.value) error.value = ''
    })
    onMounted(async () => {
        const intent = consumeEdit()
        if (intent && !props.value.preview) {
            edit.value = intent
            const previous = intent.entry.input
            const nextMonth = intent.mode === 'append' ? props.value.currentMonth : undefined
            // Manage preloads the public catalogue before passing an entry to this page.
            try {
                if (!catalog.value.packs[previous.country] || (previous.role && !catalog.value.roles[previous.role])) {
                    busy.value = true
                    await loadProfiles(locale.value,[previous],props.value.catalog.roles)
                    if (cancelled || stopped.value) return
                }
                input.value = reopen(previous,catalog.value,nextMonth)
                reviewYear.value = !!nextMonth && nextMonth.slice(0,4) !== previous.effective_month.slice(0,4)
                    && previous.track === 'employee' && Object.keys(previous.benefits).length > 0
                dirty.value = false
                offer.value = true
            } catch {
                clearPrivate()
                return
            } finally { busy.value = false }
        }
        const off = router.on('before', event => {
            if ((!dirty.value && !secret.value) || event.detail.visit.preserveState === true) return
            leaveFor.value = event.detail.visit.url.href
            return false
        })
        dispose = [off, listenOwnerChanges(change => {
            if (change === 'locked') clearPrivate()
            else void revalidate()
        })]
        window.addEventListener('beforeunload', guard)
        window.addEventListener('pageshow', cameBack)
        document.addEventListener('visibilitychange',revalidate)
        if (!intent && !props.value.preview) {
            try {
                const r = await api<{input: Input | null}>(locale.value,'draft')
                if (r.input && catalog.value.countries[r.input.country]) await loadProfiles(locale.value,[r.input],props.value.catalog.roles)
                if (r.input && !cancelled && !stopped.value && !dirty.value && catalog.value.packs[r.input.country] &&
                    Object.hasOwn(catalog.value.tracks,r.input.track)) saved.value = copy(r.input)
            } catch { /* An optional draft must never prevent manual entry. */ }
        }
    })
    onBeforeUnmount(() => {
        cancelled = true
        clearDraftTimer()
        for (const stop of dispose) stop()
        window.removeEventListener('beforeunload', guard)
        window.removeEventListener('pageshow', cameBack)
        document.removeEventListener('visibilitychange',revalidate)
    })
    return {
        ...shared,input,preview,result,secret,edit,correcting,reviewYear,step,offer,busy,dirty,adult,consent,warningsConfirmed,
        error,errors,trap,interrupted,stopped,sheet,sheetInput,saved,autosave,saving,leaveFor,locked,confirmed,title,
        move,next,calculate,openSheet,closeSheet,send,saveDraft,discardDraft,resume,leave,
    }
}
