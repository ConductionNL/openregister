import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — the column-header filters of the Tables page: several
 * values of one property at once.
 *
 * @e2e zoeken-filteren::in-list-filter-for-multiple-values
 *
 * The register, the schema and every object are created through the API
 * under a per-run slug and removed in afterAll. Every assertion reads the
 * rows the browser shows, never the API response.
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
const REGISTER_TITLE = `Subsidie register ${RUN}`
const SCHEMA_TITLE = `Subsidies ${RUN}`

const SUBSIDIES = [
	{ title: `Buurtfeest ${RUN}`, status: 'nieuw', bedrag: 4999 },
	{ title: `Speeltuin ${RUN}`, status: 'nieuw', bedrag: 5000 },
	{ title: `Moestuin ${RUN}`, status: 'in_behandeling', bedrag: 7500 },
	{ title: `Sportveld ${RUN}`, status: 'in_behandeling', bedrag: 10000 },
	{ title: `Dorpshuis ${RUN}`, status: 'afgehandeld', bedrag: 10001 },
	{ title: `Bibliotheek ${RUN}`, status: 'afgehandeld', bedrag: 6000 },
]

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const created: string[] = []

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

/** The sidebar select at one position: 0 register, 1 schema, then one per facetable property. */
function select(page: Page, index: number) {
	return page.locator('#tab-search-tab').getByRole('combobox').nth(index)
}

/** Pick one option in a sidebar select by typing its label; the schema options load after the register is picked. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const option = page.getByRole('option', { name: label }).first()
	await expect
		.poll(
			async () => {
				await select(page, index).click()
				await page.keyboard.type(label)
				if (await option.isVisible({ timeout: 3_000 }).catch(() => false))
					return true
				await page.keyboard.press('Escape')
				await select(page, index)
					.locator('input')
					.fill('')
					.catch(() => {})
				return false
			},
			{ timeout: 30_000 },
		)
		.toBe(true)
	await option.click()
	await page.keyboard.press('Escape')
}

/** The cells of one column, in the order they are shown. */
async function shownColumn(page: Page, column: string): Promise<string[]> {
	const names = (await page.locator('table thead th').allInnerTexts()).map(
		(name) => name.trim(),
	)
	const index = names.indexOf(column) + 1
	expect(
		index,
		`the table has a ${column} column (${names.join(', ')})`,
	).toBeGreaterThan(0)
	// The first cell of a row also carries the read-state marker ("Unread"): the value is its last line.
	return (
		await page.locator(`table tbody tr td:nth-child(${index})`).allInnerTexts()
	).map(
		(cell) =>
			cell
				.split('\n')
				.map((line) => line.trim())
				.filter((line) => line !== '')
				.pop() ?? '',
	)
}

/** The shown titles as a sorted list, so the default order does not matter. */
async function shownTitles(page: Page): Promise<string[]> {
	return (await shownColumn(page, 'title')).sort()
}

/** Open the Tables page on the run's register and schema. */
async function openTable(
	page: Page,
	registerTitle: string,
	schemaTitles: string[],
): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, registerTitle)
	for (const title of schemaTitles) {
		await pick(page, 1, title)
	}
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
}

/** Open a column's header filter and return its popover. */
async function headerFilter(page: Page, column: string) {
	await page
		.locator('table thead th', { hasText: column })
		.getByTestId('cn-table-header-filter')
		.click()
	const popover = page.getByTestId('cn-column-filter')
	await expect(popover).toBeVisible()
	return popover
}

/** Apply the open header filter and wait for the list request that carries the property. */
async function apply(
	page: Page,
	popover: ReturnType<Page['getByTestId']>,
	property: string,
): Promise<void> {
	const listUrl = new RegExp(`/api/(v1/)?objects/${registerId}/${schemaId}\\b`)
	const sent = page.waitForResponse(
		(res) =>
			listUrl.test(res.url())
			&& decodeURIComponent(res.url()).includes(property),
	)
	await popover.getByTestId('cn-column-filter-apply').click()
	await sent
}

function titlesWhere(keep: (row: (typeof SUBSIDIES)[number]) => boolean): string[] {
	return SUBSIDIES.filter(keep)
		.map((row) => row.title)
		.sort()
}

test.describe.configure({ mode: 'serial' })

test.describe('column-header filters on the Tables page', () => {
	// Wide enough for the Tables page to render a table beside its open filter sidebar.
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		test.setTimeout(120_000)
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
				slug: `subsidies-${RUN}`,
				properties: {
					title: { type: 'string' },
					status: {
						type: 'string',
						enum: ['nieuw', 'in_behandeling', 'afgehandeld'],
					},
					bedrag: { type: 'number' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `subsidie-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		for (const row of SUBSIDIES) {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: row,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push(String(body['@self']?.id ?? body.id))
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

	test('two statuses chosen in the header list the subsidies with either status', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::in-list-filter-for-multiple-values
		await openTable(page, REGISTER_TITLE, [SCHEMA_TITLE])
		await expect.poll(() => shownTitles(page)).toEqual(titlesWhere(() => true))

		const popover = await headerFilter(page, 'status')
		await popover.getByRole('checkbox', { name: 'nieuw', exact: true }).check()
		await popover
			.getByRole('checkbox', { name: 'in_behandeling', exact: true })
			.check()
		await apply(page, popover, 'status')

		await expect
			.poll(() => shownTitles(page))
			.toEqual(titlesWhere((row) => row.status !== 'afgehandeld'))
	})
})
