/**
 * Generate an equal-area land mask and a Europe-facing SVG first frame.
 * No runtime geography dependencies or external map requests.
 */
import path from 'node:path'
import { createRequire } from 'node:module'
import { pathToFileURL } from 'node:url'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { gzipSync } from 'node:zlib'
import { samples, decodeLand } from '../../resources/js/lib/wrapped/land.ts'
import { camera, clamp, EUROPE, project } from '../../resources/js/lib/wrapped/projection.ts'

const require = createRequire(path.resolve(process.argv[2] || '.', 'package.json'))
const { feature } = require('topojson-client')
const { geoEquirectangular, geoPath } = await import(pathToFileURL(require.resolve('d3-geo')).href)
const atlas = JSON.parse(await readFile(require.resolve('world-atlas/land-50m.json'), 'utf8'))
const rings = []
let ring
geoPath(geoEquirectangular().scale(180 / Math.PI).translate([0, 0]).precision(.015)).context({
    moveTo(x, y) { rings.push(ring = [[x, -y]]) },
    lineTo(x, y) { ring.push([x, -y]) },
    closePath() { ring.push(ring[0]) },
})(feature(atlas, atlas.objects.land))

// Resolve the antimeridian with d3, then scan each latitude once. Half-open
// edges and even/odd filling handle lakes, islands and boundary vertices.
const edges = []
for (const polygon of rings) {
    for (let i = 1; i < polygon.length; i++) {
        const [x0, y0] = polygon[i - 1], [x1, y1] = polygon[i]
        if (y1 !== y0) edges.push({x0, y0, slope: (x1 - x0) / (y1 - y0), low: Math.min(y0, y1), high: Math.max(y0, y1)})
    }
}
const mask = new Uint8Array(Math.ceil(samples(() => {}) / 8))
let latitude, boundaries, cursor
samples((index, level, lat, lon) => {
    if (latitude !== lat) {
        latitude = lat
        boundaries = edges.filter(e => lat >= e.low && lat < e.high)
            .map(e => e.x0 + (lat - e.y0) * e.slope).sort((a, b) => a - b)
        cursor = 0
    }
    while (cursor < boundaries.length && lon >= boundaries[cursor]) cursor++
    if (cursor % 2) mask[index >> 3] |= 1 << (index & 7)
})

const output = new URL('../../public/wrapped/', import.meta.url)
await mkdir(output, {recursive: true})
await writeFile(new URL('land-v1.bin', output), mask)
const points = decodeLand(mask)
const lens = camera(EUROPE)
const paths = new Map()
const r = 500
let dots = 0
for (let i = 0; i < points.length; i += 6) {
    if (points[i + 4] > 1 || points[i + 5] < 1) continue
    const p = project([points[i], points[i + 1], points[i + 2]], lens)
    if (p.facing < .07) continue
    const x = Math.round(r * (1 + p.x)), y = Math.round(r * (1 + p.y))
    const alpha = (Math.round(10 * Math.pow(p.facing, .74)) + 1) * .057
    const diameter = Math.round(2 * clamp(points[i + 3] * r * p.scale * .4, 1, 3.2)) / 2
    const key = `stroke-opacity="${alpha.toFixed(2)}" stroke-width="${diameter}"`
    paths.set(key, (paths.get(key) || '') + `M${x} ${y}h0`)
    dots++
}
const svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000" fill="none" stroke="#626eac" stroke-linecap="round">' +
    [...paths].map(([key, d]) => `<path ${key} d="${d}"/>`).join('') + '</svg>\n'
await writeFile(new URL('europe-v1.svg', output), svg)
console.log({maskBytes: mask.length, maskGzip: gzipSync(mask).length, totalPoints: points.length / 6, dots, svgBytes: svg.length, svgGzip: gzipSync(svg).length})
