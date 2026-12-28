import AxeBuilder from '@axe-core/playwright'
import { test, expect, go, job, pay, review, noOverflow } from './setup'
import type { Page } from '@playwright/test'

async function audit(page: Page, listbox = false) {
    await page.evaluate(() => document.fonts.ready)
    // A modal listbox intentionally hides the document heading and landmarks.
    // Keep every WCAG rule active. Check document best practices on the full page.
    const tags = ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']
    if (!listbox) tags.push('best-practice')
    const result = await new AxeBuilder({page}).withTags(tags).analyze()
    const issues = result.violations.map(v => ({
        rule:v.id, nodes:v.nodes.slice(0,4).map(n => [String(n.target),n.failureSummary?.slice(0,154)])
    }))
    expect.soft(issues).toEqual([])
}
for (const mode of ['light','dark'] as const) {
    test(mode + ' accessible browsing, filtering and menu controls', async ({page}) => {
        await page.emulateMedia({colorScheme:mode, reducedMotion:'reduce'})
        if(mode==='dark') await page.setViewportSize({width:390,height:844})
        await go(page,'/en/explore')
        await expect(page.locator('.first-group h2')).toHaveText('No public comparison yet')
        await audit(page)
        await go(page,'/en/explore?country=BE',true)
        await audit(page)
        await page.getByRole('combobox',{name:'Work arrangement'}).click()
        await expect(page.locator('.track-list')).toBeVisible()
        await expect(page.locator('header.topbar')).toHaveAttribute('inert','')
        await audit(page,true)
        await page.keyboard.press('Escape')
        await expect(page.locator('header.topbar')).not.toHaveAttribute('inert','')
        await page.locator('.open-filter').click()
        await expect(page.getByRole('dialog')).toBeVisible()
        await audit(page)
        await page.keyboard.press('Escape')
        await page.locator('tbody a').first().click()
        await expect(page.getByRole('dialog')).toBeVisible()
        await audit(page)
    })
    test(mode + ' accessible form and receipt', async ({page}) => {
        await page.emulateMedia({colorScheme:mode, reducedMotion:'reduce'})
        if(mode==='dark') await page.setViewportSize({width:360,height:814})
        await go(page,'/en/share')
        await audit(page)
        await job(page)
        await pay(page)
        await noOverflow(page)
        await audit(page)
        await review(page)
        await expect(page.locator('.share-consent')).toBeVisible()
        await noOverflow(page)
        await audit(page)
        await page.locator('.optional-tools button').first().click()
        await expect(page.getByRole('dialog')).toBeVisible()
        await audit(page)
    })
    test(mode + ' accessible private and information pages', async ({page}) => {
        await page.emulateMedia({colorScheme:mode, reducedMotion:'reduce'})
        if(mode==='dark') await page.setViewportSize({width:390,height:844})
        for(const section of ['manage','feedback','method','donate']) {
            await go(page,'/en/'+section)
            if(section==='manage') await expect(page.locator('.key-gate')).toBeVisible()
            await audit(page)
        }
    })
    test(mode + ' accessible annual report', async ({page}) => {
        await page.emulateMedia({colorScheme:mode, reducedMotion:'reduce'})
        if(mode==='dark') await page.setViewportSize({width:390,height:844})
        await go(page,'/en/explore',true)
        const path = await page.locator('nav.tabs a').last().getAttribute('href')
        await go(page,path!,true)
        await expect(page.locator('.rocker')).toBeVisible()
        await audit(page)
    })
}
