/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The administrator's audit pages (audit-trail-immutable), seen in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The unit tests pin the mapper's sort and filter, the entity edit listener and
 * the statistics rows. These tests drive the real pages: a header sort that
 * survives paging, an action prefix in the page's address, the settings
 * statistics without a clear action for audit trails, a deleted register's row,
 * the administrative view kept apart from record history, and a schema's
 * Changes tab.
 *
 * SELF-CLEANING. Every register, schema and object is created under a per-run
 * slug and removed in `afterAll`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const AUDIT_PAGE = '/index.php/apps/openregister/audit-trails'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}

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

/** A list request of the audit trail page. */
function isAuditList(url: string): boolean {
	return /\/api\/(v1\/)?audit-trails\?/.test(url)
}

/** Open an audit trail page address and answer the list request it makes. */
async function openAudit(page: Page, query: Record<string, string> = {}) {
	const listed = page.waitForResponse(
		(resp) => isAuditList(resp.url()) && resp.request().method() === 'GET',
	)
	const search = new URLSearchParams(query).toString()
	await page.goto(search ? `${AUDIT_PAGE}?${search}` : AUDIT_PAGE, {
		waitUntil: 'domcontentloaded',
	})
	const response = await listed
	expect(response.status(), 'the list answers').toBe(200)
	return response
}

test.describe.configure({ mode: 'serial' })

test.describe('audit-trail-admin-page-ui', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	let schemaId = ''
	let registerId = ''
	let goneRegisterId = ''
	const GONE_SLUG = `${RUN_ID}-archief-oud`
	const GONE_TITLE = `Archief oud ${RUN_ID}`
	let objectUuid = ''

	test.beforeAll(async ({ request }) => {
		schemaId = await create(request, `${API}/schemas`, {
			title: `Melding ${RUN_ID}`,
			slug: `${RUN_ID}-melding`,
			properties: { title: { type: 'string' }, status: { type: 'string' } },
		})
		// Three edits of the schema for its Changes tab.
		for (const n of [1, 2, 3]) {
			const edited = await request.put(`${API}/schemas/${schemaId}`, {
				headers: JSON_HEADERS,
				data: {
					title: `Melding ${RUN_ID} v${n}`,
					properties: {
						title: { type: 'string' },
						status: { type: 'string' },
					},
				},
			})
			expect(edited.status(), `schema edit ${n}`).toBe(200)
		}
		registerId = await create(request, `${API}/registers`, {
			title: `Meldingen ${RUN_ID}`,
			slug: `${RUN_ID}-meldingen`,
			schemas: [Number(schemaId)],
		})
		// One object updated five times: record history, not administrative.
		objectUuid = await create(
			request,
			`${API}/objects/${registerId}/${schemaId}`,
			{ title: `Melding ${RUN_ID}`, status: 'nieuw' },
		)
		for (const n of [1, 2, 3, 4, 5]) {
			const updated = await request.put(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
				{
					headers: JSON_HEADERS,
					data: { title: `Melding ${RUN_ID}`, status: `stap ${n}` },
				},
			)
			expect(updated.status(), `object update ${n}`).toBe(200)
		}
		// A register with three schemas that is deleted.
		const goneSchemas: number[] = []
		for (const n of [1, 2, 3]) {
			goneSchemas.push(
				Number(
					await create(request, `${API}/schemas`, {
						title: `Oud ${n} ${RUN_ID}`,
						slug: `${RUN_ID}-oud-${n}`,
						properties: { title: { type: 'string' } },
					}),
				),
			)
		}
		goneRegisterId = await create(request, `${API}/registers`, {
			title: GONE_TITLE,
			slug: GONE_SLUG,
			schemas: goneSchemas,
		})
		const gone = await request.delete(`${API}/registers/${goneRegisterId}`, {
			headers: JSON_HEADERS,
		})
		expect(
			gone.status(),
			`the register is deleted: ${await gone.text()}`,
		).toBeLessThan(300)
		for (const id of goneSchemas) {
			await request.delete(`${API}/schemas/${id}`, { headers: JSON_HEADERS })
		}
		// A search, so the search trails row has something to clear.
		await request.get(
			`${API}/objects/${registerId}/${schemaId}?_search=${RUN_ID}`,
			{ headers: JSON_HEADERS },
		)
	})

	test.afterAll(async ({ request }) => {
		if (objectUuid) {
			await request.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
				{ headers: JSON_HEADERS },
			)
		}
		if (registerId) {
			await request.delete(`${API}/registers/${registerId}`, {
				headers: JSON_HEADERS,
			})
		}
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`, {
				headers: JSON_HEADERS,
			})
		}
	})

	// @e2e audit-trail-immutable::sort-the-audit-trail-by-user-and-page-on
	test('sorting by User and paging on keeps the sort in the request', async ({
		page,
	}) => {
		await openAudit(page)
		const pager = page.getByRole('button', { name: /next page|^2$/i }).first()

		const sorted = page.waitForResponse(
			(resp) => isAuditList(resp.url()) && resp.url().includes('user_name'),
		)
		await page
			.getByRole('columnheader', { name: 'User' })
			.getByRole('button')
			.first()
			.click()
		const sortUrl = new URL((await sorted).url())
		expect(
			sortUrl.searchParams.get('sort'),
			'the header sorts on user_name',
		).toBe('user_name')
		expect(sortUrl.searchParams.get('order'), 'ascending first').toBe('ASC')

		const paged = page.waitForResponse(
			(resp) =>
				isAuditList(resp.url())
				&& new URL(resp.url()).searchParams.get('page') === '2',
		)
		await expect(pager).toBeVisible({ timeout: 30_000 })
		await pager.click()
		const pageUrl = new URL((await paged).url())
		expect(pageUrl.searchParams.get('sort'), 'page 2 keeps the sort').toBe(
			'user_name',
		)
		expect(pageUrl.searchParams.get('order'), 'page 2 keeps the direction').toBe(
			'ASC',
		)
	})

	// @e2e audit-trail-immutable::the-admin-list-filters-on-an-action-prefix
	test('an action prefix in the address lists only rows of that prefix', async ({
		page,
	}) => {
		await openAudit(page, { action: 'schema.*' })
		// schema.* rows are administrative changes: switch the view, the prefix stays.
		const filtered = page.waitForResponse(
			(resp) =>
				isAuditList(resp.url())
				&& new URL(resp.url()).searchParams.get('action') === 'schema.*'
				&& new URL(resp.url()).searchParams.get('category')
					=== 'administrative',
		)
		await page
			.locator('.audit-category-switch')
			.getByText('Administrative changes', { exact: true })
			.click()
		const response = await filtered
		expect(response.status(), 'the prefix reaches the list request').toBe(200)
		const body = await response.json()
		const actions: string[] = body.results.map(
			(row: { action: string }) => row.action,
		)
		expect(actions.length, 'the prefix matches rows').toBeGreaterThan(0)
		expect(
			actions.every((action) => action.startsWith('schema.')),
			`only schema.* rows: ${actions.join(', ')}`,
		).toBe(true)

		const rows = page.locator('tbody tr')
		await expect(rows.first()).toBeVisible({ timeout: 30_000 })
		for (const text of await rows.allInnerTexts()) {
			expect(text, 'every row on screen is a schema action').toMatch(
				/SCHEMA\./,
			)
		}
	})

	// @e2e audit-trail-immutable::the-settings-statistics-offer-no-clear-action-for-audit-trails
	test('the statistics offer Clear all on search trails and not on audit trails', async ({
		page,
	}) => {
		await page.goto('/index.php/settings/admin/openregister', {
			waitUntil: 'domcontentloaded',
		})
		const auditRow = page.locator('tr.stats-table-row').filter({
			has: page.locator('td.stats-table-label', {
				hasText: /^\s*Audit trails\s*$/,
			}),
		})
		const searchRow = page.locator('tr.stats-table-row').filter({
			has: page.locator('td.stats-table-label', {
				hasText: /^\s*Search trails\s*$/,
			}),
		})
		await expect(auditRow, 'the audit trails row is shown').toHaveCount(1, {
			timeout: 60_000,
		})
		await expect(searchRow).toHaveCount(1)

		await expect(
			auditRow.locator('td.stats-table-value').first(),
			'audit trails has rows to count',
		).not.toHaveText(/^\s*0\s*$/)
		await expect(
			auditRow.getByRole('button', { name: 'Clear all' }),
			'no clear action on audit trails',
		).toHaveCount(0)
		await expect(
			searchRow.getByRole('button', { name: 'Clear all' }),
			'search trails keeps its own',
		).toBeVisible()
	})

	// @e2e audit-trail-immutable::deleting-a-register-leaves-a-row
	test('the deleted register leaves a register.deleted row with slug, title, version and digest', async ({
		page,
	}) => {
		await openAudit(page, { action: 'register.deleted' })
		await page
			.locator('.audit-category-switch')
			.getByText('Administrative changes', { exact: true })
			.click()
		const row = page
			.locator('tbody tr')
			.filter({ hasText: 'REGISTER.DELETED' })
			.first()
		await expect(row).toBeVisible({ timeout: 30_000 })

		// Newest first: the register this spec deleted last is the first row.
		await row.getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'View changes' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Changes for audit trail' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(dialog, 'the slug').toContainText(GONE_SLUG)
		await expect(dialog, 'the title').toContainText(GONE_TITLE)
		await expect(dialog, 'the version').toContainText('0.0.1')
		await expect(dialog, 'the sha256 of the definition').toContainText(
			/sha256[\s\S]*[0-9a-f]{64}/,
		)
	})

	// @e2e audit-trail-immutable::an-auditor-reads-the-administrative-change-log-apart-from-record-history
	test('the administrative view lists the schema edits, record history the five object updates', async ({
		page,
	}) => {
		const domain = await openAudit(page, { schema: schemaId })
		const domainRows: Array<{ action: string; objectUuid?: string }> = (
			await domain.json()
		).results
		const updates = domainRows.filter(
			(row) => row.action === 'update' && row.objectUuid === objectUuid,
		)
		expect(updates.length, 'record history holds the five object updates').toBe(
			5,
		)
		expect(
			domainRows.some((row) => row.action.startsWith('schema.')),
			'and no schema row',
		).toBe(false)
		await expect(
			page.locator('tbody tr').filter({ hasText: 'UPDATE' }),
		).toHaveCount(5, { timeout: 30_000 })

		const administrative = page.waitForResponse(
			(resp) =>
				isAuditList(resp.url())
				&& resp.url().includes('category=administrative'),
		)
		await page
			.locator('.audit-category-switch')
			.getByText('Administrative changes', { exact: true })
			.click()
		const adminRows: Array<{
			action: string
			objectUuid?: string
			changed?: { slug?: string }
		}> = (await (await administrative).json()).results
		const mine = adminRows.filter(
			(row) => row.changed?.slug === `${RUN_ID}-melding`,
		)
		expect(
			mine.filter((row) => row.action === 'schema.updated').length,
			'the three schema edits are administrative',
		).toBe(3)
		expect(
			adminRows.some((row) => row.objectUuid === objectUuid),
			'and no object update',
		).toBe(false)
		await expect(
			page.locator('tbody tr').filter({ hasText: 'SCHEMA.UPDATED' }).first(),
		).toBeVisible({ timeout: 30_000 })
	})

	// @e2e audit-trail-immutable::an-administrator-opens-the-changes-tab
	test('the schema Changes tab lists the three edits newest first with who, when, cause and values', async ({
		page,
	}) => {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		const changes = page.waitForResponse((resp) =>
			resp.url().includes(`/schemas/${schemaId}/changes`),
		)
		await page.getByRole('button', { name: 'Changes' }).click()
		expect((await changes).status()).toBe(200)

		const edits = page.locator('.entityChanges__row').filter({
			has: page.locator('.entityChanges__path', { hasText: 'title' }),
		})
		await expect(edits, 'three title edits').toHaveCount(3, { timeout: 30_000 })
		for (const [i, n] of [
			[0, 3],
			[1, 2],
			[2, 1],
		] as const) {
			const edit = edits.nth(i)
			await expect(edit.locator('.entityChanges__who'), 'who').toHaveText(
				'admin',
			)
			await expect(
				edit.locator('.entityChanges__when'),
				'when',
			).not.toBeEmpty()
			await expect(
				edit.locator('.entityChanges__cause'),
				'cause',
			).not.toBeEmpty()
			await expect(
				edit.locator('tbody tr').filter({ hasText: 'title' }),
				`edit ${n}: new value`,
			).toContainText(`Melding ${RUN_ID} v${n}`)
		}
		await expect(
			edits.nth(0).locator('tbody tr').filter({ hasText: 'title' }),
			'newest first: v2 to v3',
		).toContainText(`Melding ${RUN_ID} v2`)
	})
})
