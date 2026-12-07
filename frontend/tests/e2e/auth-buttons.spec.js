import { expect, test } from '@playwright/test'

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

function uniqueIdentity(prefix) {
  const suffix = `${Date.now()}${Math.floor(Math.random() * 1000)}`
  return {
    email: `${prefix}-${suffix}@farahna.test`,
    phone: `+2015${suffix.slice(-8)}`,
  }
}

async function responseJson(response) {
  expect(response.ok(), await response.text()).toBeTruthy()
  return response.json()
}

test('registration, email verification, logout, password recovery, and new password login', async ({ page }) => {
  const identity = uniqueIdentity('button-audit')
  const originalPassword = 'AuditPassword123!'
  const replacementPassword = 'AuditReplacement456!'

  await page.goto('/login')
  await page.getByRole('button', { name: 'Create account', exact: true }).click()

  await page.getByRole('button', { name: 'Vendor', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Vendor', exact: true })).toHaveClass(/border-primary-700/)
  await page.getByRole('button', { name: 'Couple / Customer', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Couple / Customer', exact: true })).toHaveClass(/border-primary-700/)

  await page.locator('button[type="submit"]').click()
  await expect(page.getByText('Name is required.')).toBeVisible()
  await expect(page.getByText('Enter a valid email address.')).toBeVisible()
  await expect(page.getByText('Password is required.')).toBeVisible()

  await page.getByLabel('Full name').fill('Browser Button Audit')
  await page.getByLabel('Email', { exact: true }).fill(identity.email)
  await page.getByLabel(/Phone/).fill(identity.phone)
  await page.getByLabel('Password', { exact: true }).fill(originalPassword)
  await page.getByLabel('Confirm password').fill(originalPassword)
  await page.locator('#auth-accept-terms').check()

  const registrationPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/register'))
  await page.getByRole('button', { name: 'Create account', exact: true }).last().click()
  const registration = await responseJson(await registrationPromise)
  expect(registration.dev_code).toMatch(/^\d{6}$/)
  await expect(page.getByLabel('Email verification code')).toBeVisible()

  await page.getByRole('button', { name: /Change registration details/ }).click()
  await expect(page.getByLabel('Full name')).toHaveValue('Browser Button Audit')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.getByLabel('Email or Egyptian phone').fill(identity.email)
  await page.getByLabel('Password').fill(originalPassword)

  const unverifiedLoginPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/login'))
  await page.locator('button[type="submit"]').click()
  expect((await unverifiedLoginPromise).status()).toBe(403)
  await expect(page.getByLabel('Email verification code')).toBeVisible()

  const resendPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/email/verification/request'))
  await page.getByRole('button', { name: 'Resend verification code' }).click()
  expect([200, 429]).toContain((await resendPromise).status())

  await page.getByLabel('Email verification code').fill(registration.dev_code)
  const verificationPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/email/verify'))
  await page.getByRole('button', { name: 'Verify & finish' }).click()
  expect((await verificationPromise).status()).toBe(200)
  await expect(page).toHaveURL(/\/account(?:\?.*)?$/)

  const logoutPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/logout'))
  await page.getByRole('button', { name: 'Log out' }).click()
  expect([200, 204]).toContain((await logoutPromise).status())
  await expect(page).toHaveURL(/\/login$/)

  await page.getByLabel('Email or Egyptian phone').fill(identity.email)
  await page.getByRole('button', { name: 'Forgot password?' }).click()
  await expect(page.getByLabel('Email', { exact: true })).toHaveValue(identity.email)
  await page.getByLabel('Email', { exact: true }).fill('not-an-email')
  await page.getByRole('button', { name: 'Send reset code' }).click()
  await expect(page.getByText('Enter a valid email address.')).toBeVisible()

  await page.getByLabel('Email', { exact: true }).fill(identity.email)
  const recoveryPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/password/forgot'))
  await page.getByRole('button', { name: 'Send reset code' }).click()
  const recovery = await responseJson(await recoveryPromise)
  expect(recovery.dev_code).toMatch(/^\d{6}$/)

  await page.getByLabel('Reset code').fill('123')
  await page.getByLabel('New password', { exact: true }).fill('short')
  await page.getByLabel('Confirm new password', { exact: true }).fill('different')
  await page.getByRole('button', { name: 'Reset password' }).click()
  await expect(page.getByText('Enter the 6-digit code.')).toBeVisible()
  await expect(page.getByText('Password must be at least 10 characters.')).toBeVisible()

  const resendResetPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/password/forgot'))
  await page.getByRole('button', { name: 'Resend reset code' }).click()
  const resendResetResponse = await resendResetPromise
  expect([200, 429]).toContain(resendResetResponse.status())
  const resetCode = resendResetResponse.ok() ? (await resendResetResponse.json()).dev_code : recovery.dev_code
  expect(resetCode).toMatch(/^\d{6}$/)
  await page.getByLabel('Reset code').fill(resetCode)
  await page.getByLabel('New password', { exact: true }).fill(replacementPassword)
  await page.getByLabel('Confirm new password', { exact: true }).fill(replacementPassword)
  const resetPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/password/reset'))
  await page.getByRole('button', { name: 'Reset password' }).click()
  expect((await resetPromise).status()).toBe(200)
  await expect(page.getByRole('status')).toContainText(/password has been reset/i)

  await page.getByLabel('Password').fill(replacementPassword)
  await page.locator('button[type="submit"]').click()
  await expect(page).toHaveURL(/\/account(?:\?.*)?$/)
})

test('password-recovery back controls return to sign in', async ({ page }) => {
  await page.goto('/login')
  await page.getByRole('button', { name: 'Forgot password?' }).click()
  await expect(page.getByLabel('Email', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: '← Back to sign in' }).click()
  await expect(page.getByLabel('Email or Egyptian phone')).toBeVisible()

  await page.getByRole('button', { name: 'Forgot password?' }).click()
  await page.getByLabel('Email', { exact: true }).fill('couple@farahna.test')
  const requestPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/password/forgot'))
  await page.getByRole('button', { name: 'Send reset code' }).click()
  expect((await requestPromise).status()).toBe(200)
  await expect(page.getByLabel('Reset code')).toBeVisible()
  await page.getByRole('button', { name: '← Back to sign in' }).click()
  await expect(page.getByLabel('Email or Egyptian phone')).toBeVisible()
})

test('phone OTP mode, channel buttons, change, resend throttle, verify, and back button', async ({ page }) => {
  const first = uniqueIdentity('phone-channel')
  const existingPhone = '+201099990002'

  await page.goto('/login')
  await page.getByRole('button', { name: 'Sign in with phone (OTP) instead' }).click()
  await page.getByRole('button', { name: /Back to email sign in/ }).click()
  await expect(page.getByLabel('Email or Egyptian phone')).toBeVisible()
  await page.getByRole('button', { name: 'Sign in with phone (OTP) instead' }).click()

  await page.getByRole('button', { name: 'Send code' }).click()
  await expect(page.getByText('Enter a valid phone number.')).toBeVisible()

  await page.getByLabel('Phone number').fill(first.phone)
  await page.getByRole('button', { name: 'WhatsApp' }).click()
  await expect(page.getByRole('button', { name: 'WhatsApp' })).toHaveClass(/border-primary-700/)
  const whatsappPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/otp/request'))
  await page.getByRole('button', { name: 'Send code' }).click()
  const whatsapp = await responseJson(await whatsappPromise)
  expect(whatsapp.dev_code).toMatch(/^\d{6}$/)

  await page.getByRole('button', { name: 'Change number' }).click()
  await page.getByLabel('Phone number').fill(existingPhone)
  await page.getByRole('button', { name: 'SMS', exact: true }).click()
  const smsPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/otp/request'))
  await page.getByRole('button', { name: 'Send code' }).click()
  const sms = await responseJson(await smsPromise)
  expect(sms.dev_code).toMatch(/^\d{6}$/)

  const resendPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/otp/request'))
  await page.getByRole('button', { name: 'Resend code' }).click()
  const resendResponse = await resendPromise
  expect([200, 429]).toContain(resendResponse.status())
  const verificationCode = resendResponse.ok() ? (await resendResponse.json()).dev_code : sms.dev_code

  await page.getByLabel('One-time code').fill(verificationCode)
  const verifyPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/otp/verify'))
  await page.getByRole('button', { name: 'Verify & continue' }).click()
  expect((await verifyPromise).status()).toBe(200)
  await expect(page).toHaveURL(/\/account(?:\?.*)?$/)
})

test('known defect: OTP sign-in for a new phone should create an active customer', async ({ page }) => {
  test.fail(true, 'The OTP controller creates a new user with the database default pending status, then immediately rejects that same user as inactive.')
  const identity = uniqueIdentity('new-phone')
  await page.goto('/login')
  await page.getByRole('button', { name: 'Sign in with phone (OTP) instead' }).click()
  await page.getByLabel('Phone number').fill(identity.phone)
  const requestPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/otp/request'))
  await page.getByRole('button', { name: 'Send code' }).click()
  const request = await responseJson(await requestPromise)
  await page.getByLabel('One-time code').fill(request.dev_code)
  const verifyPromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/otp/verify'))
  await page.getByRole('button', { name: 'Verify & continue' }).click()
  expect((await verifyPromise).status()).toBe(200)
  await expect(page).toHaveURL(/\/account(?:\?.*)?$/)
})

test('invalid credentials produce an authoritative server error', async ({ page }) => {
  await page.goto('/login')
  await page.getByLabel('Email or Egyptian phone').fill(`missing-${Date.now()}@farahna.test`)
  await page.getByLabel('Password').fill('DefinitelyWrong123!')
  const responsePromise = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/login'))
  await page.locator('button[type="submit"]').click()
  expect((await responsePromise).status()).toBe(401)
  await expect(page.getByRole('alert')).toHaveText('Invalid credentials.')
})
