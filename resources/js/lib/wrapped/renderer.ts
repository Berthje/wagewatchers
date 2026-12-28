import { camera, clamp, globeBox, project, type Camera } from './projection'
import { decodeLand, levelFor } from './land'
import type { Frame } from './data'

export type Renderer = { draw: (frame: Frame) => void, dispose: () => void, reduce?: () => void }

export async function fetchLand(signal: AbortSignal) {
    const response = await fetch('/wrapped/land-v1.bin', {signal, credentials: 'omit'})
    if (!response.ok) throw new Error('Map unavailable')
    return new LandCloud(decodeLand(new Uint8Array(await response.arrayBuffer())))
}

/** Select a cap larger than the visible horizon, so drags can reuse the same buffer. */
export class LandCloud {
    private previous?: { level: number, lens: Camera, limit: number, points: Float32Array }
    constructor(private readonly packed: Float32Array) {}

    visible(frame: Frame, lens = camera(frame.view), reduced = false) {
        const limit = (frame.size.width < 760 ? 18000 : 42000) / (reduced ? 2 : 1)
        const level = levelFor(frame.view.zoom)
        const last = this.previous
        if (last && last.level === level && last.limit === limit) {
            const dot = last.lens.front.reduce((sum, p, i) => sum + p * lens.front[i], 0)
            if (dot > .9995 && Math.abs(Math.acos(1 / lens.distance) - Math.acos(1 / last.lens.distance)) < .027) return last.points
        }
        const horizon = Math.cos(Math.acos(1 / lens.distance) + .065)
        const [cx, cy, cz] = lens.front
        const source = this.packed
        const rows: number[] = []
        for (let i = 0; i < source.length; i += 6) {
            if (level < source[i+4] || level > source[i+5]) continue
            const x = source[i], y = source[i+1], z = source[i+2]
            if (x * cx + y * cy + z * cz < horizon) continue
            rows.push(x, y, z, source[i+3])
        }
        const total = rows.length / 4
        const n = Math.min(total, limit)
        const buffer = new Float32Array(n * 4)
        for (let i = 0; i < n; i++) {
            const j = Math.floor(total * i / n) * 4
            buffer[4*i] = rows[j]
            buffer[4*i+1] = rows[j+1]
            buffer[4*i+2] = rows[j+2]
            buffer[4*i+3] = rows[j+3] * Math.sqrt(total / n)
        }
        this.previous = {level, lens, limit, points: buffer}
        return buffer
    }
}

export const pixelRatio = () => Math.min(window.devicePixelRatio || 1, 1.5)

/** Manual navigation in the SVG fallback uses this same projection after the mask arrives. */
export function canvasLand(canvas: HTMLCanvasElement, cloud: LandCloud): Renderer | undefined {
    const ctx = canvas.getContext('2d')
    if (!ctx) return
    let last = ''
    return {
        draw(frame) {
            const {width, height} = frame.size
            const dpr = pixelRatio()
            const key = [width, height, dpr, frame.view.lat, frame.view.lon, frame.view.zoom].join('.')
            if (key === last) return
            last = key
            canvas.width = Math.round(width * dpr)
            canvas.height = Math.round(height * dpr)
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
            const lens = camera(frame.view), box = globeBox(frame.size)
            const points = cloud.visible(frame, lens)
            const paths = Array.from({length: 8}, () => new Path2D())
            for (let i = 0; i < points.length; i += 4) {
                const p = project([points[i], points[i+1], points[i+2]], lens)
                if (p.facing < .07) continue
                const y = box.y + box.radius * p.y
                if (y > height + 4) continue
                const x = box.x + box.radius * p.x
                const r = clamp(points[i+3] * box.radius * p.scale * .19, .45, 1.42)
                const path = paths[Math.min(7, Math.floor(Math.pow(p.facing, .65) * 8))]
                path.moveTo(x + r, y)
                path.arc(x, y, r, 0, Math.PI * 2)
            }
            ctx.fillStyle = '#626eac'
            paths.forEach((path, i) => {
                ctx.globalAlpha = .079 * (i + 1)
                ctx.fill(path)
            })
        },
        dispose() { canvas.width = canvas.height = 0 },
    }
}
