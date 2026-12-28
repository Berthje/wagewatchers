import type { Summary } from './types'

export type Quantile = { key: 'p10'|'p25'|'p50'|'p75'|'p90', amount: number, x: number }
export const percentiles = ['p10','p25','p50','p75','p90'] as const
const niceStep = (value: number) => {
    const order = Math.pow(10, Math.floor(Math.log10(Math.max(value, 0.01))))
    return ([1, 2, 2.5, 5, 10].find((s) => order * s >= value) ?? 10) * order
}

export function profile(data: Summary) {
    const { p10, p25, p50, p75, p90 } = data
    if (p25 === null || p50 === null || p75 === null || !(p25 < p50 && p50 < p75)) return null
    const width = p75 - p25
    const step = niceStep(width / 3)
    const low = Math.max(0, Math.floor(Math.min(p25 - width * .9, (p10 ?? p25) - .42 * width) / step) * step)
    const high = Math.ceil(Math.max(p75 + width * 1.15, (p90 ?? p75) + .55 * width) / step) * step
    const x = (n: number) => (n - low) / (high - low)
    const ticks: Quantile[] = percentiles.flatMap(key => {
        const amount = data[key]
        return amount === null ? [] : [{ key, amount, x: x(amount) }]
    })
    // Interpolate a smooth cumulative curve through approved quantiles. Its derivative
    // provides the illustration. There are no observation-level bins in the browser.
    const knots = [[0, 0], ...ticks.filter(tick => tick.x > 0 && tick.x < 1 &&
        (tick.key !== 'p10' || tick.amount < p25) && (tick.key !== 'p90' || tick.amount > p75))
        .map(t => [t.x, Number(t.key.slice(1)) / 100]), [1, 1]]
    const secants = knots.slice(1).map(([v, p], i) => (p - knots[i][1]) / (v - knots[i][0]))
    const slopes = knots.map(([, p], i) => {
        if (i === 0) return .10 * secants[0]
        if (i === knots.length - 1) return .08 * secants.at(-1)!
        const a = secants[i - 1], b = secants[i]
        const derivative = 2 * a * b / (a + b)
        return Math.min(1.48 * Math.min(a, b), derivative * (p === .5 ? 1.18 : 1))
    })
    const density = (u: number) => {
        const i = Math.max(0, knots.findIndex(([v]) => v >= u) - 1)
        const r = (u - knots[i][0]) / (knots[i + 1][0] - knots[i][0])
        const a = slopes[i], b = slopes[i + 1]
        return Math.max(0, (1-r)*a + r*b + 6*r*(1-r)*(secants[i] - (a+b)/2))
    }
    // Soften the joins of the interpolated segments. Keep the rounded
    // percentile positions and their labels independent of the drawing.
    const kernel = [1, 6, 15, 20, 15, 6, 1]
    const smooth = (u: number) => kernel.reduce((value, k, i) =>
        value + k * density(Math.max(0, Math.min(1, u + (i - 3) / 72))), 0) / 64
    const samples = Array.from({ length: 72 }, (_, i) => smooth((i + .5) / 72))
    const height = Math.max(...samples, ...ticks.map(tick => smooth(tick.x)))
    const bars = samples.map((value, i) => ({
        x: i * 10 + 1.2,
        h: Math.max(2, Number((value / height * 200).toFixed(2))),
    }))
    const peak = (amount: number) => Math.min(1, smooth(x(amount)) / height)
    const cramped = Math.min(x(p50) - x(p25), x(p75) - x(p50)) < .119 || x(p25) < .15 || x(p75) > .85
    return { low, high, ticks, bars, peak, cramped }
}
