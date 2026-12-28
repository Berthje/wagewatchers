import type { ComputedRef, InjectionKey } from 'vue'

export type Fixing = { date: string | null, rates: Record<string, string>, source: 'ECB' }
export type Display = { code: string, rate: string }
export const currencyContext: InjectionKey<ComputedRef<Display>> = Symbol('explorer currency')
export const eur: Display = { code: 'EUR', rate: '1' }

export function selectDisplay(fx: Fixing, code: string): Display {
    const rate = fx.rates[code]
    if (code === 'EUR' || !fx.date || !/^[A-Z]{3}$/.test(code) || !rate || !/^\d+(\.\d+)?$/.test(rate) || Number(rate) <= 0) return eur
    return { code, rate }
}

// Convert the released decimal in a single rounding step. Selection, ranks and saved pay stay in EUR.
export function displayValue(value: number | string, rate: string, precision: number) {
    const raw = String(value)
    if (!/^-?\d+(\.\d+)?$/.test(raw) || !/^\d+(\.\d+)?$/.test(rate) || ![0,1,2].includes(precision)) return NaN
    const scale = (decimal: string) => BigInt(decimal.split('.')[1]?.length ?? 0)
    const denominator = 10n ** (scale(raw) + scale(rate))
    const units = BigInt(raw.replace(/[-.]/g,'')) * BigInt(rate.replace('.','')) * 10n ** BigInt(precision)
    const rounded = (units + denominator / 2n) / denominator
    return (raw.startsWith('-') ? -1 : 1) * Number(rounded) / 10 ** precision
}
