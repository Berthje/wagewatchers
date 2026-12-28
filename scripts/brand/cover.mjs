// Static, data-free layer of the Wrapped share card. Node 24+ and Playwright Chromium.
import { readFile, writeFile } from 'node:fs/promises'
import { chromium } from '@playwright/test'
import { decodeLand } from '../../resources/js/lib/wrapped/land.ts'
import { camera, project } from '../../resources/js/lib/wrapped/projection.ts'

const points = decodeLand(await readFile('public/wrapped/land-v1.bin'))
const cam = camera({ lat: 50.2, lon: 8, zoom: .95 })
const radius = 326
const dots = []
for (let i = 0; i < points.length; i += 6) {
    if (points[i + 4] > 1 || points[i + 5] < 1) continue
    const { x, y, facing, scale } = project([points[i], points[i+1], points[i+2]], cam)
    if (facing <= 0) continue
    dots.push([x * radius, y * radius, radius * scale * points[i+3] * .312, facing])
}
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || undefined })
try {
    const page = await browser.newPage()
    const base64 = await page.evaluate(({dots, r}) => {
        const c = document.createElement('canvas')
        c.width = 3600
        c.height = 1890
        const ctx = c.getContext('2d')
        ctx.scale(3,3)
        function gradient(x, y, radius, ...stops) {
            const g = ctx.createRadialGradient(x, y, 0, x, y, radius)
            stops.forEach((s,i) => g.addColorStop(i / (stops.length - 1), s))
            return g
        }
        ctx.fillStyle = '#fcfcff'
        ctx.fillRect(0,0,1200,630)
        for (const [x,y,size,color] of [[120,710,580,'#d9edff'],[585,565,515,'#d5c6ff'],[565,-130,452,'#efe7ff'],
                [1035,120,570,'#a8f4ec'], [1220,610,530,'#ffd3c7']]) {
            ctx.fillStyle = gradient(x,y,size,color,color+'00')
            ctx.fillRect(0,0,1200,630)
        }
        ctx.translate(969,383)
        function circle(x,y,radius,fill) {
            ctx.beginPath()
            ctx.arc(x,y,radius,0,2*Math.PI)
            ctx.fillStyle = fill
            ctx.fill()
        }
        ctx.save()
        ctx.shadowBlur = 125
        ctx.shadowColor = '#685fc93d'
        circle(0,0,r,gradient(-45,-78,r+100,'#fcfcff','#faf9ff','#ebedff','#c4c6ff'))
        ctx.restore()
        circle(0,0,r,gradient(173,-258,365,'#cbf3f5b0','#ffffff00'))
        circle(0,0,r,gradient(-191,196,384,'#efd4ffd9','#ffffff00'))
        for (const [x,y,size,z] of dots) {
            ctx.globalAlpha = Math.pow(z,.8) * .85
            circle(x,y,Math.max(.4,size),y < -100 ? '#6166be' : '#6551bb')
        }
        ctx.globalAlpha = 1
        ctx.lineWidth = 2
        for (const [rad,color] of [[r,'#ffffff'],[r+13,'#ffffff85'],[r+41,'#ffffff6b']]) {
            ctx.beginPath()
            ctx.arc(0,0,rad,0,2*Math.PI)
            ctx.strokeStyle = color
            ctx.stroke()
        }
        function glint(x,y,r) {
            ctx.save()
            ctx.translate(x,y)
            ctx.fillStyle = '#ffffff'
            ctx.beginPath()
            ctx.moveTo(0,-r)
            for(let i=0;i<4;i++) {
                ctx.bezierCurveTo(.12*r,-.23*r,.23*r,-.12*r,r,0)
                ctx.rotate(Math.PI/2)
            }
            ctx.fill()
            ctx.restore()
        }
        glint(-287,-211,25)
        glint(-316,-193,9)
        glint(95,-321,17)
        glint(-290,179,13)
        const out = document.createElement('canvas')
        out.width = 1200
        out.height = 630
        const target = out.getContext('2d')
        target.imageSmoothingQuality = 'high'
        target.drawImage(c,0,0,1200,630)
        return out.toDataURL('image/webp',.94).split(',')[1]
    }, { dots, r: radius })
    await writeFile('resources/brand/cover.webp', Buffer.from(base64,'base64'))
} finally {
    await browser.close()
}
