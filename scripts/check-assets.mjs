import { readFileSync } from 'node:fs'
import { gzipSync } from 'node:zlib'
import { fileURLToPath } from 'node:url'

process.chdir(fileURLToPath(new URL('../', import.meta.url)))
const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'))
const bytes = file => gzipSync(readFileSync(file), {level: 6}).length
const size = paths => [...paths].reduce((n, file) => n + bytes('public/build/' + file), 0)
function check(name, value, budget) {
    const kib = value / 1024
    console.log(`${name.padEnd(27)} ${kib.toFixed(1).padStart(6)} KiB gzip   limit ${budget} KiB`)
    if (kib > budget) process.exitCode = 1
}
function collect(entry, seen = new Set()) {
    const scripts = new Set(), styles = new Set()
    function add(key) {
        if (seen.has(key)) return
        seen.add(key)
        const chunk = manifest[key]
        if (!chunk) throw new Error('Missing build chunk ' + key)
        scripts.add(chunk.file)
        for (const style of chunk.css ?? []) styles.add(style)
        for (const child of chunk.imports ?? []) add(child)
    }
    add(entry)
    return {scripts,styles,seen}
}
const webgl = 'resources/js/lib/wrapped/webgl.ts'
for(const name of ['Explore', 'Share', 'Manage', 'Posts', 'Post', 'Feedback', 'Method', 'Donate', 'Wrapped']) {
    const chunks = collect(`resources/js/pages/${name}.vue`)
    if (!chunks.seen.has('resources/js/app.ts')) {
        const base = collect('resources/js/app.ts',chunks.seen)
        for(const file of base.scripts) chunks.scripts.add(file)
        for(const file of base.styles) chunks.styles.add(file)
    }
    if(chunks.seen.has(webgl)) throw new Error(name+' includes WebGL in the critical path')
    check('Initial '+name+' scripts',size(chunks.scripts),180)
    check('Initial '+name+' styles',size(chunks.styles),24)
    if(name === 'Wrapped') check('Optional WebGL',size(collect(webgl,chunks.seen).scripts),230)
}
check('Globe geometry + fallback',bytes('public/wrapped/land-v1.bin') + bytes('public/wrapped/europe-v1.svg'),90)
