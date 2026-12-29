import { test as base, expect, type Page } from '@playwright/test'

export { expect }
export const demo = 'http://127.0.0.1:8175'
export const isolated = 'http://127.0.0.1:8176'
export const test = base.extend<{ checked: void }>({
    checked: [async ({page,request},use) => {
        const response = await request.get(isolated+'/up')
        if (!response.ok() || response.headers()['x-wagewatchers-sandbox'] !== 'ww_e2e') {
            throw new Error('Tests require the dedicated e2e profile with ww_e2e on the loopback interface.')
        }
        const issues: string[] = []
        page.on('pageerror', e => issues.push(e.name))
        page.on('console', e => {
            if (e.text().includes('Hydration') || e.text().includes('Vue warn')) issues.push('Vue render error')
        })
        await use()
        expect(issues).toEqual([])
    },{auto:true}],
})
export async function go(page: Page, path: string, preview = false) {
    const response = await page.goto((preview ? demo : isolated) + path)
    expect(response?.ok()).toBe(true)
    if (!preview) expect(response!.headers()['x-wagewatchers-sandbox']).toBe('ww_e2e')
    await page.waitForFunction(() => '__vue_app__' in (document.getElementById('app') || {}))
    await page.evaluate(() => document.fonts.ready)
}
export async function select(page: Page, name: string, text: string) {
    await page.getByRole('combobox',{name,exact:true}).click()
    await page.getByRole('option',{name:text,exact:true}).click()
}
export async function role(page: Page, title: string) {
    await page.locator('button[aria-label^="Role · "]').first().click()
    await page.locator('.find-input input').fill(title)
    await page.keyboard.press('Enter')
    // Enter can wait for the extended catalogue. Moving focus to the region
    // before selection completes dismisses the popover and cancels that choice.
    await expect(page.locator('.find-input input')).toBeHidden()
}
export async function job(page: Page, track?: string, country = 'Belgium', title = 'Process operator') {
    if(country !== 'Belgium') await select(page,'Country of work',country)
    if(track) await select(page,'Work arrangement',track)
    await role(page,title)
    await select(page,'Region',country === 'Belgium' ? 'Flanders' : 'North Holland')
    await page.locator('[name=experience_years]').fill('4')
    await page.locator('[name=age_years]').fill('28')
    await select(page,'Education','Bachelor’s degree')
    await page.getByRole('button',{name:'Continue',exact:true}).click()
    await expect(page.locator('.date-row')).toBeVisible()
}
export async function pay(page: Page, amount = '4100', includeNet = true) {
    await page.getByLabel('Gross base pay',{exact:true}).fill(amount)
    await page.getByRole('button',{name:'38',exact:true}).click()
    if(!includeNet) return
    await page.locator('.net-head').click()
    await page.getByRole('button',{name:'Bank deposit',exact:true}).click()
    await page.getByLabel('Full monthly bank deposit',{exact:true}).fill('3.100,00')
    await page.getByLabel('Net allowances & expenses',{exact:true}).fill('100')
    await page.getByLabel('Mobility budget paid to you',{exact:true}).fill('300')
    await page.locator('.deductions .zero').last().click()
    await expect(page.locator('.receipt strong')).toHaveText('€2,700')
}
export async function review(page: Page) {
    await page.getByRole('button',{name:'See my comparison'}).click()
    await expect(page.locator('.job-review')).toBeVisible()
}
export async function create(page: Page, amount: string, title?: string) {
    await go(page,'/en/share')
    await job(page,undefined,'Belgium',title)
    await pay(page, amount)
    await review(page)
    await page.locator('.share-consent input[type=checkbox]').first().check()
    await page.locator('.share-consent input[type=checkbox]').last().check()
    const creation = page.waitForResponse(r => r.url() === isolated+'/api/entries' && r.request().method() === 'POST')
    await page.locator('.share-consent button[type=submit]').click()
    const created = await creation
    expect(created.status()).toBe(201)
    const key = (await created.json()).recovery_key
    expect(typeof key === 'string' && key.length > 30).toBeTruthy()
    await page.locator('.ack button').click()
    await expect(page.locator('.ack')).toHaveCount(0)
    await noStoredProof(page,key)
    return key as string
}
export async function noStoredProof(page: Page, key: string) {
    const leaked = await page.evaluate(s =>
        [JSON.stringify(history.state), JSON.stringify(localStorage),JSON.stringify(sessionStorage),location.href,document.body.innerText]
            .some(value => value?.includes(s)), key)
    expect(leaked).toBe(false)
}
export async function removeEntry(page: Page) {
    await go(page,'/en/manage')
    await page.getByRole('button',{name:'Delete entire history'}).click()
    await page.getByRole('dialog').getByRole('checkbox').check()
    await page.getByRole('dialog').locator('.btn.danger').click()
    await expect(page.locator('.key-gate')).toBeVisible()
}
export async function noOverflow(page: Page) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
    expect(overflow).toBeLessThanOrEqual(1)
}
