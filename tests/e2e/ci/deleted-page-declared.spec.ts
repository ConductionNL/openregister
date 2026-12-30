/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Deleted page is a declared index page (story #21667): an index over
 * GET /api/deleted with register, schema and deleted-by facets, the deletion
 * statistics and the top deleters in its footer, and no hand-written view or
 * sidebar behind it.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The manifest and the endpoint are unit-tested on their own. This drives the
 * page the manifest declares: a soft-deleted object shows up with its register
 * and schema names (the column formatters), picking this run's register in the
 * page's own facet narrows the list to it, and the statistics and top deleters
 * render from their endpoints.
 *
 * SELF-CLEANING. Everything is created under a per-run slug and removed in `afterAll`.
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const DELETED_PAGE = '/index.php/apps/openregister/deleted'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}
const OBJECT_NAME = `Declared-deleted-${RUN_ID}`
const REGISTER_TITLE = `Declared trash ${RUN_ID}`
const SCHEMA_TITLE = `Declared trash schema ${RUN_ID}`

/** POST one entity and answer its id (schemas, registers) or uuid (objects). */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(
		resp.status(),
		`POST ${url} is accepted: ${await resp.text()}`,
	).toBeLessThan(300)
	const body = await resp.json()
	return String(body['@self']?.id ?? body.id)
}

/** The table row of one deleted object. */
function rowOf(page: Page, name: string) {
	return page.locator('tr').filter({ hasText: name }).first()
}

test.describe.configure({ mode: 'serial' })

test.describe('deleted-page-declared', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	let registerId = ''
	let schemaId = ''
	let uuid = ''
	let api: APIRequestContext

	test.beforeAll(async ({ playwright }) => {
		api = await playwright.request.newContext({
			storageState: STORAGE_STATE,
			baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
		})
		schemaId = await create(api, `${API}/schemas`, {
			title: SCHEMA_TITLE,
			slug: `declared-trash-${RUN_ID}`,
			version: '1.0.0',
			properties: { name: { type: 'string' } },
		})
		registerId = await create(api, `${API}/registers`, {
			title: REGISTER_TITLE,
			slug: `declared-trash-reg-${RUN_ID}`,
			schemas: [Number(schemaId)],
		})
		uuid = await create(api, `${API}/objects/${registerId}/${schemaId}`, {
			name: OBJECT_NAME,
		})
		const deleted = await api.delete(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ headers: JSON_HEADERS },
		)
		expect(deleted.status(), 'the object is soft-deleted').toBeLessThan(300)
	})

	test.afterAll(async () => {
		await api.delete(`${API}/deleted/${uuid}?force=true`, { headers: JSON_HEADERS })
		await api.delete(`${API}/registers/${registerId}`, { headers: JSON_HEADERS })
		await api.delete(`${API}/schemas/${schemaId}`, { headers: JSON_HEADERS })
		await api.dispose()
	})

	// @e2e openregister-app-manifest::the-deleted-page-is-an-index-over-soft-deleted-objects
	test('the declared page lists a deleted object with its register and schema names', async ({
		page,
	}) => {
		await page.goto(DELETED_PAGE, { waitUntil: 'domcontentloaded' })
		const row = rowOf(page, OBJECT_NAME)
		await expect(row, 'the deleted object is listed').toBeVisible({ timeout: 60_000 })
		await expect(row, 'the register column shows its title').toContainText(REGISTER_TITLE)
		await expect(row, 'the schema column shows its title').toContainText(SCHEMA_TITLE)
		// The deleted date reads the marker's deletedAt: this year, while the
		// destroyable-from date lies two years ahead by default.
		await expect(row, 'the deleted date is shown').toContainText(String(new Date().getFullYear()))

		// The footer carries the statistics and the top deleters.
		await expect(page.getByText('Total deleted items')).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText('Deleted this week')).toBeVisible()
		await expect(page.getByRole('heading', { name: 'Top deleters' })).toBeVisible()
	})

	// @e2e openregister-app-manifest::the-deleted-page-is-an-index-over-soft-deleted-objects
	test('picking a register in the page facet asks the endpoint for that register only', async ({
		page,
	}) => {
		await page.goto(DELETED_PAGE, { waitUntil: 'domcontentloaded' })
		await expect(rowOf(page, OBJECT_NAME)).toBeVisible({ timeout: 60_000 })

		// The facet is a native select in the page's actions bar; its options
		// are the registers the endpoint counted, by id.
		const register = page.getByTestId('cn-source-facet-register').locator('select')
		await expect(register).toBeVisible({ timeout: 15_000 })
		await expect(register.locator(`option[value="${registerId}"]`)).toHaveCount(1, {
			timeout: 15_000,
		})
		const narrowed = page.waitForRequest(
			(req) =>
				/\/api\/(v1\/)?deleted\?/.test(req.url())
				&& new URL(req.url()).searchParams.get('register') === registerId,
			{ timeout: 30_000 },
		)
		await register.selectOption(registerId)
		await narrowed

		await expect(rowOf(page, OBJECT_NAME), 'this run\'s object stays listed').toBeVisible({
			timeout: 30_000,
		})
		// The list is the page's first table; the top deleters table sits in the footer.
		const listRows = page.locator('table').first().locator('tbody tr')
		await expect(listRows, 'only this register\'s object is listed').toHaveCount(1, {
			timeout: 30_000,
		})
	})
})
