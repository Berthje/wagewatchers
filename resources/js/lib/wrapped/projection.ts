export type View = { lat: number, lon: number, zoom: number }
export type Size = { width: number, height: number }
export type Point3 = readonly [number, number, number]
export type Surface = { x: number, y: number, facing: number, scale: number }
export const RAD = Math.PI / 180
export const EUROPE: View = { lat: 43.7, lon: 7.2, zoom: 1 }
export const BENELUX: View = { lat: 49.35, lon: 5.3, zoom: 3.45 }
export const MIN_ZOOM = 0.32
export const MAX_ZOOM = 6
export const clamp = (n: number, low: number, high: number) => Math.min(high, Math.max(low, n))
export const longitude = (lon: number) => ((lon + 180) % 360 + 360) % 360 - 180

export function globeBox({width, height}: Size) {
    const radius = Math.min(width * (width <= 560 ? .65 : .47), height * 1.015)
    return { x: width / 2, y: radius + height * .023, radius }
}

export function sphere(lat: number, lon: number): Point3 {
    const phi = lat * RAD, lambda = lon * RAD, c = Math.cos(phi)
    return [c * Math.sin(lambda), Math.sin(phi), c * Math.cos(lambda)]
}

/** A perspective camera looks along the local normal. The visible limb is tangent to the unit sphere. */
export function camera(view: View) {
    const phi = view.lat * RAD, lambda = view.lon * RAD
    const a = Math.cos(lambda), b = Math.sin(lambda), c = Math.cos(phi), d = Math.sin(phi)
    const distance = 1 + .132 / (view.zoom * view.zoom)
    return {
        east: [a, 0, -b] as Point3,
        north: [-b * d, c, -a * d] as Point3,
        front: [b * c, d, a * c] as Point3,
        distance,
        focal: Math.sqrt(distance * distance - 1),
    }
}
export type Camera = ReturnType<typeof camera>

export function project(p: Point3, c: Camera): Surface {
    const dot = (v: Point3) => v[0] * p[0] + v[1] * p[1] + v[2] * p[2]
    const z = dot(c.front)
    const scale = c.focal / (c.distance - z)
    const facing = (c.distance * z - 1) / Math.sqrt(c.distance ** 2 + 1 - 2 * c.distance * z)
    return { x: scale * dot(c.east), y: -scale * dot(c.north), facing, scale }
}

export function pan(view: View, dx: number, dy: number, size: Size): View {
    const c = camera(view)
    const degree = (c.distance - 1) / (c.focal * globeBox(size).radius * RAD)
    return {
        lon: longitude(view.lon - dx * degree / Math.max(.25, Math.cos(view.lat * RAD))),
        lat: clamp(view.lat + dy * degree, -82, 82), zoom: view.zoom,
    }
}

export function between(a: View, b: View, progress: number): View {
    return {
        lat: a.lat + (b.lat - a.lat) * progress,
        lon: longitude(a.lon + longitude(b.lon - a.lon) * progress),
        zoom: a.zoom * Math.pow(b.zoom / a.zoom, progress),
    }
}
