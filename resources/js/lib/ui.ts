import { computed, inject, type ComputedRef } from 'vue'
import { formatBand } from './sample'
import { expanded } from './directory'
import { usePage } from '@inertiajs/vue3'
import { languages, type Filters, type Locale, type PageData } from './types'
import { currencyContext, displayValue, type Display } from './displayCurrency'

export type Phrases = Record<string, readonly [string, string, string, string]>
export function localize<T extends Phrases>(phrases: T, locale: string) {
    const index = Object.keys(languages).indexOf(locale)
    return Object.fromEntries(Object.entries(phrases).map(([k, row]) => [k, row[index] || row[0]])) as { [K in keyof T]: string }
}

const locales = { en: 'en-IE', nl: 'nl-BE', fr: 'fr-BE', de: 'de-DE' } as const

export function formatMoney(amount: number | string | null | undefined, locale: Locale, precision = 0, currency = 'EUR') {
    if (amount === null || amount === undefined || amount === '' || !Number.isFinite(+amount)) return '—'
    return new Intl.NumberFormat(locales[locale], {
        style: 'currency', currency, maximumFractionDigits: precision,
        minimumFractionDigits: precision === 2 && !Number.isInteger(+amount) ? 2 : 0,
    }).format(+amount)
}

export function asQuery(filters?: Partial<Filters> & { by?: string }) {
    if (!filters) return ''
    const values = new URLSearchParams()
    for (const [k, value] of Object.entries(filters)) {
        if (value) values.append(k, value === true ? '1' : String(value))
    }
    return values.size > 0 ? '?' + values.toString() : ''
}

export function useUI<T extends Phrases>(copy: T, display = inject<ComputedRef<Display> | null>(currencyContext, null)) {
    const page = usePage<PageData>()
    const props = computed(() => page.props)
    const locale = computed(() => page.props.locale)
    const catalog = computed(() => expanded(page.props.catalog, locale.value))
    const t = computed(() => localize(copy, locale.value))
    const path = (pageName: string) => '/' + locale.value + '/' + pageName
    const action = (pageName: string) => page.props.primary + path(pageName)
    const money = (amount: number | string | null | undefined, digits = 0, currency?: string, edge?: 'lower'|'upper') => {
        const fx = display?.value
        if (currency || !fx || (fx.rate === '1' && !fx.divisor) || amount == null || amount === '') return formatMoney(amount, locale.value, digits, currency || fx?.code)
        return formatMoney(displayValue(amount, fx.rate, digits, fx.divisor, edge), locale.value, digits, fx.code)
    }
    const month = (value: string) => new Intl.DateTimeFormat(locales[locale.value], {
        month: 'short', year: 'numeric', timeZone: 'UTC',
    }).format(new Date(value + '-01T00:00:00Z'))
    const sampleText = (band: string | null | undefined) => formatBand(band, locale.value)
    const currency = computed(() => display?.value.code || 'EUR')
    const converted = computed(() => !!display?.value.divisor)
    return { page, props, catalog, t, locale, path, action, money, month, currency, converted, sampleText }
}

export function shortBenefit(label: string) {
    return label.split(' · ').at(-1) || label
}

export function normalize(value: string) {
    return value.normalize('NFKD').replace(/\p{Diacritic}/gu, '').toLowerCase()
        .replace(/[’‘]/g,"'").replace(/ß/g,'ss').replace(/ł/g,'l').replace(/ø/g,'o')
        .replace(/[đð]/g,'d').replace(/æ/g,'ae').replace(/œ/g,'oe').replace(/ı/g,'i').trim()
}
