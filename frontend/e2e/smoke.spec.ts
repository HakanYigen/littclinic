import { expect, test } from '@playwright/test'

const email = process.env.E2E_EMAIL ?? 'admin@littclinic.local'
const password = process.env.E2E_PASSWORD ?? 'LittClinicDev!2026'

test('panel girişi ve genel bakış açılıyor', async ({ page }) => {
  await page.goto('/login')

  await expect(page.getByRole('button', { name: 'Giriş yap' })).toBeVisible()

  await page.locator('input[type="email"]').fill(email)
  await page.locator('input[type="password"]').fill(password)
  await page.getByRole('button', { name: 'Giriş yap' }).click()

  await expect(page).toHaveURL(/\/$/)
  await expect(page.getByRole('heading', { name: 'Genel Bakış' })).toBeVisible()
  await expect(page.getByText('Aksiyon Merkezi')).toBeVisible()
})

test('kurumsal site ana sayfası açılıyor', async ({ page }) => {
  await page.goto('/site')

  await expect(page.locator('.site-header')).toBeVisible()
  await expect(page.locator('h1')).toBeVisible()
})
