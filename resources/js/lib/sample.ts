// Published counts are intervals. Only localise the endpoints, preserving the
// publication thresholds, en dash and open upper end.
export function formatBand(band: string | null | undefined, locale: string) {
    if (!band) return '—'
    if (!band.includes(',')) return band
    const format = new Intl.NumberFormat(locale, {useGrouping: true})
    return band.replace(/[0-9,]+/g, n => format.format(Number(n.replaceAll(',', ''))))
}
