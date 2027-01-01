import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — the facet filters a reader sees in the Tables page
 * sidebar: one select per facetable property, offering the values present
 * with their counts, recounted as filters are applied.
 *
 * @e2e zoeken-filteren::display-facet-counts-for-search-results
 * @e2e zoeken-filteren::facets-recalculate-with-applied-filters
 * @e2e zoeken-filteren::combine-multiple-facet-filters
 * @e2e zoeken-filteren::the-facet-count-matches-the-results
 *
 * The register, the schema and all 103 objects are created through the API
 * under a per-run slug and removed in afterAll. Every assertion reads what
 * the browser shows: the options of a filter select and the table rows.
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
const REGISTER_TITLE = `Facetten register ${RUN}`
const SCHEMA_TITLE = `Meldingen facetten ${RUN}`

// The spec's distribution: 100 meldingen, nieuw 30, in_behandeling 45,
// afgehandeld 25; 20 of them in wijk centrum (5, 10, 5), the rest in noord.
const DISTRIBUTION: Array<{ status: string; centrum: number; noord: number }> = [
	{ status: 'nieuw', centrum: 5, noord: 25 },
	{ status: 'in_behandeling', centrum: 10, noord: 35 },
	{ status: 'afgehandeld', centrum: 5, noord: 20 },
]
// Three cafés in wijk zuid: two nieuw, one afgehandeld.
const CAFES = [
	{ title: 'Café de Flore', status: 'nieuw' },
	{ title: 'Grand Café Zuiddrecht', status: 'nieuw' },
	{ title: 'Café Het Hoekje', status: 'afgehandeld' },
]

/** How a melding came in: two of every five by telefoon, the rest on the web. */
function bron(i: number): string {
	return i % 5 < 2 ? 'telefoon' : 'web'
}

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

/** The sidebar select at one position: 0 register, 1 schema, then one per facetable property in key order (bron, status, wijk). */
function select(page: Page, index: number) {
	return page.locator('#tab-search-tab').getByRole('combobox').nth(index)
}

const BRON = 2
const STATUS = 3
const WIJK = 4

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
	const labels = (await options.allTextContents()).map((text) =>
		text.replace(/\s+/g, ' ').trim(),
	)
	await page.keyboard.press('Escape')
	return labels
}

/** Wait for the list request that carries a filter, then for the table to settle. */
async function choose(
	page: Page,
	index: number,
	optionText: RegExp,
	param: string,
): Promise<void> {
	const listUrl = new RegExp(`/api/(v1/)?objects/${registerId}/${schemaId}\\b`)
	const sent = page.waitForResponse(
		(res) =>
			listUrl.test(res.url()) && decodeURIComponent(res.url()).includes(param),
	)
	await select(page, index).click()
	await page.getByRole('option').filter({ hasText: optionText }).click()
	await sent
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

/** Open the Tables page on the run's schema and wait for the facet selects to be drawn. */
async function openTable(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, REGISTER_TITLE)
	await pick(page, 1, SCHEMA_TITLE)
	await expect(page.locator('table tbody tr').first()).toBeVisible({
		timeout: 30_000,
	})
	await expect(select(page, WIJK)).toBeVisible()
}

test.describe.configure({ mode: 'serial' })

test.describe('facet filters on the Tables page', () => {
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

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `meldingen-facetten-${RUN}`,
				properties: {
					title: { type: 'string' },
					bron: { type: 'string', facetable: true },
					status: { type: 'string', facetable: true },
					wijk: { type: 'string', facetable: true },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `facetten-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (data: Record<string, unknown>): Promise<void> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push(String(body['@self']?.id ?? body.id))
		}

		const rows: Array<Record<string, unknown>> = []
		for (const { status, centrum, noord } of DISTRIBUTION) {
			for (let i = 0; i < centrum; i++)
				rows.push({
					title: `Melding ${status} centrum ${i}`,
					status,
					wijk: 'centrum',
					bron: bron(i),
				})
			for (let i = 0; i < noord; i++)
				rows.push({
					title: `Melding ${status} noord ${i}`,
					status,
					wijk: 'noord',
					bron: bron(i),
				})
		}
		for (const cafe of CAFES) rows.push({ ...cafe, wijk: 'zuid', bron: 'web' })
		for (let i = 0; i < rows.length; i += 10) {
			await Promise.all(rows.slice(i, i + 10).map(make))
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

	test('the status filter offers each status with its count over all meldingen', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::display-facet-counts-for-search-results
		await openTable(page)
		await expect(page.getByText('Showing 20 of 103')).toBeVisible()

		// The cafés add two nieuw and one afgehandeld to the spec's 30 / 45 / 25.
		expect(await optionsOf(page, STATUS)).toEqual(
			expect.arrayContaining([
				'nieuw (32)',
				'in_behandeling (45)',
				'afgehandeld (26)',
			]),
		)
		expect(await optionsOf(page, WIJK)).toEqual(
			expect.arrayContaining(['centrum (20)', 'noord (80)', 'zuid (3)']),
		)
		expect(await optionsOf(page, BRON)).toEqual(
			expect.arrayContaining(['telefoon (40)', 'web (63)']),
		)
	})

	test('choosing wijk centrum recounts the status filter to the 20 meldingen left', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::facets-recalculate-with-applied-filters
		await openTable(page)

		await choose(page, WIJK, /^\s*centrum/, 'wijk')
		await expect
			.poll(async () => new Set(await shownColumn(page, 'wijk')))
			.toEqual(new Set(['centrum']))
		await expect(page.getByText('Showing 20 of 20')).toBeVisible()

		await expect
			.poll(() => optionsOf(page, STATUS))
			.toEqual(
				expect.arrayContaining([
					'nieuw (5)',
					'in_behandeling (10)',
					'afgehandeld (5)',
				]),
			)
	})

	test('status in_behandeling and wijk centrum together leave the 10 that match both', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::combine-multiple-facet-filters
		await openTable(page)

		await choose(page, WIJK, /^\s*centrum/, 'wijk')
		await choose(page, STATUS, /^\s*in_behandeling/, 'status')

		await expect(page.getByText('Showing 10 of 10')).toBeVisible()
		await expect(page.locator('table tbody tr')).toHaveCount(10)
		expect(new Set(await shownColumn(page, 'status'))).toEqual(
			new Set(['in_behandeling']),
		)
		expect(new Set(await shownColumn(page, 'wijk'))).toEqual(
			new Set(['centrum']),
		)

		// The bron filter, the one property not filtered, counts only those 10:
		// 4 by telefoon and 6 on the web, where over all 103 it counts 40 and 63.
		await expect
			.poll(() => optionsOf(page, BRON))
			.toEqual(expect.arrayContaining(['telefoon (4)', 'web (6)']))
	})

	test('a search for cafe without the accent: the status counts add up to the three cafés shown', async ({
		page,
	}) => {
		// @e2e zoeken-filteren::the-facet-count-matches-the-results
		await openTable(page)

		const listUrl = new RegExp(`/api/(v1/)?objects/${registerId}/${schemaId}\\b`)
		const sent = page.waitForResponse(
			(res) =>
				listUrl.test(res.url())
				&& decodeURIComponent(res.url()).includes('cafe'),
		)
		await page
			.locator('#tab-search-tab')
			.getByPlaceholder('Type to search...')
			.fill('cafe')
		await sent

		await expect
			.poll(async () => (await shownColumn(page, 'title')).sort())
			.toEqual(CAFES.map((cafe) => cafe.title).sort())

		const counts = (await optionsOf(page, STATUS)).map((label) =>
			Number(/\((\d+)\)$/.exec(label)?.[1] ?? 0),
		)
		expect(counts.reduce((sum, count) => sum + count, 0)).toBe(3)
		expect(await optionsOf(page, STATUS)).toEqual(
			expect.arrayContaining(['nieuw (2)', 'afgehandeld (1)']),
		)
	})
})
