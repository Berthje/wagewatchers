/** A bit per sample. Rows follow parallels and shrink by cos(latitude). */
export const grids = [
    { west: -180, east: 180, bottom: -90, top: 90, step: .58 },
    { west: -28, east: 44, bottom: 23, top: 74, step: .282 },
    { west: -5, east: 16, bottom: 43, top: 60, step: .108 },
    { west: .5, east: 10, bottom: 47, top: 57, step: .056 },
]
export type Grid = (typeof grids)[number]
export const levelFor = (zoom: number) => zoom < .52 ? 0 : zoom < 1.68 ? 1 : zoom < 4.1 ? 2 : 3

export function samples(visit: (index: number, level: number, lat: number, lon: number) => void) {
    let index = 0
    grids.forEach(({west, east, bottom, top, step}, level) => {
        for (let row = 0; ; row++) {
            const lat = bottom + step * (row + .5)
            if (lat >= top) break
            const stride = step / Math.cos(lat * Math.PI / 180)
            for (let lon = west + stride * (row % 2 ? .75 : .25); lon < east; lon += stride) {
                visit(index++, level, lat, lon)
            }
        }
    })
    return index
}

/** Interleaved XYZ, angular spacing, and the interval of active detail levels. */
export function decodeLand(mask: Uint8Array) {
    const points: number[] = []
    const rad = Math.PI / 180
    const size = samples((index, level, lat, lon) => {
        if (!(mask[index >> 3] & (1 << (index & 7)))) return
        const finer = grids[level + 1]
        const replaced = finer && lat > finer.bottom && lat < finer.top && lon > finer.west && lon < finer.east
        const h = Math.cos(rad * lat)
        points.push(h * Math.sin(rad * lon), Math.sin(rad * lat), h * Math.cos(rad * lon),
            grids[level].step * rad, level, replaced ? level : grids.length - 1)
    })
    if (mask.byteLength !== Math.ceil(size / 8)) throw new Error('Invalid globe geometry')
    return new Float32Array(points)
}
