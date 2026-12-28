// Start the isolated Docker Desktop stack on a clean checkout. Only the demo
// service may build fictional data. Existing databases and .env are retained.
import { randomBytes } from 'node:crypto'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { spawnSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { parseEnv } from 'node:util'

process.chdir(fileURLToPath(new URL('../', import.meta.url)))
const check = process.argv.includes('--check')
const npmPath = process.env.npm_execpath
if (!npmPath) throw new Error('Run using npm run local or npm run local:check.')
if (Number(process.versions.node.split('.')[0]) < 24) throw new Error('Use Node 24 or newer.')

function run(executable, args) {
    const result = spawnSync(executable,args,{ stdio:'inherit',windowsHide:true })
    if (result.error) throw result.error
    if (result.status !== 0) process.exit(result.status ?? 1)
}
const npm = (...args) => run(process.execPath,[npmPath,...args])
const compose = (...args) => run('docker',['compose','-f','compose.yaml','--profile','ssr','--profile','preview',
    ...(check ? ['--profile','e2e'] : []),...args])
const php = (...args) => compose('exec','-T','php',...args)
const key = () => 'base64:' + randomBytes(32).toString('base64')
const password = () => randomBytes(32).toString('hex')

if (!existsSync('.env')) {
    const env = readFileSync('.env.example','utf8')
        .replace(/^APP_KEY=$/m, 'APP_KEY='+key())
        .replace(/^OWNERSHIP_KEY=$/m,'OWNERSHIP_KEY='+key())
        .replace(/^DB_PASSWORD=$/m,'DB_PASSWORD='+password())
        .replace(/^REDIS_PASSWORD=$/m,'REDIS_PASSWORD='+password())
        .replace(/^INERTIA_SSR_ENABLED=false$/m,'INERTIA_SSR_ENABLED=true')
    writeFileSync('.env',env,{flag:'wx',mode:0o600})
    console.log('Created private local settings. Keep this file when reusing your volumes.')
}

const env = parseEnv(readFileSync('.env','utf8'))
if(env.APP_ENV !== 'local' || env.DB_URL || env.DB_CONNECTION !== 'pgsql' || env.DB_HOST !== 'postgres'
    || env.DB_DATABASE !== 'wagewatchers' || env.REDIS_HOST !== 'redis' || env.WW_PREVIEW !== 'false'
    || env.INERTIA_SSR_ENABLED !== 'true' || env.INERTIA_SSR_URL !== 'http://ssr:13714'
    || !env.APP_KEY || !env.OWNERSHIP_KEY || env.APP_KEY === env.OWNERSHIP_KEY || !env.DB_PASSWORD || !env.REDIS_PASSWORD
    || existsSync('bootstrap/cache/config.php') || existsSync('public/hot')) {
    throw new Error('This helper is for the default local development stack. Check .env, stop Vite and clear cached Laravel configuration before running it.')
}
if(check && [env.WW_PORT || '8174',env.WW_DEMO_PORT || '8175'].join(',') !== '8174,8175') {
    throw new Error('Browser tests use the default loopback ports.')
}

compose('config','--quiet')
npm('ci','--ignore-scripts','--no-audit','--no-fund')
compose('up','-d','--build','--wait','php')
php('composer','install','--prefer-dist','--no-progress','--no-interaction')
npm('run','build:ssr')
npm('run','check:assets')
compose('up','-d','--no-build','--wait','--force-recreate','ssr')
compose('up','-d','--no-build','--wait','demo-php',...(check ? ['e2e-php'] : []))
for (const name of ['php','demo-php',...(check ? ['e2e-php'] : [])]) {
    compose('exec','-T',name,'php','artisan','migrate','--no-interaction')
}
compose('exec','-T','demo-php','php','-d','memory_limit=768M','artisan','wagewatchers:preview')
compose('up','-d','--no-build','--wait','proxy','demo-proxy',...(check ? ['e2e-proxy'] : []))
php('php','artisan','inertia:check-ssr')
console.log('Local application   http://127.0.0.1:'+(env.WW_PORT || '8174')+'/en/explore')
console.log('Fictional preview   http://127.0.0.1:'+(env.WW_DEMO_PORT || '8175')+'/en/explore')
if (check) {
    php('composer','validate','--strict')
    php('vendor/bin/pint','--test')
    php('vendor/bin/pest','--compact')
    npm('run','typecheck')
    npm('test')
    npm('run','test:e2e')
}
