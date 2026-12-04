import { expect, test } from '@playwright/test'

test.describe.configure({ mode: 'serial' })

test('home navigation, language, search, category, and footer controls respond', async ({ page }) => {
  await page.goto('/')
  await expect(page).toHaveTitle(/Farahna/)

  await page.getByRole('button', { name: 'EN' }).click()
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr')
  await expect(page.getByRole('button', { name: 'ع' })).toBeVisible()

  const search = page.getByPlaceholder('Search venues, artists, districts…')
  await search.fill('Nile')
  await page.getByRole('button', { name: 'Search', exact: true }).click()
  await expect(page).toHaveURL(/\/halls\?q=Nile$/)
  await expect(page.getByText('Nile Garden Mansoura', { exact: true })).toBeVisible()

  await page.goto('/')
  for (const path of ['/halls', '/photographers', '/dress-stores', '/makeup']) {
    await page.locator(`main a[href="${path}"]`).first().click()
    await expect(page).toHaveURL(new RegExp(`${path}$`))
    await page.goto('/')
  }

  for (const label of ['About', 'Help', 'Contact']) {
    await page.getByRole('button', { name: label, exact: true }).click()
    await expect(page.getByText('Coming soon', { exact: true }).last()).toBeVisible()
  }

  await page.getByRole('link', { name: 'For vendors', exact: true }).click()
  await expect(page).toHaveURL(/\/login$/)
  await page.getByRole('link', { name: 'Farahna', exact: true }).click()
  await expect(page).toHaveURL(/\/$/)
})

test('known defect: the home marketplace content should load from the API', async ({ page }) => {
  test.fail(true, 'Home sends featured=true, which Laravel boolean validation rejects with HTTP 422.')
  await page.goto('/')
  await expect(page.getByRole('alert')).toHaveCount(0)
  await expect(page.locator('main a[href^="/vendor/"]')).not.toHaveCount(0)
})

test('discovery sort, grid/map, compare, share, remove, clear, and profile controls respond', async ({ page }) => {
  await page.addInitScript(() => {
    window.__auditOpenedUrls = []
    window.__auditShared = null
    window.open = (url) => {
      window.__auditOpenedUrls.push(String(url))
      return null
    }
    Object.defineProperty(navigator, 'share', {
      configurable: true,
      value: async (payload) => {
        window.__auditShared = payload
      },
    })
  })

  await page.goto('/halls?q=Nile')
  await page.getByRole('button', { name: 'EN' }).click()
  await expect(page.getByText('Nile Garden Mansoura', { exact: true })).toBeVisible()

  await page.locator('button[title="Add to compare"]').click()
  await expect(page.locator('button[title="Added to compare"]')).toBeVisible()

  await page.goto('/photographers?q=Delta')
  await expect(page.getByText('Delta Lens Studio', { exact: true }).first()).toBeVisible()
  await page.locator('button[title="Add to compare"]').click()
  await expect.poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('farahna_compare') || '[]').length)).toBe(2)

  const sorted = page.waitForResponse((response) => response.url().includes('/api/v1/vendors')
    && response.url().includes('sort=rating'))
  await page.locator('main select').selectOption('rating')
  await expect((await sorted).status()).toBe(200)

  await page.getByRole('button', { name: /^(Map|خريطة)$/ }).click()
  await expect(page.locator('.leaflet-container')).toBeVisible()
  await expect(page.locator('.leaflet-marker-icon')).toHaveCount(1)
  await page.getByRole('button', { name: /^(Grid|شبكة)$/ }).click()
  await expect(page.getByText('Delta Lens Studio', { exact: true }).first()).toBeVisible()

  await page.getByRole('button', { name: /^(Compare now|قارني الآن)$/ }).click()
  await expect(page).toHaveURL(/\/compare$/)
  await expect(page.getByRole('link', { name: /^(View profile|عرض الملف)$/ })).toHaveCount(2)

  await page.getByRole('button', { name: /^(Share shortlist|مشاركة القائمة)$/ }).click()
  await expect.poll(() => page.evaluate(() => window.__auditShared?.url || null)).toContain('/compare?v=')

  await page.locator('section button.absolute').first().click()
  await expect(page.getByRole('link', { name: /^(View profile|عرض الملف)$/ })).toHaveCount(1)

  await page.goto('/halls?q=Nile')
  await page.getByRole('button', { name: /^(Clear|مسح)$/ }).click()
  await expect.poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('farahna_compare') || '[]').length)).toBe(0)

  await page.goto('/compare?v=nile-garden-mansoura,delta-lens-mansoura')
  await expect(page.getByRole('link', { name: /^(View profile|عرض الملف)$/ })).toHaveCount(2)
  await page.getByRole('link', { name: /^(View profile|عرض الملف)$/ }).first().click()
  await expect(page).toHaveURL(/\/vendor\//)
})

test('known defect: language selection should survive a full navigation', async ({ page }) => {
  test.fail(true, 'The language button changes only in-memory i18n state and does not persist it.')
  await page.goto('/')
  await page.getByRole('button', { name: 'EN' }).click()
  await page.goto('/photographers?q=Delta')
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr')
  await expect(page.getByRole('button', { name: 'ع' })).toBeVisible()
})

test('known defect: default discovery route should load vendors without a search term', async ({ page }) => {
  test.fail(true, 'The frontend sends q= and Laravel rejects it with HTTP 422.')
  await page.goto('/halls')
  await expect(page.getByText('Nile Garden Mansoura', { exact: true })).toBeVisible()
  await expect(page.getByRole('alert')).toHaveCount(0)
})
