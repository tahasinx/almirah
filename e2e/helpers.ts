import { expect, type Page } from '@playwright/test'

export async function signIn(page: Page, who = 'rina') {
    await page.goto('/login')
    await page.getByLabel(/^(Email|ইমেইল)$/).fill(`${who}@almirah.test`)
    await page.getByLabel(/^(Password|পাসওয়ার্ড)$/).fill('password')
    await page.locator('form button.primary').click()
    await page.waitForURL('**/drive')
}

export const item = (page: Page, name: string) => page.locator('[data-id]').filter({ has: page.locator('.name', { hasText: new RegExp(`^${name.replace(/[.()]/g, '\\$&')}$`) }) })
export const send = (page: Page, name: string, text: string) => page.getByTestId('files').setInputFiles({ name, mimeType: 'text/plain', buffer: Buffer.from(text) })

/** A folder of its own for each test, opened. */
export async function folder(page: Page, name: string) {
    await page.getByRole('button', { name: 'New', exact: true }).click()
    await page.getByRole('menuitem', { name: 'New folder' }).click()
    await page.getByRole('textbox', { name: 'Name', exact: true }).fill(name)
    await page.getByRole('button', { name: 'Make folder' }).click()
    await expect(item(page, name)).toBeVisible()
    await item(page, name).dblclick()
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible()
}
