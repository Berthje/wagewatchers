import { test, expect, go, job, pay, review, select, noOverflow } from './setup'

const protectedGroup = {
    sample:'50+', median_band:[4000,4400], p10:null, p25:null, p50:null, p75:null, p90:null,
    benefits:{}, benefit_samples:{}, benefit_ranges:{meal_vouchers:[75,100],eco_vouchers:[50,75]},
}
const ordinaryGroup = {
    sample:'50–99', p10:3100, p25:3700, p50:4100, p75:4900, p90:5400,
    benefits:{}, benefit_samples:{},
}

test('a protected median has two limits and can be compared with a regular result on mobile', async ({page}) => {
    await page.setViewportSize({width:320,height:810})
    await go(page,'/en/explore?country=BE',true)
    await page.route('**/en/explore?country=BE*',async route => {
        const response = await route.fetch()
        const payload = await response.json()
        const props = payload.props
        Object.assign(props.report,protectedGroup,{
            available:true, by_experience:{'0_2':protectedGroup,'3_5':ordinaryGroup},
        })
        props.by = 'experience'
        props.axes = ['experience']
        props.rows = {
            '0_2':{...protectedGroup,filters:{...props.report.filters,experience:'0_2'}},
            '3_5':{...ordinaryGroup,filters:{...props.report.filters,experience:'3_5'}},
        }
        await route.fulfill({response,json:payload})
    })
    await select(page,'Sector','IT and technology')
    await expect(page.locator('.salary-line strong')).toHaveText('€4,000 – €4,400')
    await expect(page.locator('.median-prism')).toContainText('up to nine')
    await expect(page.locator('.dist')).toHaveCount(0)
    await expect(page.locator('.range').first().locator('.mini b')).toHaveCount(0)
    await expect(page.locator('.range').first().locator('.mini .band')).toBeVisible()
    await noOverflow(page)
    await page.locator('.group-actions button').click()
    const detail = page.getByRole('dialog')
    await expect(detail.locator('.profile-body')).toContainText('Anonymous group')
    await expect(detail.locator('.benefit-list li')).toHaveCount(2)
    await expect(detail.locator('.benefit-list li').first()).toContainText('75–100%')
    await expect(detail.locator('.benefit-list li').first()).toContainText('50+')
    await expect(detail.locator('.benefit-list li').last()).toContainText('50–75%')
    await expect(detail.locator('.profile-body')).toContainText('Blanks are left out')
    await expect(detail.locator('.profile-body')).not.toContainText('87.5%')
    await noOverflow(page)
    await page.keyboard.press('Escape')
    await expect(detail).toHaveCount(0)
    const list = page.locator('#packages')
    await list.locator('thead .col-p50 button').click()
    const rows = list.locator('tbody tr')
    await expect(rows.first().locator('.col-p50 b')).toHaveText('€4,100')
    await expect(rows.last().locator('.col-p50 b')).toHaveText('€4,000 – €4,400')
    for (const row of await rows.all()) {
        await row.getByRole('checkbox').focus()
        await page.keyboard.press('Space')
    }
    await page.locator('.comparison-line .btn').click()
    const dialog = page.getByRole('dialog',{name:'Compare groups'})
    await expect(dialog).toContainText('€4,000 – €4,400')
    await expect(dialog).not.toContainText('Difference in medians')
    await expect(dialog).not.toContainText('€4,200')
    await noOverflow(page)
    await page.keyboard.press('Escape')
    await expect(page.locator('.comparison-line .btn')).toBeFocused()
})

test('private review inside a protected median range has neither a rank nor a direction', async ({page}) => {
    await page.setViewportSize({width:360,height:800})
    await page.route('**/api/peers',route => route.fulfill({json:{...protectedGroup,available:true,alternatives:[]}}))
    await go(page,'/en/compare')
    await job(page)
    await pay(page,'4100',false)
    await review(page)
    const peers = page.locator('.peers')
    await expect(peers).toContainText('€4,000 – €4,400')
    await expect(peers.locator('.difference')).toHaveText('Your pay is within the median range.')
    await expect(peers.locator('.difference svg,.pay-scale')).toHaveCount(0)
    await expect(peers).not.toContainText('Your band')
    await expect(peers).not.toContainText('€4,200')
    await noOverflow(page)
})

test('localises contribution bands and keeps a sparse benefit with its row at every width', async ({page}) => {
    await page.setViewportSize({width:1366,height:880})
    await go(page,'/nl/explore?country=BE',true)
    await page.route('**/nl/explore?country=BE*',async route => {
        const response = await route.fetch()
        const payload = await response.json()
        const props = payload.props
        props.report.sample = '1,000–2,499'
        props.by = 'experience'
        props.axes = ['experience']
        const group = {...ordinaryGroup,sample:'1,000–2,499'}
        props.rows = {
            '0_2':{...group,filters:{...props.report.filters,experience:'0_2'}},
            '3_5':{...group,filters:{...props.report.filters,experience:'3_5'}},
            '6_10':{...protectedGroup,filters:{...props.report.filters,experience:'6_10'}},
        }
        await route.fulfill({response,json:payload})
    })
    await select(page,'Sector','IT en technologie')
    await expect(page.locator('.evidence')).toContainText('1.000–2.499')
    const list = page.locator('#packages')
    await expect(list.locator('thead .col-top')).toHaveCount(0)
    const note = list.locator('tbody .row-perk')
    await expect(note).toBeVisible()
    await expect(note).toContainText('Maaltijdcheques')
    await expect(note).toContainText('75–100%')
    await list.locator('tbody tr').first().getByRole('link').click()
    const detail = page.getByRole('dialog')
    await expect(detail).toContainText('1.000–2.499')
    await expect(detail).toContainText('nog geen percentages')
    await page.keyboard.press('Escape')
    await page.setViewportSize({width:320,height:820})
    await expect(note).toBeVisible()
    await noOverflow(page)
})
