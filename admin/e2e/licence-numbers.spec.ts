import { expect, test } from '@playwright/test'

import { API_URL, FIRST_LOAD, signIn, staffApi } from './helpers'

/**
 * Site settings → Licences (docs/licence-numbers.md): the Civil Aviation and IATA numbers, each with a switch. A number
 * switched off is kept but printed nowhere; the website gets only those switched on.
 */

type Licence = { number: string | null; enabled: boolean }
type Licences = { civilAviation: Licence; iata: Licence }

test('licence numbers are switched on and off in Site settings and the website gets only those switched on', async ({ page }) => {
  const api = await staffApi(page, 'admin')
  const before = (await api.get<{ data: { licences: Licences } }>('admin/settings')).data.licences
  const publicSettings = async () => ((await (await page.request.get(`${API_URL}/api/v1/public/settings`)).json()) as { data: { civilAviationNo: string | null; iataNo: string | null } }).data

  try {
    await api.put('admin/settings/licences', { value: { civilAviation: { number: '0017318', enabled: true }, iata: { number: null, enabled: false } } })

    await signIn(page, 'admin')
    await page.goto('/settings')
    const card = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Licences', exact: true }) })
    const civil = card.getByTestId('licence-civilAviation')
    const iata = card.getByTestId('licence-iata')
    await expect(civil.getByLabel('Civil Aviation number')).toHaveValue('0017318', FIRST_LOAD)
    // Off: no number field, and it says it is not printed.
    await expect(iata.getByLabel('IATA number')).toHaveCount(0)
    await expect(iata.getByText('Not printed anywhere.')).toBeVisible()

    // On without a number, or a malformed one: the field says so and nothing is saved.
    await iata.getByRole('switch').click()
    await card.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(iata.getByLabel('IATA number')).toHaveAttribute('aria-invalid', 'true')
    await iata.getByLabel('IATA number').fill('1234')
    await card.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(iata.getByLabel('IATA number')).toHaveAttribute('aria-invalid', 'true')
    expect((await publicSettings()).iataNo).toBeNull()

    await iata.getByLabel('IATA number').fill('42-3 1234 5')
    await card.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(card.getByRole('button', { name: 'Saved', exact: true })).toBeVisible()
    expect(await publicSettings()).toMatchObject({ civilAviationNo: '0017318', iataNo: '42312345' })

    // Civil Aviation off: kept for later, gone from the website.
    await civil.getByRole('switch').click()
    await expect(civil.getByLabel('Civil Aviation number')).toHaveCount(0)
    await card.getByRole('button', { name: 'Save', exact: true }).click()
    await expect(card.getByRole('button', { name: 'Saved', exact: true })).toBeVisible()
    expect(await publicSettings()).toMatchObject({ civilAviationNo: null, iataNo: '42312345' })
    expect((await api.get<{ data: { licences: Licences } }>('admin/settings')).data.licences.civilAviation).toEqual({ number: '0017318', enabled: false })

    // On again: the kept number is back.
    await civil.getByRole('switch').click()
    await expect(civil.getByLabel('Civil Aviation number')).toHaveValue('0017318')
  } finally {
    await api.put('admin/settings/licences', { value: before })
  }
})
