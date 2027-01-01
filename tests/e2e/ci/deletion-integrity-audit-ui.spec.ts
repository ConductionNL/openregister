/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a referential-integrity delete leaves on the audit trail page
 * (deletion-audit-trail), seen in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The unit tests pin the entries ReferentialIntegrityService and DeleteObject
 * write. What they cannot see is the page a steward reads afterwards: that a
 * person deleted through the API leaves one row per cascaded order and order
 * line, one row per cleared or defaulted reference and one row for a delete a
 * RESTRICT reference refused, each under its own action, attributed to the user
 * who asked, and that opening a row shows the trigger object and the property
 * the rule ran on.
 *
 * The fixture (one register, six schemas):
 *   person   <- order.assignee     CASCADE
 *   order    <- line.order         CASCADE (chain)
 *   person   <- note.person        SET_NULL
 *   person   <- task.owner         SET_DEFAULT (default: the fallback person)
 *   person   <- ticket.person      RESTRICT
 * `Piet` is referenced by one order (with one line), a second order that was
 * already deleted before him, one note and one task;
 * deleting him runs every rule but RESTRICT. `Klaas` is referenced by three
 * tickets; deleting him is refused.
 *
 * Needs a database with JSON relation lookups (PostgreSQL or MariaDB): on
 * SQLite the relation index finds no dependants and no rule runs.
 *
 * SELF-CLEANING. Everything is created under a per-run slug and removed in
 * `afterAll`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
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

test.describe.configure({ mode: 'serial' })

test.describe('deletion-integrity-audit-ui', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	let registerId = ''
	const schema: Record<string, string> = {}
	const obj: Record<string, string> = {}
	let klaasRefusal = 0

	/** The audit trail page filtered to one schema and one action of this run. */
	function auditPage(schemaKey: string, action: string): string {
		const from = new Date(Date.now() - 86_400_000).toISOString()
		const to = new Date(Date.now() + 86_400_000).toISOString()
		const query = new URLSearchParams({
			schema: schema[schemaKey],
			action,
			dateFrom: from,
			dateTo: to,
		})
		return `/index.php/apps/openregister/audit-trails?${query.toString()}`
	}

	/** Open the filtered page, wait for its list request, and answer the table rows. */
	async function openRows(page: Page, schemaKey: string, action: string) {
		const listed = page.waitForResponse(
			(resp) =>
				/\/api\/(v1\/)?audit-trails\?/.test(resp.url())
				&& resp.url().includes(`schema=${schema[schemaKey]}`)
				&& resp.url().includes(`action=${encodeURIComponent(action)}`),
		)
		await page.goto(auditPage(schemaKey, action), {
			waitUntil: 'domcontentloaded',
		})
		expect((await listed).status(), 'the filtered list answers').toBe(200)
		return page.locator('tbody tr')
	}

	/** Open "View changes" on a row and answer the dialog. */
	async function viewChanges(page: Page, row: ReturnType<Page['locator']>) {
		await row.getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'View changes' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Changes for audit trail' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		return dialog
	}

	test.beforeAll(async ({ request }) => {
		const ref = (
			target: string,
			onDelete: string,
			extra: Record<string, unknown> = {},
		) => ({ type: 'string', $ref: target, onDelete, ...extra })

		schema.person = await create(request, `${API}/schemas`, {
			title: `Person ${RUN_ID}`,
			slug: `${RUN_ID}-person`,
			properties: { name: { type: 'string' } },
		})
		schema.order = await create(request, `${API}/schemas`, {
			title: `Order ${RUN_ID}`,
			slug: `${RUN_ID}-order`,
			properties: {
				title: { type: 'string' },
				assignee: ref(schema.person, 'CASCADE'),
			},
		})
		schema.line = await create(request, `${API}/schemas`, {
			title: `Line ${RUN_ID}`,
			slug: `${RUN_ID}-line`,
			properties: {
				title: { type: 'string' },
				order: ref(schema.order, 'CASCADE'),
			},
		})
		schema.note = await create(request, `${API}/schemas`, {
			title: `Note ${RUN_ID}`,
			slug: `${RUN_ID}-note`,
			properties: {
				title: { type: 'string' },
				person: ref(schema.person, 'SET_NULL'),
			},
		})
		schema.ticket = await create(request, `${API}/schemas`, {
			title: `Ticket ${RUN_ID}`,
			slug: `${RUN_ID}-ticket`,
			properties: {
				title: { type: 'string' },
				person: ref(schema.person, 'RESTRICT'),
			},
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Integrity ${RUN_ID}`,
			slug: `${RUN_ID}-integrity`,
			schemas: [
				schema.person,
				schema.order,
				schema.line,
				schema.note,
				schema.ticket,
			].map(Number),
		})
		const objects = (key: string) =>
			`${API}/objects/${registerId}/${schema[key]}`

		obj.piet = await create(request, objects('person'), {
			name: `Piet ${RUN_ID}`,
		})
		obj.klaas = await create(request, objects('person'), {
			name: `Klaas ${RUN_ID}`,
		})
		obj.fallback = await create(request, objects('person'), {
			name: `Fallback ${RUN_ID}`,
		})

		// The SET_DEFAULT schema needs the fallback person's uuid, so they come after it.
		schema.task = await create(request, `${API}/schemas`, {
			title: `Task ${RUN_ID}`,
			slug: `${RUN_ID}-task`,
			properties: {
				title: { type: 'string' },
				owner: ref(schema.person, 'SET_DEFAULT', { default: obj.fallback }),
			},
		})
		const updated = await request.put(`${API}/registers/${registerId}`, {
			headers: JSON_HEADERS,
			data: {
				title: `Integrity ${RUN_ID}`,
				slug: `${RUN_ID}-integrity`,
				schemas: Object.values(schema).map(Number),
			},
		})
		expect(
			updated.status(),
			`the register takes the later schema: ${await updated.text()}`,
		).toBeLessThan(300)

		obj.order = await create(request, objects('order'), {
			title: `Order ${RUN_ID}`,
			assignee: obj.piet,
		})
		obj.oldOrder = await create(request, objects('order'), {
			title: `Old order ${RUN_ID}`,
			assignee: obj.piet,
		})
		obj.line = await create(request, objects('line'), {
			title: `Line ${RUN_ID}`,
			order: obj.order,
		})
		obj.note = await create(request, objects('note'), {
			title: `Note ${RUN_ID}`,
			person: obj.piet,
		})
		obj.task = await create(request, objects('task'), {
			title: `Task ${RUN_ID}`,
			owner: obj.piet,
		})
		for (const n of [1, 2, 3]) {
			obj[`ticket${n}`] = await create(request, objects('ticket'), {
				title: `Ticket ${n} ${RUN_ID}`,
				person: obj.klaas,
			})
		}

		// The old order is deleted on its own first: the cascade must pass it by.
		const oldOrder = await request.delete(`${objects('order')}/${obj.oldOrder}`)
		expect(oldOrder.status(), 'the old order is deleted first').toBeLessThan(300)

		const piet = await request.delete(`${objects('person')}/${obj.piet}`)
		expect(
			piet.status(),
			`deleting Piet runs the rules: ${await piet.text()}`,
		).toBeLessThan(300)

		const klaas = await request.delete(`${objects('person')}/${obj.klaas}`)
		klaasRefusal = klaas.status()
	})

	test.afterAll(async ({ request }) => {
		if (registerId) {
			for (const key of [
				'ticket',
				'task',
				'note',
				'line',
				'order',
				'person',
			]) {
				if (!schema[key]) {
					continue
				}
				const listed = await request.get(
					`${API}/objects/${registerId}/${schema[key]}?_limit=100`,
				)
				const body = listed.ok() ? await listed.json() : { results: [] }
				for (const row of body.results ?? []) {
					await request.delete(
						`${API}/objects/${registerId}/${schema[key]}/${row['@self']?.id ?? row.id}`,
					)
				}
			}
			await request.delete(`${API}/registers/${registerId}`)
		}
		for (const id of Object.values(schema)) {
			await request.delete(`${API}/schemas/${id}`)
		}
	})

	// @e2e deletion-audit-trail::single-cascade-deletion
	test('the cascaded order shows as one cascade-delete row naming Piet and the assignee property', async ({
		page,
	}) => {
		const rows = await openRows(
			page,
			'order',
			'referential_integrity.cascade_delete',
		)
		await expect(
			rows,
			'one cascade row: the order, not the order deleted before',
		).toHaveCount(1, { timeout: 30_000 })
		await expect(rows.first()).toContainText(
			'REFERENTIAL_INTEGRITY.CASCADE_DELETE',
		)
		await expect(
			rows.first(),
			'attributed to the user who deleted Piet',
		).toContainText('admin')

		const dialog = await viewChanges(page, rows.first())
		await expect(dialog, 'the trigger object is Piet').toContainText(obj.piet)
		await expect(dialog, 'the property the rule ran on').toContainText(
			'assignee',
		)
		await expect(dialog, 'the order title it held').toContainText(
			`Order ${RUN_ID}`,
		)
	})

	// @e2e deletion-audit-trail::chain-cascade-deletion-across-multiple-levels
	test('the order line two levels down shows its own cascade row tracing back to Piet', async ({
		page,
	}) => {
		const rows = await openRows(
			page,
			'line',
			'referential_integrity.cascade_delete',
		)
		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		await expect(rows.first()).toContainText(
			'REFERENTIAL_INTEGRITY.CASCADE_DELETE',
		)

		const dialog = await viewChanges(page, rows.first())
		await expect(
			dialog,
			'the trigger is the root, Piet, not the order between',
		).toContainText(obj.piet)
		await expect(dialog, 'the property of this level').toContainText(obj.order)
	})

	// @e2e deletion-audit-trail::skip-already-soft-deleted-objects-during-cascade
	test('the order deleted before Piet has its own delete row and no cascade row', async ({
		page,
	}) => {
		const deletes = await openRows(page, 'order', 'delete')
		await expect(
			deletes,
			'the old order was deleted once, on its own',
		).toHaveCount(1, { timeout: 30_000 })
		await expect(deletes.first()).toContainText('DELETE')

		const cascades = await openRows(
			page,
			'order',
			'referential_integrity.cascade_delete',
		)
		await expect(cascades).toHaveCount(1, { timeout: 30_000 })
		const dialog = await viewChanges(page, cascades.first())
		await expect(dialog, 'the only cascade row is the live order').toContainText(
			`Order ${RUN_ID}`,
		)
		await expect(dialog, 'and not the order deleted before').not.toContainText(
			`Old order ${RUN_ID}`,
		)
	})

	// @e2e deletion-audit-trail::setnull-on-single-property
	test('the note whose person was cleared shows a set-null row with the previous value', async ({
		page,
	}) => {
		const rows = await openRows(page, 'note', 'referential_integrity.set_null')
		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		await expect(rows.first()).toContainText('REFERENTIAL_INTEGRITY.SET_NULL')
		await expect(rows.first()).toContainText('admin')

		const dialog = await viewChanges(page, rows.first())
		await expect(dialog, 'the property that was cleared').toContainText('person')
		await expect(
			dialog,
			'its previous value and the trigger: Piet',
		).toContainText(obj.piet)
	})

	// @e2e deletion-audit-trail::deletion-blocked-by-restrict
	test('the refused delete of Klaas shows a restrict-blocked row naming three tickets', async ({
		page,
		request,
	}) => {
		expect(klaasRefusal, 'deleting Klaas is refused with 409').toBe(409)
		const klaas = await request.get(
			`${API}/objects/${registerId}/${schema.person}/${obj.klaas}`,
		)
		expect(klaas.status(), 'Klaas is still there').toBe(200)

		const rows = await openRows(
			page,
			'person',
			'referential_integrity.restrict_blocked',
		)
		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		await expect(rows.first()).toContainText(
			'REFERENTIAL_INTEGRITY.RESTRICT_BLOCKED',
		)
		await expect(rows.first()).toContainText('admin')

		const dialog = await viewChanges(page, rows.first())
		await expect(dialog, 'the blocking count').toContainText('3')
		await expect(dialog, 'the blocking property').toContainText('person')
		await expect(dialog, 'the reason').toContainText(
			'RESTRICT constraint prevents deletion',
		)
	})
})
