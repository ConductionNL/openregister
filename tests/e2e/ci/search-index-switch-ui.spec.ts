import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ZOEKEN EN FILTEREN — a functional administrator asks for an index on a
 * date field without making it a facet, synchronises the table, and reads
 * the index on the schema's Indexes tab.
 *
 * @e2e zoeken-filteren::a-functional-administrator-indexes-a-date-for-sorting
 *
 * The flow is the one the spec names: the property editor's switch "Index
 * for filtering and sorting", Save, then "Sync table" on the schema's row of
 * the register card in the Registers list (a schema save alone does not build the index), then the
 * Indexes tab of the schema page. The register, the schema and one object
 * are created through the API under a per-run slug and removed in afterAll.
 *
 * Switching the index off (zoeken-filteren::switching-the-index-off-removes-it)
 * is not covered here: the schema editor offers no index switch for an
 * existing property, so a browser cannot switch it off yet.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const SCHEMA_TITLE = `Zaken index ${RUN}`
const REGISTER_TITLE = `Index register ${RUN}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial' })

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const objectIds: string[] = []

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

/** The rows of the Indexes tab, each as [field, source, name]. */
async function indexRows(page: Page): Promise<string[][]> {
	const rows = page.locator('table tbody tr')
	const out: string[][] = []
	for (let i = 0; i < (await rows.count()); i++) {
		out.push(
			(await rows.nth(i).locator('td').allInnerTexts()).map((cell) =>
				cell.trim(),
			),
		)
	}
	return out
}

/** Open the schema page's Indexes tab and wait for its table or its empty note. */
async function openIndexesTab(page: Page): Promise<void> {
	await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
		waitUntil: 'domcontentloaded',
	})
	await clearDialogs(page)
	await page.getByRole('button', { name: 'Indexes', exact: true }).click()
	// The heading names the register by its id or its title.
	await expect(
		page.getByRole('heading', {
			name: new RegExp(
				`^Table of register (${registerId}|${REGISTER_TITLE})$`,
			),
		}),
	).toBeVisible({ timeout: 30_000 })
	await expect(page.locator('table tbody tr').first()).toBeVisible()
}

/** Run "Sync table" from the schema's row on the register's card in the Registers list, and wait for the sync answer. */
async function syncTable(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/registers', {
		waitUntil: 'domcontentloaded',
	})
	await clearDialogs(page)
	const card = page
		.locator('.registerSchemaCard')
		.filter({ has: page.locator('h2', { hasText: REGISTER_TITLE }) })
	await expect(page.locator('.registerSchemaCard').first()).toBeVisible({
		timeout: 30_000,
	})
	// The list is paged; walk forward until the run's register shows.
	for (let turn = 0; turn < 20 && !(await card.isVisible()); turn++) {
		const next = page.getByRole('button', { name: 'Next', exact: true })
		if (!(await next.isEnabled().catch(() => false))) {
			break
		}
		await next.click()
		await page.waitForTimeout(1_000)
	}
	await expect(card).toBeVisible({ timeout: 15_000 })
	await card.hover()
	await card
		.locator(`td.tableColumnActions[data-schema-row="${schemaId}"]`)
		.getByRole('button')
		.first()
		.click()
	const synced = page.waitForResponse(
		(res) =>
			res.url().includes(`/tables/sync/${registerId}/${schemaId}`)
			&& res.request().method() === 'POST',
	)
	await page.getByRole('menuitem', { name: 'Sync table' }).click()
	const response = await synced
	expect(response.status(), await response.text()).toBeLessThan(300)
}

test.describe('an index asked for on a field, built on table sync', () => {
	test.beforeAll(async () => {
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
				slug: `zaken-index-${RUN}`,
				properties: {
					title: { type: 'string', table: { enabled: true } },
					zaaktype: {
						type: 'string',
						facetable: true,
						table: { enabled: true },
					},
				},
			},
		})
		expect(
			schema.ok(),
			`schema create failed: ${await schema.text()}`,
		).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `index-register-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(
			register.ok(),
			`register create failed: ${await register.text()}`,
		).toBeTruthy()
		registerId = String((await register.json()).id)

		const object = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: 'Bezwaar 1', zaaktype: 'bezwaar' },
		})
		expect(
			object.ok(),
			`object create failed: ${await object.text()}`,
		).toBeTruthy()
		objectIds.push(String((await object.json()).id))
	})

	test.afterAll(async () => {
		if (registerId !== '') {
			// A register with objects is refused (409), so the objects go first.
			for (const uuid of objectIds) {
				await api
					.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
					.catch(() => undefined)
			}
			await api.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		}
		if (schemaId !== '') {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		}
		await api?.dispose()
	})

	test('switching on Index for filtering and sorting, saving and syncing lists the index, and it is no facet', async ({
		page,
	}) => {
		test.setTimeout(180_000)

		// Before: the table holds no index on registratiedatum.
		await syncTable(page)
		await openIndexesTab(page)
		expect(
			(await indexRows(page)).filter((row) => row[0] === 'registratiedatum'),
		).toEqual([])

		// The functional administrator adds registratiedatum with the index switch on.
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		await clearDialogs(page)
		const add = page.locator('[data-testid="add-schema-property"]').first()
		if (!(await add.isVisible().catch(() => false))) {
			await page
				.getByRole('button', { name: /actions/i })
				.first()
				.click()
		}
		await add.click()
		const dialog = page.getByRole('dialog', { name: /Add Property to/ })
		await expect(dialog.locator('[data-testid="property-titles"]')).toBeVisible({
			timeout: 30_000,
		})
		await dialog.getByLabel('Title*').fill('registratiedatum')
		await dialog
			.locator('.ASP-selectContainer')
			.first()
			.locator('.v-select')
			.first()
			.click()
		await page.getByRole('option', { name: 'string', exact: true }).click()
		await dialog
			.getByText('Index for filtering and sorting', { exact: true })
			.click()
		// A new property starts as a facet; this one is to be indexed only.
		await dialog.getByText('Facetable', { exact: true }).click()
		await expect(dialog.getByText('Faceting configuration:')).toHaveCount(0)
		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(dialog.getByText('Property successfully added')).toBeVisible({
			timeout: 30_000,
		})

		const stored = await (await api.get(`${API}/schemas/${schemaId}`)).json()
		expect(stored.properties.registratiedatum).toMatchObject({
			type: 'string',
			indexed: true,
		})
		expect(stored.properties.registratiedatum.facetable ?? false).toBeFalsy()

		// The save alone builds nothing; the table sync does.
		await syncTable(page)
		await openIndexesTab(page)
		const rows = (await indexRows(page)).filter(
			(row) => row[0] === 'registratiedatum',
		)
		expect(rows.length, JSON.stringify(await indexRows(page))).toBeGreaterThan(0)
		for (const row of rows) {
			expect(row[1]).toBe('Index for filtering and sorting')
		}
		expect(
			rows.every((row) => row[2].includes('registratiedatum')),
			JSON.stringify(rows),
		).toBe(true)
		// The facetable field next to it keeps its own facet index; registratiedatum gets none.
		expect(
			(await indexRows(page)).some(
				(row) => row[0] === 'zaaktype' && row[1] === 'Facetable',
			),
		).toBe(true)

		// registratiedatum is no facet: the facet answer carries zaaktype only.
		const facets = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_facetable=true&_facets=extend&_limit=1`,
		)
		expect(facets.ok(), await facets.text()).toBeTruthy()
		const body = await facets.json()
		const facetKeys = Object.keys(body.facets?.facets ?? body.facets ?? {})
		expect(facetKeys).toContain('zaaktype')
		expect(facetKeys).not.toContain('registratiedatum')
	})
})
