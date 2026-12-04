import path from 'node:path'
import { expect, test } from '@playwright/test'
import { login } from './helpers.js'

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

const customerEmail = 'couple@farahna.test'

async function selectSection(page, label, key) {
  await page.locator('aside').first().getByRole('button', { name: label, exact: true }).click()
  await expect(page).toHaveURL(new RegExp(`[?&]section=${key}(?:&|$)`))
  await expect(page.locator('header h1')).toHaveText(label)
}

test('customer navigation, notification, locale, profile, preferences, refresh, and logout controls', async ({ page }) => {
  const dashboardSettled = page.waitForResponse((response) => response.url().includes('/api/v1/inquiries') && response.request().method() === 'GET')
  await login(page, customerEmail, '/account')
  await dashboardSettled

  const notificationBell = page.getByRole('button', { name: 'Notifications', exact: true })
  await notificationBell.click()
  await expect(notificationBell).toHaveAttribute('aria-expanded', 'true')
  await expect(page.getByRole('heading', { name: 'Notifications' })).toBeVisible()
  const markAll = page.getByRole('button', { name: 'Mark all read' })
  if (await markAll.isVisible().catch(() => false)) {
    const responsePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/notifications/read-all'))
    await markAll.click()
    expect([200, 204]).toContain((await responsePromise).status())
  }
  await notificationBell.click()
  await expect(notificationBell).toHaveAttribute('aria-expanded', 'false')
  await expect(page.getByRole('heading', { name: 'Notifications' })).toBeHidden()

  await selectSection(page, 'Bookings', 'bookings')
  const bookingRefresh = page.getByRole('button', { name: 'Refresh' })
  const bookingsPromise = page.waitForResponse((response) => response.url().includes('/api/v1/bookings'))
  await bookingRefresh.click()
  expect((await bookingsPromise).status()).toBe(200)

  for (const [label, key] of [
    ['Messages', 'messages'],
    ['Favourites', 'favourites'],
    ['Reviews', 'reviews'],
    ['Disputes', 'disputes'],
    ['Support', 'support'],
    ['Profile & settings', 'profile'],
  ]) await selectSection(page, label, key)

  const name = page.getByLabel('Full name')
  const language = page.getByLabel('Language')
  const emailPreference = page.getByRole('checkbox', { name: 'Email' })
  const whatsappPreference = page.getByRole('checkbox', { name: 'WhatsApp' })
  const smsPreference = page.getByRole('checkbox', { name: 'SMS' })
  const original = {
    name: await name.inputValue(),
    locale: await language.inputValue(),
    email: await emailPreference.isChecked(),
    whatsapp: await whatsappPreference.isChecked(),
    sms: await smsPreference.isChecked(),
  }

  await name.fill(`${original.name} QA`)
  await language.selectOption(original.locale === 'en' ? 'ar' : 'en')
  await emailPreference.setChecked(!original.email)
  await whatsappPreference.setChecked(!original.whatsapp)
  await smsPreference.setChecked(!original.sms)
  const savePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/account/profile') && response.request().method() === 'PUT')
  await page.getByRole('button', { name: 'Save changes' }).click()
  expect((await savePromise).status()).toBe(200)
  await expect(page.getByText('Saved ✓')).toBeVisible()

  await name.fill(original.name)
  await language.selectOption(original.locale)
  await emailPreference.setChecked(original.email)
  await whatsappPreference.setChecked(original.whatsapp)
  await smsPreference.setChecked(original.sms)
  const restorePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/account/profile') && response.request().method() === 'PUT')
  await page.getByRole('button', { name: 'Save changes' }).click()
  expect((await restorePromise).status()).toBe(200)

  const localeButton = page.getByRole('button', { name: /^(EN|ع)$/ })
  const originalDirection = await page.locator('html').getAttribute('dir')
  await localeButton.click()
  await expect(page.locator('html')).not.toHaveAttribute('dir', originalDirection)
  await page.getByRole('button', { name: /^(EN|ع)$/ }).click()

  const logoutPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/logout'))
  await page.getByRole('button', { name: 'Log out' }).click()
  expect([200, 204]).toContain((await logoutPromise).status())
  await expect(page).toHaveURL(/\/login$/)
})

test('site-header authenticated logout control', async ({ page }) => {
  await login(page, customerEmail, '/account')
  await page.goto('/')
  const logoutPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/logout'))
  await page.getByRole('button', { name: /^(Log out|تسجيل الخروج)$/ }).click()
  expect([200, 204]).toContain((await logoutPromise).status())
  await expect(page).toHaveURL(/\/$/)
})

test('customer conversation selection/send and support create/cancel/reply buttons', async ({ page }) => {
  await login(page, customerEmail, '/account')
  await selectSection(page, 'Messages', 'messages')
  await expect(page.getByRole('heading', { name: 'Messages', exact: true }).last()).toBeVisible()
  const conversation = page.locator('main aside button').first()
  await expect(conversation).toBeVisible()
  await conversation.click()
  const message = `Browser audit message ${Date.now()}`
  await page.getByPlaceholder('Write a message…').fill(message)
  const sendPromise = page.waitForResponse((response) => /\/api\/v1\/conversations\/\d+\/messages$/.test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Send', exact: true }).click()
  expect((await sendPromise).status()).toBe(201)
  await expect(page.getByText(message, { exact: true })).toBeVisible()

  await selectSection(page, 'Support', 'support')
  await page.getByRole('button', { name: 'New ticket' }).click()
  await expect(page.getByLabel('Subject')).toBeVisible()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await expect(page.getByLabel('Subject')).toHaveCount(0)
  await page.getByRole('button', { name: 'New ticket' }).click()

  const subject = `Button audit ${Date.now()}`
  await page.getByLabel('Category').selectOption('account')
  await page.getByLabel('Subject').fill(subject)
  await page.getByLabel('Details').fill('End-to-end browser verification of support ticket creation and reply controls.')
  const createPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/support/tickets') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Submit ticket' }).click()
  expect((await createPromise).status()).toBe(201)
  await expect(page.getByRole('heading', { name: subject })).toBeVisible()

  const reply = `Customer audit reply ${Date.now()}`
  await page.getByPlaceholder('Write a reply…').fill(reply)
  const replyPromise = page.waitForResponse((response) => /\/api\/v1\/support\/tickets\/\d+\/comments$/.test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Send reply' }).click()
  expect((await replyPromise).status()).toBe(201)
  await expect(page.getByText(reply, { exact: true })).toBeVisible()

  await page.getByRole('button', { name: new RegExp(subject) }).click()
  await expect(page.getByRole('heading', { name: subject })).toBeVisible()
})

test('known defect: a customer should be able to save a favourite', async ({ page }) => {
  test.fail(true, 'The Favorite model writes updated_at, but the favorites migration only created created_at; MySQL rejects the insert.')
  await login(page, customerEmail, '/account')
  await page.goto('/vendor/nile-garden-mansoura')
  const responsePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/favorites') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  expect((await responsePromise).status()).toBe(201)
  await expect(page.getByRole('button', { name: 'Saved ✓' })).toBeVisible()
})

test('vendor profile inquiry, availability, package, contact, share, save, favourite refresh/remove, and discover controls', async ({ page }) => {
  let savedMock = false
  const mockVendor = {
    id: 1,
    slug: 'nile-garden-mansoura',
    business_name: 'Nile Garden Mansoura',
    type: 'hall',
    category: { slug: 'hall' },
    area: 'Mansoura',
    rating: 4.8,
    reviews_count: 12,
    price_from: 60000,
    media: [],
  }
  await page.route('**/api/v1/favorites**', async (route) => {
    const method = route.request().method()
    if (method === 'POST') {
      savedMock = true
      await route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ data: { vendor_id: 1, saved: true } }) })
    } else if (method === 'DELETE') {
      savedMock = false
      await route.fulfill({ status: 204 })
    } else {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: savedMock ? [mockVendor] : [], links: {}, meta: { current_page: 1, last_page: 1 } }),
      })
    }
  })
  await page.addInitScript(() => {
    window.__auditOpenedUrls = []
    window.open = (url) => { window.__auditOpenedUrls.push(String(url)); return null }
    Object.defineProperty(navigator, 'share', { configurable: true, value: async () => true })
  })
  await login(page, customerEmail, '/account')
  await page.goto('/vendor/nile-garden-mansoura')
  await expect(page.getByRole('heading', { name: 'Nile Garden Mansoura' })).toBeVisible()

  const save = page.getByRole('button', { name: /^(Save|Saved ✓)$/ })
  if ((await save.textContent())?.includes('Saved')) {
    const removePromise = page.waitForResponse((response) => /\/api\/v1\/favorites\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
    await save.click()
    expect((await removePromise).status()).toBe(204)
  }
  const addPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/favorites') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  expect((await addPromise).status()).toBe(201)
  await expect(page.getByRole('button', { name: 'Saved ✓' })).toBeVisible()

  const contactPromise = page.waitForResponse((response) => response.url().includes('/api/v1/vendors/') && response.url().includes('/contact'))
  await page.getByRole('button', { name: 'Unlock WhatsApp' }).click()
  expect((await contactPromise).status()).toBe(200)
  await expect.poll(() => page.evaluate(() => window.__auditOpenedUrls.some((url) => url.startsWith('https://wa.me/')))).toBeTruthy()

  await page.getByRole('button', { name: 'Share', exact: true }).click()

  await page.getByRole('button', { name: 'Inquire now' }).click()
  await expect(page.getByRole('button', { name: 'Close' })).toBeVisible()
  await page.getByRole('button', { name: 'Close' }).click()

  const packageButton = page.getByRole('button', { name: 'Request this tier' }).first()
  await packageButton.click()
  await expect(page.getByRole('button', { name: 'Close' })).toBeVisible()
  await page.getByRole('button', { name: 'Close' }).click()

  const availability = page.locator('section').filter({ hasText: 'Pick an available time' }).locator('button').first()
  if (await availability.isVisible().catch(() => false)) {
    await availability.click()
    await expect(page.getByRole('button', { name: 'Close' })).toBeVisible()
    await page.getByRole('button', { name: 'Close' }).click()
  }

  await page.goto('/account?section=favourites')
  const refreshPromise = page.waitForResponse((response) => response.url().includes('/api/v1/favorites') && response.request().method() === 'GET')
  await page.getByRole('button', { name: 'Refresh' }).click()
  expect((await refreshPromise).status()).toBe(200)
  await expect(page.getByText('Nile Garden Mansoura', { exact: true })).toBeVisible()

  const compareButton = page.locator('button[title="Add to compare"]')
  await compareButton.click()
  await expect(page.locator('button[title="Added to compare"]')).toBeVisible()

  const removePromise = page.waitForResponse((response) => /\/api\/v1\/favorites\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  await page.getByRole('button', { name: 'Remove from favourites' }).click()
  expect((await removePromise).status()).toBe(204)
  await page.getByRole('link', { name: 'Discover vendors' }).click()
  await expect(page).toHaveURL(/\/halls$/)
})

test('inquiry step continue/back, consent, submit, and done controls', async ({ page }) => {
  await login(page, customerEmail, '/account')
  await page.goto('/vendor/delta-lens-mansoura')
  await page.getByRole('button', { name: 'Inquire now' }).click()

  const futureDate = new Date(Date.now() + 210 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
  await page.getByLabel('Event date').fill(futureDate)
  await page.getByLabel('Time slot').selectOption('daytime')
  await page.getByLabel('Guests').fill('140')
  await page.getByRole('button', { name: 'Continue' }).click()
  await expect(page.getByText(/Step 2 of 3/)).toBeVisible()
  await page.getByRole('button', { name: 'Back' }).click()
  await expect(page.getByText(/Step 1 of 3/)).toBeVisible()
  await page.getByRole('button', { name: 'Continue' }).click()

  await page.getByText('Let the vendor advise', { exact: true }).click()
  await page.getByRole('button', { name: 'Continue' }).click()
  await expect(page.getByText(/Step 3 of 3/)).toBeVisible()
  await page.getByRole('button', { name: 'Back' }).click()
  await expect(page.getByText(/Step 2 of 3/)).toBeVisible()
  await page.getByRole('button', { name: 'Continue' }).click()

  await page.getByLabel('Budget minimum').fill('25000')
  await page.getByLabel('Budget maximum').fill('50000')
  await page.getByLabel('Message').fill('Complete browser audit of the multi-step inquiry buttons.')
  await page.getByLabel(/I agree that Farahna may share/).check()
  const submitPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/inquiries') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Send inquiry' }).click()
  expect((await submitPromise).status()).toBe(201)
  await expect(page.getByRole('heading', { name: 'Inquiry sent!' })).toBeVisible()
  await page.getByRole('button', { name: 'Done' }).click()
  await expect(page.getByRole('heading', { name: 'Inquiry sent!' })).toBeHidden()
})

test('known defect: inquiry Continue should validate the details step', async ({ page }) => {
  test.fail(true, 'The Continue handler increments the step without validating the date, guest count, or repeated clicks.')
  await login(page, customerEmail, '/account')
  await page.goto('/vendor/delta-lens-mansoura')
  await page.getByRole('button', { name: 'Inquire now' }).click()
  await page.getByLabel('Event date').fill('')
  await page.getByLabel('Guests').fill('0')
  await page.getByRole('button', { name: 'Continue' }).click()
  await expect(page.getByText(/Step 1 of 3/)).toBeVisible()
})

test('customer review publish and dispute create/cancel/filter controls', async ({ page }) => {
  await login(page, customerEmail, '/account')
  await selectSection(page, 'Reviews', 'reviews')
  const write = page.getByRole('button', { name: 'Write review' })
  if (await write.count()) {
    await write.first().click()
    await page.getByRole('button', { name: 'Cancel', exact: true }).click()
    await write.first().click()
    await page.getByPlaceholder('Review title').fill('Browser-verified service')
    await page.getByPlaceholder('Describe your experience.').fill('This isolated test review verifies the complete customer review publishing control.')
    const reviewPromise = page.waitForResponse((response) => /\/api\/v1\/vendors\/\d+\/reviews$/.test(response.url()) && response.request().method() === 'POST')
    await page.getByRole('button', { name: 'Publish verified review' }).click()
    expect((await reviewPromise).status()).toBe(201)
  }
  await expect(page.getByText('Verified review submitted').first()).toBeVisible()

  await selectSection(page, 'Disputes', 'disputes')
  await page.getByRole('button', { name: 'Open dispute' }).click()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await page.getByRole('button', { name: 'Open dispute' }).click()
  const booking = page.getByLabel('Protected booking')
  const eligibleValue = await booking.locator('option').evaluateAll((options) => options.find((option) => option.textContent.includes('BKG-SEED-GROWTH'))?.value || '')
  if (eligibleValue) {
    await booking.selectOption(eligibleValue)
    await page.getByLabel('Reason').selectOption('quality')
    await page.getByLabel('What happened?').fill('The isolated browser audit opens this dispute to verify the complete customer workflow.')
    const disputePromise = page.waitForResponse((response) => /\/api\/v1\/bookings\/\d+\/disputes$/.test(response.url()) && response.request().method() === 'POST')
    await page.getByRole('button', { name: 'Submit for review' }).click()
    const disputeStatus = (await disputePromise).status()
    expect([201, 409]).toContain(disputeStatus)
    if (disputeStatus === 409) await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  } else {
    await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  }

  const statusFilter = page.locator('main select').filter({ has: page.locator('option[value="under_review"]') })
  const filterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/disputes') && response.request().method() === 'GET')
  await statusFilter.selectOption('open')
  expect((await filterPromise).status()).toBe(200)

  const addEvidence = page.getByRole('button', { name: 'Add evidence' })
  await expect(addEvidence).toBeVisible()
})

test('known defect: Add evidence should upload the selected file', async ({ page }) => {
  test.fail(true, 'addEvidence stores the live FileList, clears input.value, and then observes the now-empty list, so no upload request is sent.')
  await login(page, customerEmail, '/account')
  await selectSection(page, 'Disputes', 'disputes')
  const filterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/disputes') && response.url().includes('status=open'))
  await page.locator('main select').filter({ has: page.locator('option[value="under_review"]') }).selectOption('open')
  expect((await filterPromise).status()).toBe(200)
  const addEvidence = page.getByRole('button', { name: 'Add evidence' })
  await expect(addEvidence).toBeVisible()
  const chooserPromise = page.waitForEvent('filechooser')
  await addEvidence.click()
  const chooser = await chooserPromise
  const uploadPromise = page.waitForResponse(
    (response) => /\/api\/v1\/disputes\/\d+\/evidence$/.test(response.url()) && response.request().method() === 'POST',
    { timeout: 5_000 },
  )
  await chooser.setFiles(path.resolve('..', 'farahna_database_ERD.png'))
  expect((await uploadPromise).status()).toBe(201)
})

test('known defect: the customer dispute list should load with the default All statuses filter', async ({ page }) => {
  test.fail(true, 'DisputesPanel sends status=; Laravel converts it to null and the in-rule rejects the default request with HTTP 422.')
  await login(page, customerEmail, '/account')
  const responsePromise = page.waitForResponse((response) => response.url().includes('/api/v1/disputes'))
  await selectSection(page, 'Disputes', 'disputes')
  expect((await responsePromise).status()).toBe(200)
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('known security defect: pending dispute evidence should not be downloadable', async ({ page, request }) => {
  test.fail(true, 'Files marked scan_status=pending are downloadable before any malware scanner marks them clean.')
  await page.addInitScript(() => { window.open = () => null })
  await login(page, customerEmail, '/account')
  const token = await page.evaluate(() => localStorage.getItem('token'))
  const headers = { Accept: 'application/json', Authorization: `Bearer ${token}` }
  const disputesResponse = await request.get('http://127.0.0.1:8000/api/v1/disputes?status=open', { headers })
  expect(disputesResponse.status()).toBe(200)
  const disputes = (await disputesResponse.json()).data || []
  expect(disputes.length).toBeGreaterThan(0)
  const filename = `pending-evidence-${Date.now()}.txt`
  const uploadResponse = await request.post(`http://127.0.0.1:8000/api/v1/disputes/${disputes[0].id}/evidence`, {
    headers,
    multipart: { 'files[]': { name: filename, mimeType: 'text/plain', buffer: Buffer.from('isolated browser security test') } },
  })
  expect(uploadResponse.status()).toBe(201)
  await selectSection(page, 'Disputes', 'disputes')
  const filterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/disputes') && response.url().includes('status=open'))
  await page.locator('main select').filter({ has: page.locator('option[value="under_review"]') }).selectOption('open')
  expect((await filterPromise).status()).toBe(200)
  const evidence = page.getByRole('button', { name: new RegExp(`${filename}.*pending`, 'i') }).first()
  await expect(evidence).toBeVisible()
  const contentPromise = page.waitForResponse((response) => /\/api\/v1\/dispute-evidence\/\d+\/content$/.test(response.url()))
  await evidence.click()
  expect((await contentPromise).status()).not.toBe(200)
})

test('known defect: customer inquiries with a quote should load successfully', async ({ page, request }) => {
  test.fail(true, 'The latest-of-many eager load uses an unqualified quote_id and MySQL returns SQLSTATE 1052 once a quote exists.')
  await login(page, customerEmail, '/account')
  const customerToken = await page.evaluate(() => localStorage.getItem('token'))
  const vendorAuthResponse = await request.post('http://127.0.0.1:8000/api/v1/auth/login', {
    headers: { Accept: 'application/json' },
    data: { login: 'photo@farahna.test', password: 'Password123!', device_name: 'quoted-inquiry-regression' },
  })
  expect(vendorAuthResponse.status()).toBe(200)
  const vendorToken = (await vendorAuthResponse.json()).token
  const vendorResponse = await request.get('http://127.0.0.1:8000/api/v1/vendors/delta-lens-mansoura', {
    headers: { Accept: 'application/json' },
  })
  expect(vendorResponse.status()).toBe(200)
  const vendor = (await vendorResponse.json()).data
  const eventDate = new Date(Date.now() + 220 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
  const suffix = Date.now()
  const inquiryResponse = await request.post('http://127.0.0.1:8000/api/v1/inquiries', {
    headers: {
      Accept: 'application/json',
      Authorization: `Bearer ${customerToken}`,
      'Idempotency-Key': `quoted-inquiry-regression-${suffix}`,
    },
    data: {
      vendor_id: vendor.id,
      event_type: 'wedding',
      event_date: eventDate,
      time_slot: 'flexible',
      guest_count: 140,
      budget_min: 30_000,
      budget_max: 70_000,
      message: `Quoted inquiry regression ${suffix}`,
      contact_consent: true,
    },
  })
  expect(inquiryResponse.status()).toBe(201)
  const inquiry = (await inquiryResponse.json()).data
  const quoteResponse = await request.post(`http://127.0.0.1:8000/api/v1/inquiries/${inquiry.id}/quotes`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${vendorToken}` },
    data: {
      event_date: eventDate,
      time_slot: 'daytime',
      starts_at: '10:00',
      ends_at: '12:00',
      guest_count: 140,
      total_amount: 50_000,
      deposit_amount: 10_000,
      currency: 'EGP',
      valid_until: new Date(Date.now() + 2 * 24 * 60 * 60 * 1000).toISOString(),
      terms: { vendor_notes: 'Quoted-inquiry regression fixture.' },
    },
  })
  expect(quoteResponse.status()).toBe(201)

  const responsePromise = page.waitForResponse((response) => response.url().includes('/api/v1/inquiries'))
  await page.reload()
  expect((await responsePromise).status()).toBe(200)
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('known defect: customer dashboard navigation should be available on mobile', async ({ page }) => {
  test.fail(true, 'DashboardShell hides the only section navigation below the lg breakpoint and provides no mobile replacement.')
  await page.setViewportSize({ width: 390, height: 844 })
  await login(page, customerEmail, '/account')
  await expect(page.getByRole('button', { name: 'Bookings', exact: true })).toBeVisible()
})
