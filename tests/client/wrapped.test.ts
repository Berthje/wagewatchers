import { readFileSync } from 'node:fs'
import { gzipSync } from 'node:zlib'
import { expect, describe, it } from 'vitest'
import type { Catalog, Filters, Summary } from '../../resources/js/lib/types'
import { wrapped } from '../../resources/js/copy/wrapped'
import { centres } from '../../resources/js/lib/wrapped/centres'
import { curve } from '../../resources/js/lib/wrapped/curve'
import {
    annotations, change, cleanScope, countryComparison, defaultHub, detailArea, editionLink, featuredMarks, formatBand, formatChange, hubView, localHubs,
    mapScope, markHeight, maximum, nearest, overviewView, pointChanges, visibleMarks, type Place,
} from '../../resources/js/lib/wrapped/data'
import { decodeLand } from '../../resources/js/lib/wrapped/land'
import { between, BENELUX, camera, EUROPE, globeBox, longitude, pan, pinch, project, sphere } from '../../resources/js/lib/wrapped/projection'
import { LandCloud } from '../../resources/js/lib/wrapped/renderer'

const sample: Summary = {
    p10: null, p25: 35000, p50: 42000, p75: 50000, p90: null, sample: '20–49',
    benefit_samples: {bonus: '20–49'}, benefits: {bonus: 30},
}
const places: Place[] = [
    {country:'BE', kind:'city', code:'brussels', sample:'50–99', p50:52000},
    {country:'BE', kind:'city', code:'antwerp', sample:'100–249', p50:50000},
    {country:'NL', kind:'city', code:'amsterdam', sample:'250–499', p50:62000},
    {country:'NL', kind:'city', code:'rotterdam', sample:'100–249', p50:52500},
]
const catalog = { countries: {
    BE: {label:'Belgium', currency:'EUR', cities: {brussels: {label:'Brussels', aliases:['Brussel', 'Bruxelles']}, antwerp: {label:'Antwerp'}}, regions: {brussels:'Brussels region'}},
    NL: {label:'Netherlands', currency:'EUR', cities: {amsterdam:{label:'Amsterdam'}, rotterdam:{label:'Rotterdam'}}, regions:{}},
    GB: {label:'United Kingdom', currency:'GBP', cities:{london:{label:'London', centre:[51.51,-0.13]}}, regions:{}},
} } as unknown as Catalog
const hubs = localHubs(places, catalog)
const size = { width:1280, height:420 }
const heights = Object.fromEntries(hubs.map(h => [h.id, markHeight(h, 'volume', maximum(hubs, 'volume'))]))

describe('projection and local geography', () => {
    it('places the camera focus at the centre, east on the right, and clips the far hemisphere', () => {
        for (const view of [EUROPE, BENELUX, {lat: -31, lon: 179, zoom: .5}]) {
            const lens = camera(view)
            const centre = project(sphere(view.lat, view.lon), lens)
            expect(centre.x).toBeCloseTo(0)
            expect(centre.y).toBeCloseTo(0)
            expect(centre.facing).toBeCloseTo(1)
            expect(project(sphere(view.lat, view.lon + .5), lens).x).toBeGreaterThan(0)
            expect(project(sphere(view.lat + .5, view.lon), lens).y).toBeLessThan(0)
            expect(project(sphere(-view.lat, view.lon + 180), lens).facing).toBeLessThan(0)
            const horizon = project(sphere(view.lat + Math.acos(1 / lens.distance) * 180 / Math.PI, view.lon), lens)
            expect(Math.hypot(horizon.x, horizon.y)).toBeCloseTo(1)
            expect(horizon.facing).toBeCloseTo(0)
        }
    })

    it('takes the short route across the antimeridian and clamps a large vertical drag', () => {
        const half = between({...EUROPE, lon: 179}, {...EUROPE, lon: -179}, .5)
        expect(Math.abs(half.lon)).toBeCloseTo(180)
        expect(longitude(380)).toEqual(20)
        expect(pan(EUROPE, 1, 200000, size).lat).toBe(82)
        expect(pan(EUROPE, 1, -200000, size).lat).toBe(-82)
    })

    it('shares data between the initial Europe view and Benelux zoom without rescaling height', () => {
        const europe = visibleMarks(hubs, EUROPE, size, heights)
        const benelux = visibleMarks(hubs, BENELUX, size, heights)
        expect(europe).toHaveLength(4)
        expect(benelux.map(m => m.height)).toEqual(europe.map(m => m.height))
        expect(Math.abs(benelux[0].x - benelux[1].x)).toBeGreaterThan(Math.abs(europe[0].x - europe[1].x))
        expect(visibleMarks(hubs, {...EUROPE, lon: 179}, size, heights)).toEqual([])
    })
    it('keeps the pinched city at the moving midpoint even on a narrow phone', () => {
        for (const screen of [{width:320,height:302}, {width:390,height:330}, size]) {
            const box = globeBox(screen)
            for (const hub of hubs) {
                const site = sphere(...hub.coords)
                const start = project(site, camera(EUROPE))
                const from = { x: box.x + box.radius * start.x, y: box.y + box.radius * start.y }
                const to = { x: from.x + 17, y: from.y + 21 }
                const changed = pinch(EUROPE, screen, from, to, 3.5)
                const finish = project(site, camera(changed))
                expect(box.x + box.radius * finish.x).toBeCloseTo(to.x, 6)
                expect(box.y + box.radius * finish.y).toBeCloseTo(to.y, 6)
                const reset = pinch(changed, screen, to, from, 1/3.5)
                expect(reset.lon).toBeCloseTo(EUROPE.lon, 6)
                expect(reset.lat).toBeCloseTo(EUROPE.lat, 6)
            }
        }
    })
    it('handles a gesture outside the disc and caps both directions', () => {
        for (const [factor, limit] of [[1000, 6], [0, .32]]) {
            const v = pinch(EUROPE, size, {x: 0, y: 0}, {x: 2000, y: -70}, factor)
            expect(v.zoom).toBe(limit)
            expect(Math.abs(v.lat)).toBeLessThanOrEqual(82)
            expect(Math.abs(v.lon)).toBeLessThanOrEqual(180)
        }
    })
    it('keeps the mobile overview sparse while the location list stays complete', () => {
        const mobile = {width: 480,height:350}
        const all = visibleMarks(hubs,EUROPE,mobile,heights)
        const shown = featuredMarks(all,EUROPE.zoom,mobile.width,hubs[0].id)
        expect(all).toHaveLength(4)
        expect(shown.map(m => m.code)).toEqual(['brussels','amsterdam'])
        expect(Math.abs(shown[0].x-shown[1].x)).toBeGreaterThan(24)
        for(const m of shown) {
            const original = all.find(o => o.id === m.id)!
            expect(m.foot).toBe(original.x)
            expect(m.height).toBe(original.height)
            expect(m.p50).toBe(original.p50)
            expect(nearest(shown,m.x,m.top)?.id).toBe(m.id)
            expect(nearest(shown,m.foot,m.y)?.id).toBe(m.id)
        }
        const alternate = featuredMarks(all,1,480,hubs[1].id)
        expect(alternate.map(m => m.code)).toEqual(['antwerp','amsterdam'])
    })
    it('does not overlap stems on close-up or manufacture a new value when several are colocated', () => {
        const all = visibleMarks(hubs,BENELUX,size,heights)
        const samePlace = {...all[0],id:'BE.city.example',p50:88000}
        const shown = featuredMarks([...all,samePlace], BENELUX.zoom, size.width, samePlace.id)
        expect(shown[0].id).toBe(samePlace.id)
        expect(shown[0].p50).toBe(88000)
        expect(shown.some(m => m.id === all[0].id)).toBe(false)
        expect(shown.length).toBeGreaterThan(1)
        for(let i=0; i<shown.length; i++) {
            for(const other of shown.slice(i+1)) {
                const gap = Math.max(0, Math.max(other.top,shown[i].top) - Math.min(other.y,shown[i].y))
                expect(Math.hypot(other.foot-shown[i].foot,gap)).toBeGreaterThan(16)
            }
        }
    })

    it('uses only published, known place IDs and ignores absent values', () => {
        expect(Object.keys(centres)).toHaveLength(82)
        expect(hubs[0].aliases).toContain('Bruxelles')
        expect(defaultHub(hubs, 'NL')?.name).toBe('Amsterdam')
        expect(defaultHub(hubs, 'GB')).toBeUndefined()
        expect(localHubs([{...places[0], kind:'region',sample:'20–49'}], catalog)[0].name).toBe('Brussels region')
        expect(localHubs([
            {...places[0], code:'unsupported'}, {...places[0], sample:''}, {...places[0], p50:Number.NaN},
            {...places[0], country:'US'},
        ], catalog)).toEqual([])
        expect(defaultHub([], 'BE')).toBeUndefined()
    })

    it('keeps global volume and restricts pay levels, bands and market counts to the chosen currency', () => {
        const all = localHubs([...places, {country:'GB',kind:'city',code:'london',sample:'50–99',p50:84000}], catalog)
        const edition = {countries:{BE:sample, NL:sample, GB:sample}, map_submission_band:'1,000–2,499', submission_band:'100–249'}
        const volume = mapScope(edition, catalog, all, 'GB', 'volume')
        expect(volume).toMatchObject({countries:3, submissions:'1,000–2,499', countryOnly:false, hubs:all})
        const gb = mapScope(edition, catalog, all, 'GB', 'pay')
        expect(gb).toMatchObject({countries:1, submissions:'100–249', countryOnly:true, currency:'GBP'})
        expect(gb.hubs.map(h => h.p50)).toEqual([84000])
        const eur = mapScope({...edition, submission_band:null}, catalog, all, 'BE', 'pay')
        expect(eur).toMatchObject({countries:2, currency:'EUR', submissions:null, hubs})
        expect(maximum(eur.hubs,'pay')).toBe(65000)
    })

    it('keeps the Europe band only when all published markets are included', () => {
        const edition = {countries:{BE:sample, NL:sample}, map_submission_band:'1,000–2,499', submission_band:null}
        expect(mapScope(edition, catalog, hubs, 'GB', 'pay')).toMatchObject({countries:0, hubs:[], submissions:null})
        expect(mapScope(edition, catalog, hubs, 'GB', 'volume')).toMatchObject({countries:2, hubs})
        expect(mapScope(edition, catalog, hubs, 'NL', 'pay')).toMatchObject({countries:2, submissions:'1,000–2,499', countryOnly:false})
    })

    it('brings distant places into view without marking the Benelux preset as active', () => {
        expect(detailArea('BE')).toBe('benelux')
        expect(detailArea('LU')).toBe('benelux')
        expect(detailArea('GB')).toBeNull()
        expect(overviewView(undefined, size)).toBe(EUROPE)
        expect(overviewView(hubs[0], size)).toBe(EUROPE)
        const athens = {...hubs[0], country:'GR', coords:[37.98, 23.73] as const}
        for (const viewport of [size, {width:320,height:350}]) {
            for (const view of [overviewView(athens, viewport), hubView(athens, BENELUX.zoom)]) {
                const [mark] = visibleMarks([athens], view, viewport, {[athens.id]:1})
                expect(mark.top).toBeGreaterThan(0)
                expect(mark.y).toBeLessThan(viewport.height)
            }
        }
    })

    it('decodes local geometry and budgets both initial and interactive maps', () => {
        const mask = readFileSync('public/wrapped/land-v1.bin')
        const svg = readFileSync('public/wrapped/europe-v1.svg')
        expect(gzipSync(mask).byteLength + gzipSync(svg).byteLength).toBeLessThan(90 * 1024)
        expect(svg.toString()).not.toMatch(/<script|<image|href=|foreignObject/i)
        expect(() => decodeLand(mask.subarray(1))).toThrow()
        const points = decodeLand(mask)
        expect(points.length % 6).toBe(0)
        const land = new LandCloud(points)
        for (const width of [390, 1280]) {
            for (const view of [EUROPE, BENELUX, {...BENELUX,zoom:5}]) {
                const frame = {size:{width,height:460}, view, selected:'', marks:[]}
                const visible = land.visible(frame)
                expect(visible.length / 4).toBeGreaterThan(1000)
                expect(visible.length / 4).toBeLessThanOrEqual(width === 390 ? 30000 : 80000)
                expect(land.visible(frame)).toBe(visible)
            }
        }
        const landNear = (latitude:number, longitude:number) => {
            const [a,b,c] = sphere(latitude, longitude)
            for (let i=0; i<points.length; i+=6) {
                if (Math.hypot(points[i]-a,points[i+1]-b,points[i+2]-c)<.003) return true
            }
            return false
        }
        expect(landNear(50.85, 4.35)).toBe(true)
        expect(landNear(55, 3)).toBe(false)
    })
})

describe('public encodings', () => {
    it('maps each released lower bound onto a square root scale and euros onto a linear scale', () => {
        const h = hubs[0]
        expect(markHeight(h,'volume',200)).toBeCloseTo(.5)
        expect(markHeight(h,'pay',104000)).toBeCloseTo(.5)
        expect(maximum(hubs,'pay')).toBe(65000)
        expect(maximum([], 'volume')).toBe(0)
        expect(markHeight(h,'volume',0)).toBe(0)
        expect(formatBand('1,000–2,499', 'de')).toBe('1.000–2.499')
        expect(formatBand('1,000–2,499', 'nl')).toBe('1.000–2.499')
        expect(formatBand('1,000–2,499', 'fr')).toBe('1\u202f000–2\u202f499')
        expect(formatBand('5,000+', 'en')).toBe('5,000+')
        expect(formatBand('50+', 'fr')).toBe('50+')
        expect(formatBand(null, 'en')).toBe('—')
    })

    it('supports precise tip and stem hit targets and collision-free annotations', () => {
        const marks = visibleMarks(hubs, EUROPE, size, heights)
        const mark = marks[0]
        expect(nearest(marks,mark.x,mark.top)?.id).toBe(mark.id)
        expect(nearest([mark],mark.x,mark.y - mark.height / 2)?.id).toBe(mark.id)
        expect(nearest(marks,0,0)).toBeUndefined()
        const overlay = annotations(marks, mark.id, size)
        expect(overlay.card).toBeDefined()
        const boxes = [overlay.card!, ...overlay.labels]
        boxes.forEach((box, i) => {
            expect(box.left).toBeGreaterThan(0)
            expect(box.left + box.width).toBeLessThan(size.width)
            expect(box.top).toBeGreaterThan(0)
            expect(box.top + box.height).toBeLessThan(size.height)
            for (const other of boxes.slice(0,i)) {
                expect(box.left + box.width <= other.left || other.left + other.width <= box.left
                    || box.top + box.height <= other.top || other.top + other.height <= box.top).toBe(true)
            }
        })
        expect(annotations(marks, mark.id, {...size,width:390}).card).toBeUndefined()
    })

    it('breaks a curve at gaps and never substitutes medians for hidden quartiles', () => {
        const out = curve({a:'A',b:'B',c:'C',d:'D',e:'E',withheld:'No answer'}, {
            a:sample, c:sample, d:sample, e:{...sample,p25:null,p75:null},
        })
        expect(out.points).toHaveLength(5)
        expect(out.points[1].mid).toBeNull()
        expect(out.points[4].upper).toBeNull()
        expect(out.strokes.match(/M/g)).toHaveLength(2)
        expect(out.ribbons.match(/M/g)).toHaveLength(1)
        expect(curve({},{}).strokes).toBe('')
    })

    it('trims unreleased ends, preserves interior gaps and keeps categorical medians unconnected', () => {
        const labels = {a:'A',b:'B',c:'C',d:'D',e:'E',f:'F',g:'G'}
        const groups = {b:sample,c:{...sample,p50:null},d:sample,e:sample}
        const plot = curve(labels,groups)
        expect(plot.points.map(row => row.code)).toEqual(['b','c','d','e'])
        expect(plot.points[1].value).toBeUndefined()
        expect(plot.strokes.match(/M/g)).toHaveLength(1)
        expect(plot.ribbons.match(/M/g)).toHaveLength(1)
        expect(curve(labels,groups,'categorical')).toMatchObject({strokes:'',ribbons:''})
        expect(curve(labels,{c:sample}).points).toHaveLength(1)
        expect(curve(labels,{}).points).toEqual([])
    })

    it('only compares released country medians on the selected native currency scale', () => {
        const countries = {BE:sample,GB:{...sample,p50:99000},NL:{...sample,p50:56000}}
        const rows = countryComparison(countries,catalog,'NL')
        expect(rows.map(row => [row.iso,row.median,row.width])).toEqual([['NL',56000,100],['BE',42000,75]])
        expect(countryComparison(countries,catalog,'GB')).toEqual([])
        expect(countryComparison({...countries,BE:{...sample,p50:null}},catalog,'BE')).toEqual([])
        expect(countryComparison({...countries,NL:{...sample,sample:null}},catalog,'BE')).toEqual([])
    })

    it('requires an approved change denominator, with separate percentage-point and percent displays', () => {
        expect(change(50,0)).toBeNull()
        expect(change(50,null)).toBeNull()
        expect(formatChange(change(46500,45000)!,'en')).toBe('+3.3%')
        expect(pointChanges(sample, null)).toEqual([])
        expect(pointChanges(sample, {...sample,benefit_samples:{}})).toEqual([])
        expect(pointChanges(sample, {...sample,benefits:{bonus:25,pension:50}})[0].points).toBe(5)
    })

    it('shares a clean canonical edition URL and keeps every attached comparison private', () => {
        expect(editionLink('https://example.test/en/compare?role=doctor#secret', 'nl', 2026)).toBe('https://example.test/nl/wrapped/2026')
        const root: Filters = { country:'BE', track:'employee', metric:'gross_year', include_outliers:false }
        expect(cleanScope({...root, region:'flanders', role:'doctor'})).toEqual(root)
        for (const labels of Object.values(wrapped)) expect(labels.filter(Boolean)).toHaveLength(4)
    })
})
