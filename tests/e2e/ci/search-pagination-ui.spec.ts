import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — paging through a result list on the Tables page: the
 * next page continues where the first stopped and the first page offers no way
 * back.
 *
 * @e2e zoeken-filteren::first-page-has-no-prev-url
 *
 * The register, schema and its objects are created through the API
 * under a per-run slug and removed in afterAll. Every assertion reads what
 * the browser shows: the pager buttons, the page indicator and the table rows.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const REGISTER_TITLE = `Paginering register ${RUN}`
const BIG_TITLE = `Meldingen paging ${RUN}`
const BIG_COUNT = 45 // three pages of 20: 20, 20 and 5

let api: APIRequestContext
let registerId = ''
const schemaIds: string[] = []
const created: Array<{ schemaId: string; uuid: string }> = []

/** Close the first-time setup wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
		await support.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	await page.locator('#tab-search-tab').getByRole('combobox').nth(index).click()
	await page.keyboard.type(label)
	await page.getByRole('option', { name: label }).first().click()
	await page.keyboard.press('Escape')
}

/** Open the Tables page on one of the run's schemas and wait for its rows. */
async function openTable(page: Page, schemaTitle: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, schemaTitle)
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
}

/** The titles shown in the table, in the order they appear. */
async function shownTitles(page: Page): Promise<string[]> {
	const names = (await page.locator('table thead th').allInnerTexts()).map(
		(name) => name.trim().toLowerCase(),
	)
	const index = names.findIndex((name) => name.includes('title')) + 1
	expect(
		index,
		`the table has a title column (${names.join(', ')})`,
	).toBeGreaterThan(0)
	return (
		await page.locator(`table tbody tr td:nth-child(${index})`).allInnerTexts()
	).map((cell) => cell.trim())
}

test.describe.configure({ mode: 'serial' })

test.describe('paging through a result list on the Tables page', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		test.setTimeout(180_000)
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const makeSchema = async (title: string, slug: string): Promise<string> => {
			const res = await api.post(`${API}/schemas`, {
				data: {
					title,
					slug: `${slug}-${RUN}`,
					properties: { title: { type: 'string' } },
				},
			})
			expect(res.status(), await res.text()).toBe(201)
			const id = String((await res.json()).id)
			schemaIds.push(id)
			return id
		}
		const bigId = await makeSchema(BIG_TITLE, 'meldingen-paging')

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `paginering-${RUN}`,
				schemas: schemaIds.map(Number),
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (schemaId: string, title: string): Promise<void> => {
			// A busy database answers 503; one writer at a time and a retry keep the seed steady.
			let res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: { title },
			})
			for (let attempt = 0; attempt < 5 && res.status() === 503; attempt++) {
				res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
					data: { title },
				})
			}
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push({ schemaId, uuid: String(body['@self']?.id ?? body.id) })
		}
		const rows: Array<[string, string]> = []
		for (let i = 1; i <= BIG_COUNT; i++)
			rows.push([bigId, `Melding ${String(i).padStart(3, '0')}`])
		for (const [schemaId, title] of rows) {
			await make(schemaId, title)
		}
	})

	test.afterAll(async () => {
		for (const { schemaId, uuid } of created) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		for (const id of schemaIds) await api.delete(`${API}/schemas/${id}`)
		await api.dispose()
	})

	test('the first page offers no way back and the next page continues the list', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::first-page-has-no-prev-url
		await openTable(page, BIG_TITLE)
		const pager = page
		await expect(pager.getByText('Page 1 of 3')).toBeVisible()

		// First page: forward is possible, backward is not.
		await expect(
			pager.getByRole('button', { name: 'Next', exact: true }),
		).toBeEnabled()
		await expect(
			pager.getByRole('button', { name: 'Previous', exact: true }),
		).toBeDisabled()
		await expect(
			pager.getByRole('button', { name: 'First', exact: true }),
		).toBeDisabled()
		const first = await shownTitles(page)
		expect(first).toHaveLength(20)

		// Next page: other rows, none of the first page's, and now there is a way back.
		await pager.getByRole('button', { name: 'Next', exact: true }).click()
		await expect(pager.getByText('Page 2 of 3')).toBeVisible()
		await expect
			.poll(async () => (await shownTitles(page))[0])
			.not.toBe(first[0])
		const second = await shownTitles(page)
		expect(second).toHaveLength(20)
		expect(second.filter((title) => first.includes(title))).toEqual([])
		await expect(
			pager.getByRole('button', { name: 'Previous', exact: true }),
		).toBeEnabled()

		// Last page: the remainder, and no way further.
		await pager.getByRole('button', { name: 'Next', exact: true }).click()
		await expect(pager.getByText('Page 3 of 3')).toBeVisible()
		await expect
			.poll(async () => (await shownTitles(page)).length)
			.toBe(BIG_COUNT - 40)
		const third = await shownTitles(page)
		expect(
			[...first, ...second].filter((title) => third.includes(title)),
		).toEqual([])
		await expect(
			pager.getByRole('button', { name: 'Next', exact: true }),
		).toBeDisabled()

		// Together the three pages hold every object once.
		expect(new Set([...first, ...second, ...third]).size).toBe(BIG_COUNT)
	})
})
