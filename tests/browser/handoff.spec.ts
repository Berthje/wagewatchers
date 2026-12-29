import { test, expect, go, select, noOverflow } from './setup'

test('switches markets before passing the selected local benefit to individual posts', async ({page}) => {
    await page.setViewportSize({width:320,height:820})
    await go(page,'/en/explore?country=GB',true)
    await select(page,'Country of work','Belgium')
    await page.locator('.open-filter').click()
    const dialog = page.getByRole('dialog')
    await dialog.getByRole('button',{name:/^Has this benefit/}).click()
    await page.getByRole('option',{name:/Maaltijdcheques/}).click()
    await dialog.locator('.sheet-actions button.primary').click()
    await expect(page).toHaveURL(/benefit=meal_vouchers/)
    const posts = '/en/posts?benefit=meal_vouchers&country=BE&track=employee'
    await expect(page.locator('#packages .post-link')).toHaveAttribute('href',posts)
    await page.locator('.group-actions button').click()
    const link = dialog.getByRole('link',{name:'Individual salary posts'})
    await expect(link).toHaveAttribute('href',posts)
    await noOverflow(page)
    await link.click()
    await expect(page).toHaveURL(url => url.pathname + url.search === posts)
    await expect(page.getByRole('heading',{name:'Individual salary posts'})).toBeVisible()
    await expect(page.locator('.post-filters')).not.toHaveCount(0)
    await expect(page.locator('.post-content')).toContainText('Maaltijdcheques')
    await noOverflow(page)
})

test('the detail link uses the row selection and excludes exact or private fields', async ({page}) => {
    await go(page,'/en/explore?country=BE&role=process_operator',true)
    await expect(page.getByRole('combobox',{name:'Group by'})).toContainText('Experience')
    const row = page.locator('#packages tbody tr').first().getByRole('link')
    const selected = new URL((await row.getAttribute('href'))!,page.url()).searchParams
    await row.click()
    const link = page.getByRole('dialog').getByRole('link',{name:'Individual salary posts'})
    const target = new URL((await link.getAttribute('href'))!,page.url())
    expect(selected.get('experience')).toBeTruthy()
    expect(Object.fromEntries(target.searchParams)).toEqual({
        country:'BE', role:'process_operator', experience:selected.get('experience'), track:'employee',
    })
})
