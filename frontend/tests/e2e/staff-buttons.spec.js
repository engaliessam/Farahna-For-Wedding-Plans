import path from 'node:path'
import { expect, test } from '@playwright/test'
import { login, seededPassword } from './helpers.js'

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

const vendorEmail = 'photo@farahna.test'
const starterVendorEmail = 'venue@farahna.test'
const adminEmail = 'admin@farahna.test'

async function selectSection(page, label, key = label.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')) {
  await page.locator('aside').first().getByRole('button', { name: label, exact: true }).click()
  await expect(page).toHaveURL(new RegExp(`[?&]section=${key}(?:&|$)`))
  await expect(page.locator('header h1')).toHaveText(label)
}

function isoWithinCurrentMonth(offset = 2) {
  const now = new Date()
  const last = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate()
  const date = new Date(now.getFullYear(), now.getMonth(), Math.min(now.getDate() + offset, last))
  const pad = (value) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function isoDaysFromNow(offset) {
  const date = new Date(Date.now() + offset * 24 * 60 * 60 * 1000)
  return date.toISOString().slice(0, 10)
}

async function createCustomerInquiries(request, count = 3) {
  const authResponse = await request.post('http://127.0.0.1:8000/api/v1/auth/login', {
    headers: { Accept: 'application/json' },
    data: { login: 'couple@farahna.test', password: seededPassword, device_name: 'staff-inquiry-audit' },
  })
  expect(authResponse.status()).toBe(200)
  const { token } = await authResponse.json()
  const vendorResponse = await request.get('http://127.0.0.1:8000/api/v1/vendors/delta-lens-mansoura', {
    headers: { Accept: 'application/json' },
  })
  expect(vendorResponse.status()).toBe(200)
  const vendor = (await vendorResponse.json()).data
  const inquiries = []
  for (let index = 0; index < count; index += 1) {
    const suffix = `${Date.now()}-${index}`
    const response = await request.post('http://127.0.0.1:8000/api/v1/inquiries', {
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
        'Idempotency-Key': `staff-audit-${suffix}`,
      },
      data: {
        vendor_id: vendor.id,
        event_type: 'wedding',
        event_date: isoDaysFromNow(120 + index),
        time_slot: 'flexible',
        guest_count: 100 + index,
        budget_min: 20_000,
        budget_max: 50_000,
        message: `Vendor control audit ${suffix}`,
        contact_consent: true,
      },
    })
    expect(response.status()).toBe(201)
    inquiries.push((await response.json()).data)
  }
  return inquiries
}

async function acceptDialogs(page, answers, action) {
  const queue = [...answers]
  const handler = async (dialog) => dialog.accept(String(queue.shift() ?? ''))
  page.on('dialog', handler)
  try { await action() } finally { page.off('dialog', handler) }
}

test('vendor overview, claim, sections, profile, preview, locale, notifications, and logout', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await expect(page.getByText('Delta Lens Studio', { exact: true }).first()).toBeVisible()
  await page.getByRole('button', { name: 'View all' }).click()
  await expect(page).toHaveURL(/[?&]section=inquiries/)
  await selectSection(page, 'Overview', 'overview')
  const openInquiry = page.getByRole('button', { name: 'Open', exact: true }).first()
  if (await openInquiry.isVisible().catch(() => false)) {
    await openInquiry.click()
    await expect(page).toHaveURL(/[?&]section=inquiries/)
    await selectSection(page, 'Overview', 'overview')
  }
  await page.getByRole('link', { name: /Claim a listing/ }).click()
  await expect(page).toHaveURL(/\/claim$/)
  await page.goBack()

  await page.getByRole('button', { name: 'Notifications', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Notifications' })).toBeVisible()
  await page.getByRole('button', { name: 'Notifications', exact: true }).click()

  for (const [label, key] of [
    ['Profile', 'profile'], ['Media', 'media'], ['Packages & services', 'packages-services'],
    ['CRM calendar', 'crm-calendar'], ['Inquiries', 'inquiries'], ['Bookings', 'bookings'],
    ['Messages', 'messages'], ['Disputes', 'disputes'], ['Reviews', 'reviews'],
    ['Billing & commission', 'billing'], ['Support', 'support'],
  ]) await selectSection(page, label, key)

  await selectSection(page, 'Profile', 'profile')
  const businessName = page.getByLabel('Business name')
  await expect(businessName).not.toHaveValue('')
  const original = await businessName.inputValue()
  await businessName.fill(`${original} QA`)
  const savePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/profile') && response.request().method() === 'PUT')
  await page.getByRole('button', { name: 'Save changes' }).click()
  expect((await savePromise).status()).toBe(200)
  await businessName.fill(original)
  const restorePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/profile') && response.request().method() === 'PUT')
  await page.getByRole('button', { name: 'Save changes' }).click()
  expect((await restorePromise).status()).toBe(200)
  await page.getByRole('button', { name: 'Preview as customer' }).click()
  await expect(page).toHaveURL(/\/vendor\/delta-lens-mansoura$/)
  await page.goBack()

  const direction = await page.locator('html').getAttribute('dir')
  await page.getByRole('button', { name: /^(EN|ع)$/ }).click()
  await expect(page.locator('html')).not.toHaveAttribute('dir', direction)
  await page.getByRole('button', { name: /^(EN|ع)$/ }).click()
  const logoutPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/logout'))
  await page.getByRole('button', { name: 'Log out' }).click()
  expect([200, 204]).toContain((await logoutPromise).status())
  await expect(page).toHaveURL(/\/login$/)
})

test('vendor package/service create, update, archive, and tab controls', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Packages & services', 'packages-services')
  const packageName = `Audit package ${Date.now()}`
  await page.getByPlaceholder('New package name').fill(packageName)
  await page.getByPlaceholder('Price (EGP)').fill('12345')
  const createPackagePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/packages') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Add package' }).click()
  expect((await createPackagePromise).status()).toBe(201)
  const packageCard = page.locator('article').last()
  await packageCard.getByLabel('Price (EGP)').fill('12500')
  const updatePackagePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/packages\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await packageCard.getByRole('button', { name: 'Save' }).click()
  expect((await updatePackagePromise).status()).toBe(200)
  page.once('dialog', (dialog) => dialog.dismiss())
  await packageCard.getByRole('button', { name: 'Archive' }).click()
  await expect(packageCard.getByRole('checkbox', { name: 'Visible to customers' })).toBeChecked()
  const archivePackagePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/packages\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await packageCard.getByRole('button', { name: 'Archive' }).click()
  expect((await archivePackagePromise).status()).toBe(204)

  await page.getByRole('button', { name: 'services', exact: true }).click()
  const serviceName = `Audit service ${Date.now()}`
  await page.getByPlaceholder('New service name').fill(serviceName)
  await page.getByPlaceholder('Base price (optional)').fill('750')
  const createServicePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/services') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Add service' }).click()
  expect((await createServicePromise).status()).toBe(201)
  const serviceCard = page.locator('article').last()
  await serviceCard.getByLabel('Base price').fill('800')
  const updateServicePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/services\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await serviceCard.getByRole('button', { name: 'Save' }).click()
  expect((await updateServicePromise).status()).toBe(200)
  const archiveServicePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/services\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await serviceCard.getByRole('button', { name: 'Archive' }).click()
  expect((await archiveServicePromise).status()).toBe(204)
  await page.getByRole('button', { name: 'packages', exact: true }).click()
  await expect(page.getByPlaceholder('New package name')).toBeVisible()
})

test('vendor calendar create, close, navigate, edit, and delete controls', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'CRM calendar', 'crm-calendar')
  const date = isoWithinCurrentMonth(2)
  const appointmentName = `Audit appointment ${Date.now()}`

  await page.getByRole('button', { name: '+ Appointment', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Add private appointment' })).toBeVisible()
  await page.getByRole('button', { name: '✕', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Add private appointment' })).toBeHidden()
  await page.getByRole('button', { name: '+ Appointment', exact: true }).click()
  await page.getByLabel('Title').fill(appointmentName)
  await page.getByLabel('Client name').fill('Calendar QA client')
  await page.getByLabel('Client phone').fill('+201099999991')
  await page.getByLabel('Date').fill(date)
  await page.getByLabel('Starts').fill('01:00')
  await page.getByLabel('Ends').fill('02:00')
  const createAppointmentPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/crm/appointments') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Save appointment' }).click()
  expect((await createAppointmentPromise).status()).toBe(201)

  await page.getByRole('button', { name: '+ Free time', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Publish free time' })).toBeVisible()
  await page.getByRole('button', { name: '✕', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Publish free time' })).toBeHidden()
  await page.getByRole('button', { name: '+ Free time', exact: true }).click()
  await page.getByLabel('Date').fill(date)
  await page.getByLabel('Period').selectOption('daytime')
  await page.getByLabel('Starts').fill('03:00')
  await page.getByLabel('Ends').fill('04:00')
  await page.getByPlaceholder('Internal note (optional)').fill('Private calendar audit note')
  const createAvailabilityPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/crm/availability') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Save calendar period' }).click()
  expect((await createAvailabilityPromise).status()).toBe(201)

  const previousMonthPromise = page.waitForResponse((response) => response.url().includes('/api/v1/vendor/crm/calendar?') && response.request().method() === 'GET')
  await page.getByRole('button', { name: '‹', exact: true }).click()
  expect((await previousMonthPromise).status()).toBe(200)
  const nextMonthPromise = page.waitForResponse((response) => response.url().includes('/api/v1/vendor/crm/calendar?') && response.request().method() === 'GET')
  await page.getByRole('button', { name: '›', exact: true }).click()
  expect((await nextMonthPromise).status()).toBe(200)

  const appointmentSection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Private appointments' }) })
  const appointmentRow = appointmentSection.getByText(appointmentName, { exact: true }).locator('..').locator('..')
  await appointmentRow.getByRole('button', { name: 'Edit' }).click()
  await page.getByPlaceholder('Private notes').fill('Updated private audit note')
  const updateAppointmentPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/crm\/appointments\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await page.getByRole('button', { name: 'Save appointment' }).click()
  expect((await updateAppointmentPromise).status()).toBe(200)

  const availabilitySection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Published and blocked periods' }) })
  const availabilityRow = availabilitySection.getByText(`${date} · Daytime`, { exact: true }).locator('..').locator('..')
  await availabilityRow.getByRole('button', { name: 'Edit' }).click()
  await page.getByLabel('Price override').fill('900')
  const updateAvailabilityPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/crm\/availability\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await page.getByRole('button', { name: 'Save calendar period' }).click()
  expect((await updateAvailabilityPromise).status()).toBe(200)

  const appointmentDeletePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/crm\/appointments\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await appointmentSection.getByText(appointmentName, { exact: true }).locator('..').locator('..').getByRole('button', { name: 'Delete' }).click()
  expect((await appointmentDeletePromise).status()).toBe(204)

  const availabilityDeletePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/crm\/availability\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await availabilitySection.getByText(`${date} · Daytime`, { exact: true }).locator('..').locator('..').getByRole('button', { name: 'Delete' }).click()
  expect((await availabilityDeletePromise).status()).toBe(204)
})

test('vendor media upload buttons and delete confirmation guard', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Media', 'media')
  const firstImage = path.resolve('..', 'farahna_database_ERD.png')
  const secondImage = path.resolve('..', 'farahna_architecture_diagram.png')

  const firstChooserPromise = page.waitForEvent('filechooser')
  await page.getByRole('button', { name: /Upload media/ }).click()
  const firstChooser = await firstChooserPromise
  const firstUploadPromise = page.waitForResponse((response) => /\/api\/v1\/vendors\/\d+\/media$/.test(response.url()) && response.request().method() === 'POST')
  await firstChooser.setFiles(firstImage)
  expect((await firstUploadPromise).status()).toBe(201)
  const firstCard = page.locator('.group').filter({ hasText: 'farahna_database_ERD' }).first()
  await expect(firstCard).toBeVisible()
  await firstCard.hover()
  page.once('dialog', (dialog) => dialog.dismiss())
  await firstCard.getByRole('button', { name: 'Delete' }).click()
  await expect(firstCard).toBeVisible()

  const secondChooserPromise = page.waitForEvent('filechooser')
  await page.getByRole('button', { name: '＋ Upload', exact: true }).click()
  const secondChooser = await secondChooserPromise
  const secondUploadPromise = page.waitForResponse((response) => /\/api\/v1\/vendors\/\d+\/media$/.test(response.url()) && response.request().method() === 'POST')
  await secondChooser.setFiles(secondImage)
  expect((await secondUploadPromise).status()).toBe(201)
  await expect(page.locator('.group').filter({ hasText: 'farahna_architecture_diagram' }).first()).toBeVisible()
})

test('active vendor renewal and paid/credited promotion checkout controls', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Billing & commission', 'billing')
  await expect(page.getByText('Current plan', { exact: true }).first()).toBeVisible()

  if (await page.getByRole('button', { name: 'Renew securely' }).isVisible()) {
    const renewPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/billing/subscription/renew') && response.request().method() === 'POST')
    await page.getByRole('button', { name: 'Renew securely' }).click()
    expect((await renewPromise).status()).toBe(202)
    const settlePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/billing\/orders\/[^/]+\/test-confirm$/.test(response.url()) && response.request().method() === 'POST')
    await page.getByRole('button', { name: 'Confirm local test payment' }).click()
    expect((await settlePromise).status()).toBe(200)
  }

  const funding = page.getByLabel('Funding')
  await funding.selectOption('payment')
  await page.getByLabel('Placement').selectOption('search')
  await page.getByLabel('Days').fill('7')
  const paidPromotionPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/promotions') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Create promotion order' }).click()
  expect((await paidPromotionPromise).status()).toBe(202)
  const settlePromotionPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/promotion-orders\/[^/]+\/test-confirm$/.test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Confirm local test payment' }).click()
  expect((await settlePromotionPromise).status()).toBe(201)

  await funding.selectOption('plan_credit')
  await page.getByLabel('Placement').selectOption('category')
  await page.getByLabel('Days').fill('8')
  const creditedPromotionPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/promotions') && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Create promotion order' }).click()
  expect((await creditedPromotionPromise).status()).toBe(201)
})

test('starter vendor choose-plan, trial billing, settlement, and cancel controls', async ({ page }) => {
  await login(page, starterVendorEmail, '/dashboard')
  await selectSection(page, 'Billing & commission', 'billing')
  const growthCard = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Growth', exact: true }) })
  const requestPlanPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/billing/subscription') && response.request().method() === 'POST')
  await growthCard.getByRole('button').click()
  expect([200, 201, 202]).toContain((await requestPlanPromise).status())

  if (await growthCard.getByRole('button', { name: 'Set up paid billing' }).isVisible()) {
    const setupPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/billing/subscription') && response.request().method() === 'POST')
    await growthCard.getByRole('button', { name: 'Set up paid billing' }).click()
    expect((await setupPromise).status()).toBe(202)
  }
  if (await page.getByRole('button', { name: 'Confirm local test payment' }).isVisible()) {
    const settlePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/billing\/orders\/[^/]+\/test-confirm$/.test(response.url()) && response.request().method() === 'POST')
    await page.getByRole('button', { name: 'Confirm local test payment' }).click()
    expect((await settlePromise).status()).toBe(200)
  }

  page.once('dialog', (dialog) => dialog.dismiss())
  await page.getByRole('button', { name: 'Cancel to Starter' }).click()
  await expect(page.getByRole('button', { name: 'Cancel to Starter' })).toBeVisible()
  const cancelPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/vendor/billing/subscription') && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await page.getByRole('button', { name: 'Cancel to Starter' }).click()
  expect((await cancelPromise).status()).toBe(200)
  await expect(page.getByRole('heading', { name: 'Starter', exact: true }).first()).toBeVisible()
})

test('vendor inquiry status, quote editor, quote submit, and filter controls', async ({ page, request }) => {
  const [contactInquiry, declineInquiry, quoteInquiry] = await createCustomerInquiries(request)
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Inquiries', 'inquiries')

  const contactedRow = page.getByText(contactInquiry.reference, { exact: true }).locator('..')
  const contactedPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/inquiries\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await contactedRow.getByRole('button', { name: 'Mark contacted' }).click()
  expect((await contactedPromise).status()).toBe(200)
  await expect(contactedRow.getByText('contacted', { exact: true })).toBeVisible()

  const declinedRow = page.getByText(declineInquiry.reference, { exact: true }).locator('..')
  const declinePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/inquiries\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await declinedRow.getByRole('button', { name: 'Decline' }).click()
  expect((await declinePromise).status()).toBe(200)
  await expect(declinedRow.getByText('declined', { exact: true })).toBeVisible()

  const quoteRow = page.getByText(quoteInquiry.reference, { exact: true }).locator('..')
  await quoteRow.getByRole('button', { name: 'Quote' }).click()
  await expect(page.getByRole('heading', { name: `Quote ${quoteInquiry.reference}` })).toBeVisible()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await expect(page.getByRole('heading', { name: `Quote ${quoteInquiry.reference}` })).toBeHidden()
  await quoteRow.getByRole('button', { name: 'Quote' }).click()
  await page.getByLabel('Time period').selectOption('daytime')
  await page.getByLabel('Total (EGP)').fill('45000')
  await page.getByLabel('Deposit (EGP)').fill('9000')
  await page.getByLabel('Commercial notes').fill('Versioned quote created by the browser control audit.')
  const quotePromise = page.waitForResponse((response) => /\/api\/v1\/inquiries\/\d+\/quotes$/.test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Send versioned quote' }).click()
  expect((await quotePromise).status()).toBe(201)

  const quotedRow = page.getByText(quoteInquiry.reference, { exact: true }).locator('..')
  await quotedRow.getByRole('button', { name: 'New version' }).click()
  await expect(page.getByRole('heading', { name: `Quote ${quoteInquiry.reference}` })).toBeVisible()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()

  const filterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/vendor/inquiries?status=declined') && response.request().method() === 'GET')
  await page.getByRole('combobox').selectOption('declined')
  expect((await filterPromise).status()).toBe(200)
  await expect(page.getByText(declineInquiry.reference, { exact: true })).toBeVisible()
})

test('vendor revealed-contact WhatsApp control', async ({ page }) => {
  await page.addInitScript(() => {
    window.__auditOpenedUrls = []
    window.open = (url) => { window.__auditOpenedUrls.push(String(url)); return null }
  })
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Inquiries', 'inquiries')
  const whatsapp = page.getByRole('button', { name: 'WhatsApp' }).first()
  await expect(whatsapp).toBeVisible()
  await whatsapp.click()
  await expect.poll(() => page.evaluate(() => window.__auditOpenedUrls.some((url) => url.startsWith('https://wa.me/')))).toBeTruthy()
})

test('vendor booking filter and cancellation-dialog controls', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Bookings', 'bookings')
  const bookingRow = page.getByText('BKG-SEED-GROWTH', { exact: true }).locator('..')
  page.once('dialog', (dialog) => dialog.dismiss())
  await bookingRow.getByRole('button', { name: 'Cancel' }).click()
  await expect(bookingRow.getByText('deposit paid', { exact: true })).toBeVisible()
  const completePromise = page.waitForResponse((response) => /\/api\/v1\/bookings\/\d+\/complete$/.test(response.url()) && response.request().method() === 'PATCH')
  await bookingRow.getByRole('button', { name: 'Mark completed' }).click()
  expect((await completePromise).status()).toBe(200)
  await expect(bookingRow.getByText('completed', { exact: true })).toBeVisible()

  const completedFilterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/bookings?') && response.url().includes('status=completed') && response.request().method() === 'GET')
  await page.getByRole('combobox').selectOption('completed')
  expect((await completedFilterPromise).status()).toBe(200)
  await expect(page.getByText('BKG-SEED-REVIEWED', { exact: true })).toBeVisible()
  const allFilterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/bookings?') && !response.url().includes('status=') && response.request().method() === 'GET')
  await page.getByRole('combobox').selectOption('')
  expect((await allFilterPromise).status()).toBe(200)
})

test('admin onboarding, vendor search/filter, feature, suspend, restore, and section controls', async ({ page }) => {
  await login(page, adminEmail, '/admin')
  await expect(page.getByRole('heading', { name: 'Conversion funnel' })).toBeVisible()

  await selectSection(page, 'Vendor onboarding', 'vendor-onboarding')
  const approveRow = page.getByText('Lamia Bridal Beauty', { exact: true }).locator('..')
  const approvePromise = page.waitForResponse((response) => /\/api\/v1\/admin\/vendors\/\d+\/approve$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['0', 'Identity and listing details verified by QA'], async () => {
    await approveRow.getByRole('button', { name: 'Approve' }).click()
  })
  expect((await approvePromise).status()).toBe(200)
  await expect(page.getByText('Lamia Bridal Beauty', { exact: true })).toBeHidden()

  const rejectRow = page.getByText('Outside Market Hall', { exact: true }).locator('..')
  const rejectPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/vendors\/\d+\/reject$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['Listing is outside the supported marketplace area.'], async () => {
    await rejectRow.getByRole('button', { name: 'Reject' }).click()
  })
  expect((await rejectPromise).status()).toBe(200)
  await expect(page.getByText('Outside Market Hall', { exact: true })).toBeHidden()

  await selectSection(page, 'Vendors', 'vendors')
  await page.getByPlaceholder('Search vendors…').fill('Delta')
  const searchPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/vendors?') && response.url().includes('q=Delta'))
  await page.getByRole('button', { name: 'Search' }).click()
  expect((await searchPromise).status()).toBe(200)
  const vendorRow = page.getByRole('row', { name: /Delta Lens Studio/ })
  await expect(vendorRow).toBeVisible()

  const featurePromise = page.waitForResponse((response) => /\/api\/v1\/admin\/vendors\/\d+\/feature$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['Strong marketplace profile'], async () => {
    await vendorRow.getByRole('button', { name: 'Feature' }).click()
  })
  expect((await featurePromise).status()).toBe(200)
  await expect(vendorRow.getByRole('button', { name: 'Unfeature' })).toBeVisible()

  const unfeaturePromise = page.waitForResponse((response) => /\/api\/v1\/admin\/vendors\/\d+\/feature$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['Audit state restoration'], async () => {
    await vendorRow.getByRole('button', { name: 'Unfeature' }).click()
  })
  expect((await unfeaturePromise).status()).toBe(200)

  const suspendPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/vendors\/\d+\/suspend$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['Temporary QA suspension check'], async () => {
    await vendorRow.getByRole('button', { name: 'Suspend' }).click()
  })
  expect((await suspendPromise).status()).toBe(200)
  await expect(vendorRow.getByRole('button', { name: 'Restore' })).toBeVisible()

  const restorePromise = page.waitForResponse((response) => /\/api\/v1\/admin\/vendors\/\d+\/suspend$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['QA suspension check completed'], async () => {
    await vendorRow.getByRole('button', { name: 'Restore' }).click()
  })
  expect((await restorePromise).status()).toBe(200)

  const activeFilterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/vendors?') && response.url().includes('status=active'))
  await page.getByRole('combobox').selectOption('active')
  expect((await activeFilterPromise).status()).toBe(200)

  for (const [label, key] of [
    ['Dashboard', 'dashboard'], ['Moderation', 'moderation'], ['Reviews', 'reviews'],
    ['Disputes', 'disputes'], ['Support', 'support'], ['Commission & ROI', 'commission-roi'],
  ]) await selectSection(page, label, key)
})

test('admin Campaigns and Reports controls expose incomplete placeholder pages', async ({ page }) => {
  test.fail(true, 'Campaigns and Reports are navigation-only placeholders, not implemented features.')
  await login(page, adminEmail, '/admin')
  await selectSection(page, 'Campaigns', 'campaigns')
  const campaignsPlaceholder = await page.getByText(/build next using the same shell/).count()
  await selectSection(page, 'Reports', 'reports')
  const reportsPlaceholder = await page.getByText(/build next using the same shell/).count()
  expect(campaignsPlaceholder + reportsPlaceholder).toBe(0)
})

test('admin media, promotion, and appeal moderation controls', async ({ page }) => {
  await login(page, adminEmail, '/admin')
  await selectSection(page, 'Moderation', 'moderation')

  const approvedMedia = page.locator('article').filter({ hasText: 'farahna_database_ERD' }).first()
  const approvedPreviewPromise = page.waitForResponse((response) => /\/api\/v1\/media\/\d+\/owner-content$/.test(response.url()) && response.request().method() === 'GET')
  await approvedMedia.getByRole('button', { name: 'Load private preview' }).click()
  expect((await approvedPreviewPromise).status()).toBe(200)
  const approveMediaPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/media\/\d+\/moderate$/.test(response.url()) && response.request().method() === 'PATCH')
  await approvedMedia.getByRole('button', { name: 'Approve' }).click()
  expect((await approveMediaPromise).status()).toBe(200)

  const rejectedMedia = page.locator('article').filter({ hasText: 'farahna_architecture_diagram' }).first()
  const rejectedPreviewPromise = page.waitForResponse((response) => /\/api\/v1\/media\/\d+\/owner-content$/.test(response.url()) && response.request().method() === 'GET')
  await rejectedMedia.getByRole('button', { name: 'Load private preview' }).click()
  expect((await rejectedPreviewPromise).status()).toBe(200)
  const rejectMediaPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/media\/\d+\/moderate$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['Image is not suitable for a public vendor gallery.'], async () => {
    await rejectedMedia.getByRole('button', { name: 'Reject' }).click()
  })
  expect((await rejectMediaPromise).status()).toBe(200)

  const promotionsPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/promotions?') && response.request().method() === 'GET')
  await page.getByRole('button', { name: 'Promotions', exact: true }).click()
  expect((await promotionsPromise).status()).toBe(200)
  const firstPromotion = page.locator('article').first()
  const approvePromotionPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/promotions\/\d+\/approve$/.test(response.url()) && response.request().method() === 'PATCH')
  const promotionRefreshPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/promotions?') && response.request().method() === 'GET')
  await firstPromotion.getByRole('button', { name: 'Approve' }).click()
  expect((await approvePromotionPromise).status()).toBe(200)
  expect((await promotionRefreshPromise).status()).toBe(200)
  const remainingPromotion = page.locator('article').first()
  await expect(remainingPromotion.getByRole('button', { name: 'Reject' })).toBeVisible()
  const rejectPromotionPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/promotions\/\d+\/reject$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['Placement conflicts with current editorial policy.'], async () => {
    await remainingPromotion.getByRole('button', { name: 'Reject' }).click()
  })
  expect((await rejectPromotionPromise).status()).toBe(200)

  const appealsPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/suspension-appeals?') && response.request().method() === 'GET')
  await page.getByRole('button', { name: 'Appeals', exact: true }).click()
  expect((await appealsPromise).status()).toBe(200)
  await expect(page.getByText('Lamia Beauty Owner', { exact: false })).toBeVisible()
  await expect(page.getByText('Outside Market Owner', { exact: false })).toBeVisible()
  const mediaTabPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/media?') && response.request().method() === 'GET')
  await page.getByRole('button', { name: 'Media', exact: true }).click()
  expect((await mediaTabPromise).status()).toBe(200)
})

test('admin lift-suspension and reject-appeal controls', async ({ page }) => {
  await login(page, adminEmail, '/admin')
  await selectSection(page, 'Moderation', 'moderation')
  const appealsPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/suspension-appeals?') && response.request().method() === 'GET')
  await page.getByRole('button', { name: 'Appeals', exact: true }).click()
  expect((await appealsPromise).status()).toBe(200)

  const liftRow = page.locator('article').filter({ hasText: 'Lamia Beauty Owner' })
  await expect(liftRow).toBeVisible()
  const liftPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/suspension-appeals\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  const liftRefreshPromise = page.waitForResponse((response) => response.url().includes('/api/v1/admin/suspension-appeals?') && response.request().method() === 'GET')
  await acceptDialogs(page, ['Ownership and identity evidence verified by the browser audit.'], async () => {
    await liftRow.getByRole('button', { name: 'Lift suspension' }).click()
  })
  expect((await liftPromise).status()).toBe(200)
  expect((await liftRefreshPromise).status()).toBe(200)
  await expect(liftRow).toBeHidden()

  const rejectRow = page.locator('article').filter({ hasText: 'Outside Market Owner' })
  await expect(rejectRow).toBeVisible()
  const rejectPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/suspension-appeals\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await acceptDialogs(page, ['The supplied appeal does not resolve the service-area violation.'], async () => {
    await rejectRow.getByRole('button', { name: 'Reject appeal' }).click()
  })
  expect((await rejectPromise).status()).toBe(200)
  await expect(rejectRow).toBeHidden()
})

test('vendor approved-media cover and permanent delete controls', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Media', 'media')
  const approvedCard = page.locator('.group').filter({ hasText: 'farahna_database_ERD' }).first()
  await approvedCard.hover()
  const coverPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/media\/\d+\/cover$/.test(response.url()) && response.request().method() === 'PATCH')
  await approvedCard.getByRole('button', { name: 'Set cover' }).click()
  expect((await coverPromise).status()).toBe(200)
  await expect(approvedCard.getByText('Cover', { exact: true })).toBeVisible()

  const rejectedCard = page.locator('.group').filter({ hasText: 'farahna_architecture_diagram' }).first()
  await rejectedCard.hover()
  const rejectDeletePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/media\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await rejectedCard.getByRole('button', { name: 'Delete' }).click()
  expect((await rejectDeletePromise).status()).toBe(204)

  await approvedCard.hover()
  const approveDeletePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/media\/\d+$/.test(response.url()) && response.request().method() === 'DELETE')
  page.once('dialog', (dialog) => dialog.accept())
  await approvedCard.getByRole('button', { name: 'Delete' }).click()
  expect((await approveDeletePromise).status()).toBe(204)
})

test('admin review moderation, dispute decision, and support management controls', async ({ page }) => {
  await login(page, adminEmail, '/admin')

  await selectSection(page, 'Reviews', 'reviews')
  await expect(page.getByRole('heading', { name: 'Review moderation' })).toBeVisible()
  await page.getByPlaceholder('Reason required to hide').fill('short')
  await page.getByRole('button', { name: 'Hide review' }).click()
  await expect(page.getByText('Enter a moderation reason of at least 10 characters.')).toBeVisible()
  await page.getByPlaceholder('Reason required to hide').fill('Temporary browser moderation audit reason.')
  const hideReviewPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/reviews\/\d+\/moderate$/.test(response.url()) && response.request().method() === 'PATCH')
  await page.getByRole('button', { name: 'Hide review' }).click()
  expect((await hideReviewPromise).status()).toBe(200)
  const republishReviewPromise = page.waitForResponse((response) => /\/api\/v1\/admin\/reviews\/\d+\/moderate$/.test(response.url()) && response.request().method() === 'PATCH')
  await page.getByRole('button', { name: 'Republish' }).click()
  expect((await republishReviewPromise).status()).toBe(200)

  await selectSection(page, 'Disputes', 'disputes')
  await page.getByRole('button', { name: /DSP-SEED-OPEN/ }).click()
  await page.getByLabel('Resolution').selectOption('no_action')
  await page.getByLabel('Decision notes').fill('The seeded dispute was reviewed during the browser control audit.')
  const resolvePromise = page.waitForResponse((response) => /\/api\/v1\/admin\/disputes\/\d+\/resolve$/.test(response.url()) && response.request().method() === 'PATCH')
  await page.getByRole('button', { name: 'Confirm decision' }).click()
  expect((await resolvePromise).status()).toBe(200)
  const resolvedFilterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/disputes?status=resolved') && response.request().method() === 'GET')
  await page.getByRole('combobox').first().selectOption('resolved')
  expect((await resolvedFilterPromise).status()).toBe(200)
  await expect(page.getByRole('button', { name: /DSP-SEED-OPEN/ })).toBeVisible()

  await selectSection(page, 'Support', 'support')
  const supportSection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Support center' }) })
  await supportSection.getByRole('button', { name: /Question about protected deposit/ }).click()
  const filterSelects = supportSection.locator(':scope > div > div:first-child select')
  const priorityFilterPromise = page.waitForResponse((response) => response.url().includes('/api/v1/support/tickets?') && response.url().includes('priority=high') && response.request().method() === 'GET')
  await filterSelects.nth(1).selectOption('high')
  expect((await priorityFilterPromise).status()).toBe(200)

  const managementSelects = supportSection.locator('article header select')
  const priorityUpdatePromise = page.waitForResponse((response) => /\/api\/v1\/support\/tickets\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await managementSelects.nth(0).selectOption('urgent')
  expect((await priorityUpdatePromise).status()).toBe(200)
  const statusUpdatePromise = page.waitForResponse((response) => /\/api\/v1\/support\/tickets\/\d+$/.test(response.url()) && response.request().method() === 'PATCH')
  await managementSelects.nth(1).selectOption('pending_staff')
  expect((await statusUpdatePromise).status()).toBe(200)

  await supportSection.getByPlaceholder('Write a reply…').fill('Internal browser-audit note for the support workflow.')
  await supportSection.getByLabel('Internal note').check()
  const replyPromise = page.waitForResponse((response) => /\/api\/v1\/support\/tickets\/\d+\/comments$/.test(response.url()) && response.request().method() === 'POST')
  await supportSection.getByRole('button', { name: 'Send reply' }).click()
  expect((await replyPromise).status()).toBe(201)
  await expect(supportSection.getByText('Internal browser-audit note for the support workflow.')).toBeVisible()
})

test('vendor public review response control', async ({ page }) => {
  await login(page, vendorEmail, '/dashboard')
  await selectSection(page, 'Reviews', 'reviews')
  const responseInput = page.getByPlaceholder(/public response/)
  await responseInput.fill('Thank you from the browser control audit.')
  const responsePromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/reviews\/\d+\/respond$/.test(response.url()) && response.request().method() === 'PATCH')
  await page.getByRole('button', { name: 'Respond' }).click()
  expect((await responsePromise).status()).toBe(200)
  await expect(page.getByText(/Vendor response:/)).toBeVisible()
})

test('unowned listing search, claim-back, validation, verification, and console controls', async ({ page }) => {
  await login(page, 'makeup@farahna.test', '/dashboard')
  const initialSearchPromise = page.waitForResponse((response) => response.url().includes('/api/v1/vendor/claimable?') && response.request().method() === 'GET')
  await page.goto('/claim')
  expect((await initialSearchPromise).status()).toBe(422)
  await page.getByPlaceholder('Search your business name…').fill('Lamia')
  const searchPromise = page.waitForResponse((response) => response.url().includes('/api/v1/vendor/claimable?') && response.url().includes('q=Lamia'))
  await page.getByRole('button', { name: 'Search', exact: true }).click()
  expect((await searchPromise).status()).toBe(200)
  await expect(page.getByText('Lamia Bridal Beauty', { exact: true })).toBeVisible()

  await page.route('**/api/v1/vendor/claim/*/otp', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Test fixture', masked_phone: '••••0005', dev_code: '111111' }),
    })
  }, { times: 1 })
  await page.getByRole('button', { name: 'This is my business' }).click()
  await expect(page.getByRole('heading', { name: 'Verify ownership' })).toBeVisible()
  await page.getByRole('button', { name: 'Back', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Claim your business' })).toBeVisible()

  const otpPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/claim\/\d+\/otp$/.test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'This is my business' }).click()
  const otpResponse = await otpPromise
  expect(otpResponse.status()).toBe(200)
  const otp = await otpResponse.json()
  const codeInput = page.getByPlaceholder('••••••')
  await codeInput.fill('123')
  await page.getByRole('button', { name: 'Verify & claim' }).click()
  await expect(page.getByText('Enter the 6-digit code')).toBeVisible()
  await codeInput.fill(otp.dev_code)
  const claimPromise = page.waitForResponse((response) => /\/api\/v1\/vendor\/claim\/\d+$/.test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Verify & claim' }).click()
  expect((await claimPromise).status()).toBe(200)
  await expect(page.getByRole('heading', { name: 'Claim submitted' })).toBeVisible()
  await page.getByRole('link', { name: 'Go to my console' }).click()
  await expect(page).toHaveURL(/\/dashboard$/)
})

test('notification pagination and individual notification action controls', async ({ page }) => {
  const dashboardSettled = page.waitForResponse((response) => response.url().includes('/api/v1/inquiries') && response.request().method() === 'GET')
  await login(page, 'couple@farahna.test', '/account')
  await dashboardSettled
  const bell = page.getByRole('button', { name: 'Notifications', exact: true })
  await expect(bell).toBeVisible()
  await bell.click()
  await expect(bell).toHaveAttribute('aria-expanded', 'true')
  const panel = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Notifications' }) })
  await expect(panel).toBeVisible()
  const loadOlder = panel.getByRole('button', { name: 'Load older notifications' })
  await expect(loadOlder).toBeVisible()
  const olderPromise = page.waitForResponse((response) => response.url().includes('/api/v1/notifications?') && response.url().includes('page=2') && response.request().method() === 'GET')
  await loadOlder.click()
  expect((await olderPromise).status()).toBe(200)
  expect(await panel.locator('div.max-h-96 > button').count()).toBeGreaterThan(8)

  const unreadNotification = panel.locator('div.max-h-96 > button.bg-primary-050\\/60').first()
  await expect(unreadNotification).toBeVisible()
  const readPromise = page.waitForResponse((response) => /\/api\/v1\/notifications\/[^/]+\/read$/.test(response.url()) && response.request().method() === 'PATCH')
  await unreadNotification.click()
  expect((await readPromise).status()).toBe(200)
  await expect(page).toHaveURL(/\/account\?section=/)
})
