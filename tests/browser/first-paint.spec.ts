import { demo, expect, go, isolated, job, noOverflow, pay, review, test } from './setup'

test.describe('first paint before hydration', () => {
    test.use({ javaScriptEnabled: false, viewport: { width: 390, height: 844 } })

    test('the explorer renders its chart and browsable rows at phone width', async ({page}) => {
        await page.goto(demo + '/en/explore')
        await expect(page.locator('.static-note')).toBeVisible()
        await expect(page.locator('.salary-line strong')).toHaveText('€3,750')
        await expect(page.locator('link[rel=stylesheet][href*="Explore-"]')).toHaveCount(1)
        await expect(page.locator('#packages tbody tr')).toHaveCount(4)
        await noOverflow(page)
        await page.locator('#packages tbody a').first().click()
        await expect(page).toHaveURL(/experience=0_2/)
        await noOverflow(page)
    })

    test('the static edition exposes the location table without loading a 3D bundle', async ({page}) => {
        const downloads: string[] = []
        page.on('request', request => downloads.push(request.url()))
        await page.goto(demo + '/nl/explore')
        await page.locator('.static-note').getByRole('link',{name:'Wrapped'}).click()
        await expect(page.locator('.surface img')).toBeVisible()
        await page.locator('.notes summary').click()
        await expect(page.locator('.notes tbody tr')).toHaveCount(16)
        expect(downloads.some(url => /webgl-|land-.*\.bin/i.test(url))).toBe(false)
        await noOverflow(page)
    })

    test('control of private entries and forms requires an active script', async ({page}) => {
        for(const section of ['manage','share','feedback','compare']) {
            const response = await page.goto(isolated + '/fr/'+section)
            expect(response?.headers()['x-wagewatchers-sandbox']).toBe('ww_e2e')
            await expect(page.locator('.static-note')).toContainText('Activez JavaScript')
            await expect(page.locator('form:visible, input:visible, textarea:visible')).toHaveCount(0)
            await noOverflow(page)
        }
    })
})

test('localized stale links let a visitor start over without reflecting the query', async ({page}) => {
    await page.emulateMedia({colorScheme:'dark'})
    const response = await page.goto(isolated+'/de/compare?role=no-such-role')
    expect(response?.status()).toBe(400)
    await expect(page.locator('html')).toHaveAttribute('lang','de')
    await expect(page.locator('body')).not.toContainText('no-such-role')
    await page.getByRole('link',{name:'Gehälter ansehen'}).click()
    await expect(page).toHaveURL(isolated+'/de/explore')
})

test.describe('language fallback', () => {
    test.use({locale:'es-ES'})
    test('a neutral URL keeps a valid public scope when choosing a language in the browser', async ({page}) => {
        await page.addInitScript(() => Object.defineProperty(navigator,'languages',{value:['nl-BE','en']}))
        await page.goto(demo+'/explore?country=NL&by=age&unknown=private-value#packages')
        await expect(page).toHaveURL(/\/nl\/explore\?.*#packages$/)
        const pageUrl = new URL(page.url())
        expect(pageUrl.searchParams.get('country')).toBe('NL')
        expect(pageUrl.searchParams.get('by')).toBe('age')
        expect(pageUrl.searchParams.has('unknown')).toBe(false)
        await expect(page.locator('html')).toHaveAttribute('lang','nl')
    })
})

test('sharing and comparing remain private when opened via an explicitly selected locale', async ({page}) => {
    await go(page,'/fr/compare')
    await expect(page.locator('html')).toHaveAttribute('lang','fr')
    const response = await page.request.get(isolated+'/fr/compare')
    expect(response.headers()['cache-control']).toContain('no-store')
    expect(response.headers()['x-robots-tag']).toContain('noindex')
})

test('a same-origin write sends no private path or filters as a referrer', async ({page}) => {
    await go(page,'/en/compare?country=BE&sector=manufacturing')
    await job(page)
    await pay(page)
    const request = page.waitForRequest(r => r.url() === isolated+'/api/preview')
    await review(page)
    const call = await request
    expect(await call.headerValue('origin')).toBe(isolated)
    expect([null, isolated+'/']).toContain(await call.headerValue('referer'))
})
