import { expect, test } from '@playwright/test'
import { cacheSession, login, seededPassword } from './helpers.js'

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

const apiBase = 'http://127.0.0.1:8000/api/v1'

function daysFromNow(days) {
  return new Date(Date.now() + days * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
}

async function tokenFor(request, loginName, deviceName) {
  const response = await request.post(`${apiBase}/auth/login`, {
    headers: { Accept: 'application/json' },
    data: { login: loginName, password: seededPassword, device_name: deviceName },
  })
  expect(response.status()).toBe(200)
  return response.json()
}

async function prepareQuotedInquiry(request) {
  const customerAuth = await tokenFor(request, 'couple@farahna.test', 'payment-button-customer')
  const vendorAuth = await tokenFor(request, 'photo@farahna.test', 'payment-button-vendor')
  const customerToken = customerAuth.token
  const vendorToken = vendorAuth.token
  cacheSession('couple@farahna.test', customerAuth)
  cacheSession('photo@farahna.test', vendorAuth)
  const vendorResponse = await request.get(`${apiBase}/vendors/delta-lens-mansoura`, {
    headers: { Accept: 'application/json' },
  })
  expect(vendorResponse.status()).toBe(200)
  const vendor = (await vendorResponse.json()).data
  const eventDate = daysFromNow(180)
  const suffix = Date.now()
  const inquiryResponse = await request.post(`${apiBase}/inquiries`, {
    headers: {
      Accept: 'application/json',
      Authorization: `Bearer ${customerToken}`,
      'Idempotency-Key': `payment-button-inquiry-${suffix}`,
    },
    data: {
      vendor_id: vendor.id,
      event_type: 'wedding',
      event_date: eventDate,
      time_slot: 'flexible',
      guest_count: 125,
      budget_min: 25_000,
      budget_max: 60_000,
      message: `Protected payment button audit ${suffix}`,
      contact_consent: true,
    },
  })
  expect(inquiryResponse.status()).toBe(201)
  const inquiry = (await inquiryResponse.json()).data

  const quoteResponse = await request.post(`${apiBase}/inquiries/${inquiry.id}/quotes`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${vendorToken}` },
    data: {
      event_date: eventDate,
      time_slot: 'daytime',
      starts_at: '10:00',
      ends_at: '12:00',
      guest_count: 125,
      total_amount: 48_000,
      deposit_amount: 9_600,
      currency: 'EGP',
      valid_until: new Date(Date.now() + 2 * 24 * 60 * 60 * 1000).toISOString(),
      terms: { vendor_notes: 'Prepared by the protected-payment browser audit.' },
    },
  })
  expect(quoteResponse.status()).toBe(201)
  const quoteVersion = (await quoteResponse.json()).data

  return { customerToken, vendorToken, vendor, inquiry, quoteVersion }
}

async function preparePendingBooking(request) {
  const prepared = await prepareQuotedInquiry(request)
  const { customerToken, quoteVersion } = prepared
  const acceptResponse = await request.post(`${apiBase}/quote-versions/${quoteVersion.id}/accept`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${customerToken}` },
  })
  expect(acceptResponse.status()).toBe(201)
  const booking = (await acceptResponse.json()).data

  return { ...prepared, booking }
}

test('customer Pay deposit confirmation, settlement, conversation creation, and vendor cancel controls', async ({ page, request }) => {
  const { booking, customerToken } = await preparePendingBooking(request)
  const beforeResponse = await request.get(`${apiBase}/conversations`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${customerToken}` },
  })
  expect(beforeResponse.status()).toBe(200)
  const before = (await beforeResponse.json()).data || []
  expect(before.some((conversation) => conversation.booking?.id === booking.id)).toBe(false)

  await login(page, 'couple@farahna.test', '/account')
  await page.locator('aside').first().getByRole('button', { name: 'Bookings', exact: true }).click()
  await expect(page).toHaveURL(/[?&]section=bookings/)
  const bookingCard = page.locator('main section > div').filter({ hasText: booking.reference }).first()
  await expect(bookingCard).toBeVisible()

  page.once('dialog', (dialog) => dialog.dismiss())
  await bookingCard.getByRole('button', { name: 'Pay deposit' }).click()
  await expect(bookingCard.getByRole('button', { name: 'Pay deposit' })).toBeVisible()

  const initiatePromise = page.waitForResponse((response) => new RegExp(`/api/v1/bookings/${booking.id}/pay$`).test(response.url()) && response.request().method() === 'POST')
  const confirmPromise = page.waitForResponse((response) => /\/api\/v1\/payments\/\d+\/test-confirm$/.test(response.url()) && response.request().method() === 'POST')
  page.once('dialog', (dialog) => dialog.accept())
  await bookingCard.getByRole('button', { name: 'Pay deposit' }).click()
  expect((await initiatePromise).status()).toBe(200)
  expect((await confirmPromise).status()).toBe(200)
  await expect(bookingCard.getByText('deposit paid', { exact: true })).toBeVisible()

  const afterResponse = await request.get(`${apiBase}/conversations`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${customerToken}` },
  })
  expect(afterResponse.status()).toBe(200)
  const after = (await afterResponse.json()).data || []
  expect(after.some((conversation) => conversation.booking?.id === booking.id)).toBe(true)

  await page.locator('aside').first().getByRole('button', { name: 'Messages', exact: true }).click()
  await expect(page.getByText(booking.reference, { exact: false }).first()).toBeVisible()

  const logoutPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/logout'))
  await page.getByRole('button', { name: 'Log out' }).click()
  expect([200, 204]).toContain((await logoutPromise).status())
  await login(page, 'photo@farahna.test', '/dashboard')
  await page.locator('aside').first().getByRole('button', { name: 'Bookings', exact: true }).click()
  const vendorRow = page.getByRole('row', { name: new RegExp(booking.reference) })
  const cancelPromise = page.waitForResponse((response) => new RegExp(`/api/v1/bookings/${booking.id}/cancel$`).test(response.url()) && response.request().method() === 'PATCH')
  page.once('dialog', (dialog) => dialog.accept('Browser audit cancellation reason'))
  await vendorRow.getByRole('button', { name: 'Cancel' }).click()
  expect((await cancelPromise).status()).toBe(200)
  await expect(vendorRow.getByText('cancelled', { exact: true })).toBeVisible()
})

test('customer quote review, close, cancel, and accept buttons with isolated inquiry-read fixture', async ({ page, request }) => {
  const { customerToken, vendorToken, vendor, inquiry, quoteVersion } = await prepareQuotedInquiry(request)
  const inquiryFixture = {
    ...inquiry,
    status: 'quoted',
    vendor: { id: vendor.id, business_name: vendor.business_name, slug: vendor.slug },
    quote: { id: quoteVersion.id, status: 'sent', latest_version: quoteVersion },
  }
  await page.route('**/api/v1/inquiries?**', async (route) => {
    if (route.request().method() !== 'GET') return route.continue()
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: [inquiryFixture], links: {}, meta: {} }),
    })
  })

  await login(page, 'couple@farahna.test', '/account')
  const inquiryRow = page.getByRole('row', { name: new RegExp(inquiry.reference) })
  await inquiryRow.getByRole('button', { name: 'Review & accept' }).click()
  await expect(page.getByText('Confirm quote version 1')).toBeVisible()
  await inquiryRow.getByRole('button', { name: 'Close review' }).click()
  await expect(page.getByText('Confirm quote version 1')).toBeHidden()

  await inquiryRow.getByRole('button', { name: 'Review & accept' }).click()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await expect(page.getByText('Confirm quote version 1')).toBeHidden()

  await inquiryRow.getByRole('button', { name: 'Review & accept' }).click()
  const acceptPromise = page.waitForResponse((response) => new RegExp(`/api/v1/quote-versions/${quoteVersion.id}/accept$`).test(response.url()) && response.request().method() === 'POST')
  await page.getByRole('button', { name: 'Accept quote & create booking' }).click()
  const acceptResponse = await acceptPromise
  expect(acceptResponse.status()).toBe(201)
  const booking = (await acceptResponse.json()).data

  const cleanupResponse = await request.patch(`${apiBase}/bookings/${booking.id}/cancel`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${vendorToken}` },
    data: { reason: 'Quote-button audit cleanup' },
  })
  expect(cleanupResponse.status()).toBe(200)
  expect(customerToken).toBeTruthy()
})
