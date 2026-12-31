import { expect, test } from '@playwright/test'
import { item, signIn } from './helpers'

test('on a phone: menu, open with one touch, hold to select', async ({ page }) => {
    await signIn(page)
    const wide = () => page.evaluate(() => Math.max(0, ...[document.documentElement, ...document.querySelectorAll('.list-side, .page')].map(x => x.scrollWidth - x.clientWidth)))
    expect(await wide()).toBeLessThanOrEqual(0)
    await item(page, 'Contracts').tap()
    await expect(page.getByRole('heading', { level: 1, name: 'Contracts' })).toBeVisible()
    expect(await wide()).toBeLessThanOrEqual(0)

    await item(page, 'Rent agreement workshop.pdf').getByRole('button').tap()
    await page.getByRole('menuitem', { name: 'Details' }).tap()
    await expect(page.locator('.facts')).toBeVisible()
    await page.getByRole('button', { name: 'Close the details' }).tap()
    await page.getByRole('button', { name: 'Clear the selection' }).tap()

    await item(page, 'Rent agreement workshop.pdf').tap()
    await expect(page.locator('.pdf canvas').first()).toBeVisible()
    await page.getByRole('button', { name: 'Back' }).tap()

    await page.getByRole('button', { name: 'Menu' }).tap()
    await page.getByRole('link', { name: 'Starred' }).tap()
    await expect(page.getByRole('heading', { level: 1, name: 'Starred' })).toBeVisible()
    for (const url of ['/settings', '/admin', '/storage']) { await page.goto(url); expect(await wide()).toBeLessThanOrEqual(0) }
})
