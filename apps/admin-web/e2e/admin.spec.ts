import { expect, test, type Page } from '@playwright/test'

async function useSyntheticAdminApi(page: Page) {
  let signedIn = false
  let palette = 'sage'
  const profile = {
    organization: 'North Demo Company',
    displayName: 'Demo Owner',
    role: 'owner',
    csrfToken: 'fixture-csrf',
    canManageAppearance: true,
  }

  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request()
    const endpoint = new URL(request.url()).pathname
    const method = request.method()
    if (endpoint.endsWith('/session') && method === 'POST') {
      expect(request.postDataJSON().code).toBe('123456')
      signedIn = true
      return route.fulfill({ json: profile })
    }
    if (!signedIn) return route.fulfill({ status: 401, json: { code: 'sign_in_required' } })
    if (endpoint.endsWith('/session') && method === 'DELETE') {
      expect(request.headers()['x-csrf-token']).toBe(profile.csrfToken)
      signedIn = false
      return route.fulfill({ status: 204 })
    }
    if (endpoint.endsWith('/session')) return route.fulfill({ json: profile })
    if (endpoint.endsWith('/overview')) {
      return route.fulfill({ json: { vans: 2, staff: 4, customers: 8, treatments: 3, consultations: 1 } })
    }
    if (endpoint.endsWith('/operations/appointments')) return route.fulfill({ json: { appointments: [] } })
    if (endpoint.endsWith('/operations/reports')) {
      const last = new URL(request.url()).searchParams.get('last')!
      const statuses = { scheduled: 1, completed: 2, cancelled: 0, no_show: 0, on_the_way: 0, arrived: 0 }
      return route.fulfill({ json: { daily: { [last]: statuses }, daily_value_ore: { [last]: 150000 } } })
    }
    if (endpoint.endsWith('/operations/data')) {
      return route.fulfill({ json: { vans: [], staff: [], customers: [], services: [], addons: [] } })
    }
    if (endpoint.endsWith('/appearance') && method === 'PUT') {
      expect(request.headers()['x-csrf-token']).toBe(profile.csrfToken)
      palette = request.postDataJSON().palette
      return route.fulfill({ json: { palette, version: 1 } })
    }
    if (endpoint.endsWith('/appearance')) return route.fulfill({ json: { palette, version: 0 } })

    return route.fulfill({ status: 404 })
  })
}

async function signIn(page: Page) {
  await page.goto('/')
  await expect(page.getByLabel('Kod från autentiseringsapp')).toHaveCount(0)
  await page.getByLabel('Företagskod').fill('demo-north')
  await page.getByLabel('E-postadress').fill('owner@example.test')
  await page.getByLabel('Lösenord').fill('synthetic test password')
  await page.getByRole('button', { name: 'Fortsätt' }).click()
  await expect(page.getByRole('heading', { name: 'Verifiera inloggningen' })).toBeVisible()
  await expect(page.getByLabel('Lösenord', { exact: true })).toHaveCount(0)
  await page.getByLabel('Kod från autentiseringsapp').fill('123456')
  await page.getByRole('button', { name: 'Verifiera och logga in' }).click()
  await expect(page.getByRole('heading', { name: 'Översikt' })).toBeVisible()
}

test('an owner can filter the overview, publish appearance and sign out', async ({ page }) => {
  await useSyntheticAdminApi(page)
  await signIn(page)
  await expect(page.getByText('North Demo Company')).toBeVisible()
  await expect(page.getByRole('rowheader', { name: 'Behandlingar' })).toBeVisible()
  await page.getByLabel('Tjänstetyp').selectOption('consultations')
  await expect(page.getByRole('rowheader', { name: 'Behandlingar' })).toHaveCount(0)
  await expect(page.getByRole('rowheader', { name: 'Konsultationer' })).toBeVisible()

  await page.getByRole('link', { name: 'Utseende' }).click()
  await page.getByRole('radio', { name: 'Skiffer' }).check()
  await page.getByRole('button', { name: 'Spara färgpalett' }).click()
  await expect(page.getByRole('status')).toHaveText('Utseendet har sparats.')
  await expect(page.locator('.workspace')).toHaveAttribute('data-palette', 'slate')
  await page.getByRole('button', { name: 'Logga ut' }).click()
  await expect(page.getByRole('heading', { name: 'Logga in' })).toBeVisible()
})

test('a narrow layout stays within the viewport in light and dark modes', async ({ page }) => {
  await useSyntheticAdminApi(page)
  await page.setViewportSize({ width: 375, height: 780 })
  await signIn(page)
  for (const theme of ['dark', 'light']) {
    await page.getByLabel('Visningsläge').selectOption(theme)
    await expect(page.locator('.workspace')).toHaveCSS('color-scheme', theme)
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)
    expect(overflow).toBe(false)
  }
})

test('language persists and overview metrics open matching bookings', async ({ page }) => {
  await useSyntheticAdminApi(page)
  await signIn(page)
  await page.getByRole('button', { name: 'English' }).click()
  await page.getByLabel('Select period').selectOption('14')
  await expect(page).toHaveURL(/days=14/)
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible()
  await expect(page.getByLabel('Select period')).toHaveValue('14')
  await page.getByRole('button', { name: 'View data' }).click()
  await expect(page.locator('.trend-table tbody tr')).toHaveCount(14)
  await page.locator('.metric').filter({ hasText: 'Completed' }).click()
  await expect(page.getByLabel('Status')).toHaveValue('completed')
  await page.getByRole('button', { name: 'Svenska' }).click()
  await expect(page.getByRole('heading', { name: 'Bokningar' })).toBeVisible()
  await expect(page.getByLabel('Status')).toHaveValue('completed')
})

test('continuing to the second screen does not submit credentials', async ({ page }) => {
  let posted = false
  await page.route('**/api/v1/admin/session', (route) => {
    if (route.request().method() === 'POST') posted = true
    return route.fulfill({ status: 401, json: { code: 'sign_in_required' } })
  })
  await page.goto('/')
  await page.getByLabel('Företagskod').fill('demo-north')
  await page.getByLabel('E-postadress').fill('owner@example.test')
  await page.getByLabel('Lösenord', { exact: true }).fill('synthetic test password')
  await page.getByRole('button', { name: 'Fortsätt' }).click()
  await expect(page.getByLabel('Kod från autentiseringsapp')).toBeFocused()
  expect(posted).toBe(false)

  await page.getByRole('button', { name: 'Tillbaka', exact: true }).click()
  await expect(page.getByLabel('E-postadress')).toHaveValue('owner@example.test')
  await expect(page.getByLabel('Lösenord', { exact: true })).toHaveValue('')
  expect(posted).toBe(false)
})

test('password recovery requests a simulator message and returns to sign-in', async ({ page }) => {
  await page.route('**/api/v1/admin/session', (route) => route.fulfill({
    status: 401,
    json: { code: 'sign_in_required' },
  }))
  await page.route('**/api/v1/admin/recovery', async (route) => {
    if (route.request().method() === 'POST') {
      expect(route.request().postDataJSON()).toEqual({ organization: 'demo-north', email: 'owner@example.test' })
      return route.fulfill({ status: 202, json: { status: 'accepted' } })
    }
    expect(route.request().postDataJSON().token).toBe('a'.repeat(64))
    return route.fulfill({ status: 204 })
  })
  await page.goto('/')
  await page.getByRole('button', { name: 'Glömt lösenord?' }).click()
  await page.getByLabel('Företagskod').fill('demo-north')
  await page.getByLabel('E-postadress').fill('owner@example.test')
  await page.getByRole('button', { name: 'Begär återställningskod' }).click()
  await page.getByLabel('Återställningskod').fill('a'.repeat(64))
  await page.getByLabel('Nytt lösenord').fill('synthetic new password')
  await page.getByLabel('Kod från autentiseringsapp').fill('123456')
  await page.getByRole('button', { name: 'Spara lösenord' }).click()
  await expect(page.getByRole('heading', { name: 'Logga in' })).toBeVisible()
  await expect(page.getByRole('status')).toContainText('Ditt lösenord har ändrats')
})
