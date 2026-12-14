import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FACETING CONFIGURATION — the facet counts a reader sees in the Tables page
 * sidebar describe everything the filters match, not the page on screen.
 *
 * @e2e faceting-configuration::facet-counts-reflect-full-dataset-not-current-page
 * @e2e faceting-configuration::changing-page-does-not-alter-facet-counts
 *
 * 45 meldingen (15 per status) fill three pages of 20, 20 and 5 rows. If the
 * facet query kept the page window (FacetHandler leaving `_limit` / `_page` in
 * the query) the counts on page 1 would add up to 20, and on page 3 to 5.
 * Every assertion reads what the browser shows: the options of the status
 * select and the table rows. The objects are created one after the other,
 * because SQLite answers a parallel burst of writes with 503.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from({ length: 8 }, () => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)]).join('')
const REGISTER_TITLE = `Facetten paginas ${RUN}`
const SCHEMA_TITLE = `Meldingen paginas ${RUN}`
const STATUSES = ['nieuw', 'in_behandeling', 'afgehandeld']
const PER_STATUS = 15
const TOTAL = STATUSES.length * PER_STATUS

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const created: string[] = []

/** Close the first-time setup wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard.getByRole('button', { name: 'Cancel' }).click().catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support.getByRole('button', { name: 'Close' }).click().catch(() => {})
		await support.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

/** The sidebar select at one position: 0 register, 1 schema, 2 the status facet. */
function select(page: Page, index: number) {
	return page.locator('#tab-search-tab').getByRole('combobox').nth(index)
}

const STATUS = 2

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	await select(page, index).click()
	await page.keyboard.type(label)
	await page.getByRole('option', { name: label }).first().click()
	await page.keyboard.press('Escape')
}

/** The labels a select offers, whitespace-normalised, read with the dropdown open. */
async function optionsOf(page: Page, index: number): Promise<string[]> {
	await select(page, index).click()
	const options = page.getByRole('option')
	await expect(options.first()).toBeVisible()
	const labels = (await options.allTextContents()).map((text) => text.replace(/\s+/g, ' ').trim())
	await page.keyboard.press('Escape')
	return labels
}

/** Open the Tables page on the run's schema and wait for the first page and its facet. */
async function openTable(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, SCHEMA_TITLE)
	await expect(page.locator('table tbody tr').first()).toBeVisible({ timeout: 30_000 })
	await expect(select(page, STATUS)).toBeVisible()
}

const EVERY_STATUS = STATUSES.map((status) => `${status} (${PER_STATUS})`)

test.describe.configure({ mode: 'serial' })

test.describe('facet counts and paging on the Tables page', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.setTimeout(150_000)

	test.beforeAll(async () => {
		test.setTimeout(240_000)
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `meldingen-paginas-${RUN}`,
				properties: {
					title: { type: 'string' },
					status: { type: 'string', facetable: true },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: { title: REGISTER_TITLE, slug: `facetten-paginas-${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const status of STATUSES) {
			for (let i = 0; i < PER_STATUS; i++) {
				const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, { data: { title: `Melding ${status} ${i}`, status } })
				expect(res.status(), await res.text()).toBe(201)
				const body = await res.json()
				created.push(String(body['@self']?.id ?? body.id))
			}
		}
	})

	test.afterAll(async () => {
		for (const uuid of created) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('the first page shows 20 rows while the status counts add up to all 45', async ({ page }) => {
		// @e2e faceting-configuration::facet-counts-reflect-full-dataset-not-current-page
		await openTable(page)
		await expect(page.getByText(`Showing 20 of ${TOTAL}`)).toBeVisible()
		await expect(page.locator('table tbody tr')).toHaveCount(20)

		const labels = await optionsOf(page, STATUS)
		expect(labels).toEqual(expect.arrayContaining(EVERY_STATUS))
		const counts = labels.map((label) => Number(/\((\d+)\)$/.exec(label)?.[1] ?? 0))
		expect(counts.reduce((sum, count) => sum + count, 0), 'the counts cover the 45 matching meldingen, not the 20 on the page').toBe(TOTAL)
	})

	test('turning to the last page leaves the status counts as they were', async ({ page }) => {
		// @e2e faceting-configuration::changing-page-does-not-alter-facet-counts
		await openTable(page)
		const onPageOne = await optionsOf(page, STATUS)
		expect(onPageOne).toEqual(expect.arrayContaining(EVERY_STATUS))

		await page.getByRole('button', { name: '3', exact: true }).click()
		await expect(page.getByText('Page 3 of 3')).toBeVisible()
		await expect(page.locator('table tbody tr'), 'page 3 holds the last 5 meldingen').toHaveCount(5)
		expect(await optionsOf(page, STATUS), 'the counts on page 3 are the counts on page 1').toEqual(onPageOne)
	})
})
