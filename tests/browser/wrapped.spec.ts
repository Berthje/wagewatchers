import type { Page } from '@playwright/test'
import { test, expect, go, demo, noOverflow, select } from './setup'

async function edition(page: Page) {
    await go(page, '/en/explore', true)
    const path = await page.locator('nav.tabs a').last().getAttribute('href')
    expect(path).toMatch(/^\/en\/wrapped\/\d{4}$/)
    await go(page, path!, true)
    return path!
}

async function clearLabels(page: Page) {
    const labels = await page.locator('.stage .hub, .readout.floating').evaluateAll(nodes =>
        nodes.map(n => n.getBoundingClientRect().toJSON()))
    for (const [i,a] of labels.entries()) {
        expect(a.left).toBeGreaterThanOrEqual(0)
        expect(a.right).toBeLessThanOrEqual(page.viewportSize()!.width)
        for(const b of labels.slice(i+1)) {
            expect(a.right <= b.left || a.left >= b.right || a.top >= b.bottom || a.bottom <= b.top).toBe(true)
        }
    }
}

for(const width of [320,480,1440]) {
    test('a sparse Europe view keeps every released city accessible at '+width+'px', async ({page}) => {
        await page.setViewportSize({width, height: 900})
        await page.emulateMedia({reducedMotion:'reduce', colorScheme:width === 480 ? 'dark' : 'light'})
        await edition(page)
        await expect(page.locator('.rocker')).toBeVisible()
        const points = page.locator('svg.marks > g > g')
        const counters = page.locator('.atlas .numbers')
        const totals = await counters.innerText()
        await expect(points).toHaveCount(2)
        await expect(page.locator('.stage .hub, .readout.floating .city')).toHaveText(['Amsterdam','Brussels'])
        await clearLabels(page)
        await page.getByRole('button',{name:'Benelux',exact:true}).click()
        await expect.poll(() => points.count()).toBeGreaterThan(2)
        expect(await points.count()).toBeLessThanOrEqual(width <= 480 ? 5 : 10)
        await clearLabels(page)
        await page.getByRole('button',{name:'Median pay',exact:true}).click()
        await expect(page.locator('.legend')).toContainText('€')
        expect(await counters.innerText()).toBe(totals)
        await page.locator('.find-place button').first().click()
        await page.locator('.find-input input').fill('Ghent')
        await page.keyboard.press('Enter')
        await expect(page.locator('.readout .city')).toHaveText('Ghent')
        const amount = await page.locator('.readout b').innerText()
        await page.locator('.notes summary').click()
        const places = page.locator('.notes tbody tr')
        await expect(places).toHaveCount(16)
        await expect(places.filter({hasText:'Ghent'}).locator('td').first()).toHaveText(amount)
        await page.locator('.notes tbody button').filter({hasText:'Utrecht'}).click()
        await expect(page.locator('.readout .city')).toHaveText('Utrecht')
        await expect(page.locator('.hit')).toBeFocused()
        await page.keyboard.press('Home')
        await expect(points).toHaveCount(2)
        await noOverflow(page)
    })
}

test('the edition still works when interactive geography is unavailable', async ({page}) => {
    await page.route('**/wrapped/land*.bin',route => route.abort())
    await edition(page)
    await expect(page.locator('.surface img')).toBeVisible()
    await expect(page.getByRole('button',{name:'Benelux',exact:true})).toBeDisabled()
    await page.locator('.notes summary').click()
    await page.locator('.notes tbody button').filter({hasText:'Leuven'}).click()
    await expect(page.locator('.readout .city')).toHaveText('Leuven')
    await expect(page.locator('.readout .basis')).toContainText('Median annual gross')
})

test('changing country replaces the active place and clears the pay map for an unpublished currency', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'})
    await edition(page)
    await expect(page.locator('.readout .city')).toHaveText('Brussels')
    await select(page,'Country','Netherlands')
    await expect(page.locator('.readout .city')).toHaveText('Amsterdam')
    await page.getByRole('button',{name:'Median pay',exact:true}).click()
    await expect(page.locator('.legend')).toContainText('EUR')
    await select(page,'Country','United Kingdom')
    await expect(page).toHaveURL(/country=GB/)
    await expect(page.locator('.masthead .intro')).toContainText('Europe')
    await expect(page.locator('.stage .notice')).toContainText('GBP')
    await expect(page.locator('.readout, .atlas .numbers, .atlas .notes')).toHaveCount(0)
    await expect(page.locator('nav.tabs a[href*="/compare"]')).toHaveAttribute('href',/country=GB/)
    await page.getByRole('button',{name:'Volume',exact:true}).click()
    await expect(page.locator('.atlas .numbers')).toBeVisible()
    await expect(page.locator('.readout')).toHaveCount(0)
    await expect(page.locator('.stage .hub[aria-pressed=true]')).toHaveCount(0)
    await page.reload()
    await expect(page.locator('.stories .empty')).toContainText('United Kingdom')
    await expect(page.locator('.stage .hub')).toHaveCount(2)
    await expect(page.locator('.readout')).toHaveCount(0)
    await noOverflow(page)
})

test('a sparse edition compares released peers and only plots the span of published experience groups', async ({page}) => {
    await go(page, '/en/explore', true)
    const link = page.locator('nav.tabs a[href*="/wrapped/"]')
    await page.route(demo + await link.getAttribute('href'), async route => {
        const response = await route.fetch()
        const json = await response.json()
        const report = json.props.report
        const be = report.countries.BE
        report.tracks = {employee:{...be,metric:'gross_year',previous:null,change_percent:null}}
        report.countries.GB = {...be,p50:97000}
        report.by_experience = {'0_2':be,'3_5':be,'11_14':be,'15_19':be}
        report.by_education = report.by_age = {}
        report.work_pairs = []
        report.previous = report.change_percent = null
        await route.fulfill({response,json})
    })
    await link.click()
    await expect(page.locator('.country-pay dt')).toHaveText(['Belgium','Netherlands'])
    await expect(page.locator('.country-pay')).not.toContainText('£')
    await expect(page.locator('.sample-size')).toBeVisible()
    await expect(page.locator('.stories .arrangements, .plot-title button')).toHaveCount(0)
    await expect(page.getByRole('heading',{name:'Pay by experience'})).toBeVisible()
    await expect(page.locator('.plot .dot')).toHaveCount(4)
    await expect(page.locator('.bands tbody tr')).toHaveCount(5)
    await expect(page.locator('.bands tbody tr').nth(2)).toContainText('Not published')
    await expect(page.locator('.stories .chapter table:not(.bands):not(details table)')).toHaveCount(0)
    await noOverflow(page)
    await page.setViewportSize({width:320,height:780})
    await noOverflow(page)
})

test.describe('touch exploration', () => {
    test.use({hasTouch:true,viewport:{width:390,height:850},reducedMotion:'reduce'})
    test('a tap selects the city and the map gives back page scrolling on exit', async ({page}) => {
        await edition(page)
        const hit = page.locator('.hit')
        await expect(hit).toHaveCSS('touch-action','pan-y')
        await page.locator('.hub').filter({hasText:'Amsterdam'}).tap()
        await expect(page.locator('.readout .city')).toHaveText('Amsterdam')
        await page.locator('.interact').tap()
        await expect(hit).toHaveCSS('touch-action','none')
        await page.locator('.interact').tap()
        await expect(hit).toHaveCSS('touch-action','pan-y')
        await noOverflow(page)
    })
    test('two fingers zoom into Brussels without moving its base off screen', async ({page,browserName}) => {
        test.skip(browserName !== 'chromium', 'Native multi-touch input requires a Chromium DevTools session.')
        await edition(page)
        await page.locator('.interact').tap()
        const session = await page.context().newCDPSession(page)
        const marks = page.locator('svg.marks > g > g')
        const base = () => marks.first().locator('circle').first().evaluate(n => {
            const b = n.getBoundingClientRect()
            return {x: b.left + b.width/2, y: b.top + b.height/2}
        })
        const {x,y} = await base()
        for (let r=32; r<=112; r+=8) {
            await session.send('Input.dispatchTouchEvent',{
                type:r===32 ? 'touchStart' : 'touchMove',
                touchPoints:[{x:x-r,y,id:1},{x:x+r,y,id:2}],
            })
        }
        await session.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]})
        await session.detach()
        await expect.poll(() => marks.count()).toBeGreaterThan(2)
        expect(await marks.count()).toBeLessThanOrEqual(5)
        const after = await base()
        expect(Math.hypot(after.x-x,after.y-y)).toBeLessThan(2)
        await expect(page.locator('.readout .city')).toHaveText('Brussels')
        await expect(page.getByRole('button',{name:'Benelux'})).toHaveAttribute('aria-pressed','true')
        await clearLabels(page)
    })
})

test('only the current edition is shareable, without filters or an archive selector', async ({page}) => {
    await page.addInitScript(() => Object.defineProperty(navigator,'share',{value:undefined}))
    const path = await edition(page)
    await page.getByRole('button',{name:'Freelancers',exact:true}).click()
    await page.locator('.arrangements button').first().click()
    await expect(page).toHaveURL(/track=freelance_sole_trader/)
    await expect(page).toHaveURL(/metric=day_rate/)
    await page.locator('.masthead .share').click()
    await expect(page.getByRole('dialog').locator('input[type=url]')).toHaveValue(demo+path)
    await page.keyboard.press('Escape')
    await expect(page.locator('.headline .year')).toHaveText(path.slice(-4))
    await expect(page.locator('.headline button, .headline [role=combobox]')).toHaveCount(0)
    const previous = String(Number(path.slice(-4))-1)
    const old = demo+'/en/wrapped/'+previous
    for (const url of [old, old+'/card.png', demo+'/wrapped/'+previous]) {
        expect((await page.request.get(url,{maxRedirects:0})).status()).toBe(404)
    }
    await expect(page).toHaveURL(/track=freelance_sole_trader/)
    await noOverflow(page)
})

test('a suspended report retires its sharing dialog and metadata on wake', async ({page}) => {
    await page.addInitScript(() => Object.defineProperty(navigator,'share',{value:undefined}))
    await go(page, '/nl/explore', true)
    const link = page.locator('nav.tabs a[href*="/wrapped/"]')
    const path = await link.getAttribute('href')
    // Give only this fictional Inertia response a short clock. The preview itself stays available.
    const cutoff = Date.now() + 120_000
    await page.route(demo + path, async route => {
        const response = await route.fetch()
        const json = await response.json()
        json.props.editionEndsAt = cutoff
        await route.fulfill({response, json})
    })
    await link.click()
    await expect(page.locator('meta[property="og:image"]')).toHaveAttribute('content', demo + path + '/card.png')
    await page.locator('.masthead .share').click()
    await expect(page.getByRole('dialog')).toBeVisible()
    await page.evaluate(end => {
        Date.now = () => end
        document.dispatchEvent(new Event('visibilitychange'))
    }, cutoff)
    await expect(page).toHaveURL(demo + '/nl/explore')
    await expect(page.locator('.salary-line')).toBeVisible()
    await expect(page.locator('.edition, [role=dialog], meta[property="og:image"]')).toHaveCount(0)
})
