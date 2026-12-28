import type { ComputedRef, InjectionKey } from 'vue'

export type Fixing = { date: string | null, rates: Record<string, string>, source: 'ECB' }
export type Display = { code: string, rate: string, divisor?: string }
export const currencyContext: InjectionKey<ComputedRef<Display>> = Symbol('explorer currency')
export const eur: Display = { code: 'EUR', rate: '1' }

export function selectDisplay(fx: Fixing, code: string): Display {
    const rate = fx.rates[code]
    if (code === 'EUR' || !fx.date || !/^[A-Z]{3}$/.test(code) || !rate || !/^\d+(\.\d+)?$/.test(rate) || Number(rate) <= 0) return eur
    return { code, rate }
}

export function nativeDisplay(fx: Fixing, native: string, requested: string): Display {
    const original = { code: native, rate: '1' }
    if (requested === native || !fx.date || !Object.hasOwn(fx.rates,native) || !Object.hasOwn(fx.rates,requested)) return original
    const divisor = fx.rates[native]
    const rate = fx.rates[requested]
    if (![rate,divisor].every(v => /^\d+(\.\d+)?$/.test(v) && Number(v) > 0)) return original
    return {code:requested,rate,divisor}
}

export function rateLabel(active: Display, native: string, locale: string) {
    if (active.code === native || !active.divisor) return ''
    const formatter = new Intl.NumberFormat(locale, {maximumFractionDigits:12})
    const quotes = ['1 EUR']
    if (native !== 'EUR') quotes.push(formatter.format(Number(active.divisor))+' '+native)
    if (active.code !== 'EUR') quotes.push(formatter.format(Number(active.rate))+' '+active.code)
    return quotes.join(' = ')
}

// Use a single rounding step. The stored amounts and rankings always stay in the local currency.
export function displayValue(value: number | string, rate: string, precision: number, divisor = '1', edge?: 'lower'|'upper') {
    const raw = String(value)
    if (!/^\d+(\.\d+)?$/.test(divisor) || Number(divisor) <= 0 || !/^-?\d+(\.\d+)?$/.test(raw) || !/^\d+(\.\d+)?$/.test(rate) || ![0,1,2].includes(precision)) return NaN
    const scale = (decimal: string) => BigInt(decimal.split('.')[1]?.length ?? 0)
    const denominator = 10n ** (scale(raw) + scale(rate)) * BigInt(divisor.replace('.',''))
    const units = BigInt(raw.replace(/[-.]/g,'')) * BigInt(rate.replace('.','')) * 10n ** (BigInt(precision) + scale(divisor))
    // Round converted endpoints outwards so the shown interval still covers the full range.
    const bump = !edge ? denominator / 2n : (edge === 'upper') !== raw.startsWith('-') ? denominator - 1n : 0n
    const rounded = (units + bump) / denominator
    return (raw.startsWith('-') ? -1 : 1) * Number(rounded) / 10 ** precision
}
