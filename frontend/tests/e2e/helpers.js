import { expect } from '@playwright/test'

export const seededPassword = 'Password123!'
const apiBaseUrl = process.env.E2E_API_URL || 'http://127.0.0.1:8000/api/v1'
const cachedSessions = new Map()

export function cacheSession(email, authResponse) {
  cachedSessions.set(email, {
    token: authResponse.token,
    expiresAt: authResponse.token_expires_at,
    user: authResponse.data,
  })
}

export async function login(page, email, expectedPath) {
  let session = cachedSessions.get(email)

  if (session) {
    const check = await page.request.get(`${apiBaseUrl}/auth/me`, {
      headers: { Accept: 'application/json', Authorization: `Bearer ${session.token}` },
    })
    if (!check.ok()) {
      cachedSessions.delete(email)
      session = null
    }
  }

  if (!session) {
    const response = await page.request.post(`${apiBaseUrl}/auth/login`, {
      headers: { Accept: 'application/json' },
      data: { login: email, password: seededPassword, device_name: 'playwright-button-audit' },
    })
    expect(response.status(), await response.text()).toBe(200)
    const body = await response.json()
    cacheSession(email, body)
    session = cachedSessions.get(email)
  }

  await page.addInitScript(({ token, expiresAt, user }) => {
    window.localStorage.setItem('token', token)
    window.localStorage.setItem('farahna_token_expires_at', expiresAt)
    window.localStorage.setItem('farahna_user', JSON.stringify(user))
  }, session)
  await page.goto(expectedPath)
  await expect(page).toHaveURL(new RegExp(`${expectedPath.replace('/', '\\/')}(?:\\?.*)?$`))
}

export async function expectNoPageErrors(page, action) {
  const errors = []
  const listener = (error) => errors.push(error.message)
  page.on('pageerror', listener)
  await action()
  page.off('pageerror', listener)
  expect(errors).toEqual([])
}
