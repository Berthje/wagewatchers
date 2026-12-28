import type { Labels, Summary } from '../types'

/** Only the span between published medians belongs on the axis. Interior
 * gaps break the line, and missing quartiles also break the ribbon. */
export function curve(labels: Labels, groups: Record<string, Summary>, axis: 'ordered' | 'categorical' = 'ordered') {
    const rows = Object.entries(labels).filter(([code]) => code !== 'withheld')
        .map(([code, label]) => ({ code, label, value: Number.isFinite(groups[code]?.p50) ? groups[code] : undefined }))
    while (rows.length && !rows[0].value) rows.shift()
    while (rows.length && !rows.at(-1)?.value) rows.pop()
    const peak = Math.max(0, ...rows.map(r => r.value?.p75 ?? r.value?.p50 ?? 0))
    const step = peak === 0 ? 1 : Math.pow(10, Math.floor(Math.log10(peak)) - 1) * 2
    const ceiling = Math.max(1, Math.ceil(peak / step) * step)
    const y = (v: number) => 100 - 100 * v / ceiling
    const points = rows.map((row, i) => ({
        ...row,
        x: (i + .5) * 100 / rows.length,
        mid: row.value?.p50 == null ? null : y(row.value.p50),
        lower: row.value?.p25 == null ? null : y(row.value.p25),
        upper: row.value?.p75 == null ? null : y(row.value.p75),
    }))
    const strokes: string[] = []
    const ribbons: string[] = []
    points.forEach((current, i) => {
        if (axis === 'categorical' || i === 0 || current.mid === null) return
        const prior = points[i-1]
        if (prior.mid === null) return
        strokes.push(`M${prior.x},${prior.mid}L${current.x},${current.mid}`)
        if (prior.lower === null || prior.upper === null || current.lower === null || current.upper === null) return
        ribbons.push(`M${prior.x},${prior.upper}L${current.x},${current.upper}L${current.x},${current.lower}L${prior.x},${prior.lower}Z`)
    })
    return { points, ceiling, strokes: strokes.join(''), ribbons: ribbons.join('') }
}
