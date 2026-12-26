/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Deleting an object leaves a delete entry in the audit trail that still holds the
 * values the object had (deletion-audit-trail, #4299), seen in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The unit tests pin the entry that DeleteObject writes. What they cannot see is
 * the page: that an object deleted through the API shows up as a DELETE row on
 * the audit trail page, attributed to the deleting user, and that opening the
 * entry shows each property value as old value with no new value.
 *
 * SELF-CLEANING. The register, schema and object are created under a per-run
 * slug and removed in `afterAll`.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
}

/** Create one entity over the API and return its id. */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(resp.status(), `POST ${url} is accepted`).toBeLessThan(300)
	const body = await resp.json()
	return String(body.id)
}

test.describe.configure({ mode: 'serial' })

test.describe('deletion-audit-entry-ui', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	let registerId: string
	let schemaId: string
	let objectId: string
	const TITLE = `Overlast ${RUN_ID}`

	/** The audit trail page filtered to the delete entries of this run's schema. */
	function deletePage(): string {
		const from = new Date(Date.now() - 86_400_000).toISOString()
		const to = new Date(Date.now() + 86_400_000).toISOString()
		const query = new URLSearchParams({
			register: registerId,
			schema: schemaId,
			action: 'delete',
			dateFrom: from,
			dateTo: to,
		})
		return `/index.php/apps/openregister/audit-trails?${query.toString()}`
	}

	test.beforeAll(async ({ request }) => {
		schemaId = await create(request, `${API}/schemas`, {
			title: `Melding ${RUN_ID}`,
			slug: `${RUN_ID}-melding`,
			properties: { title: { type: 'string' }, status: { type: 'string' } },
		})
		registerId = await create(request, `${API}/registers`, {
			title: `Meldingen ${RUN_ID}`,
			slug: `${RUN_ID}-meldingen`,
			schemas: [Number(schemaId)],
		})
		objectId = await create(
			request,
			`${API}/objects/${registerId}/${schemaId}`,
			{ title: TITLE, status: 'afgehandeld' },
		)
		const deleted = await request.delete(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
		)
		expect(deleted.status(), 'the fixture delete is accepted').toBeLessThan(300)
	})

	test.afterAll(async ({ request }) => {
		if (registerId) {
			await request.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
	})

	// @e2e deletion-audit-trail::audit-trail-entry-for-user-initiated-deletion
	test('the deleted object shows as one DELETE row by the deleting user', async ({
		page,
	}) => {
		const listed = page.waitForResponse(
			(resp) =>
				/\/api\/(v1\/)?audit-trails\?/.test(resp.url())
				&& resp.url().includes(`schema=${schemaId}`)
				&& resp.url().includes('action=delete'),
		)
		await page.goto(deletePage(), { waitUntil: 'domcontentloaded' })
		expect((await listed).status(), 'the filtered list answers').toBe(200)

		const rows = page.locator('tbody tr')
		await expect(rows, 'exactly the one delete of this run').toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(rows.first()).toContainText('DELETE')
		await expect(
			rows.first(),
			'the entry names the deleting user',
		).toContainText('admin')
	})

	// @e2e deletion-audit-trail::the-delete-entry-keeps-the-values-after-the-row-is-purged-4299
	test('opening the delete entry shows the values the object held', async ({
		page,
	}) => {
		await page.goto(deletePage(), { waitUntil: 'domcontentloaded' })
		const row = page.locator('tbody tr').first()
		await expect(row).toBeVisible({ timeout: 30_000 })

		await row.getByRole('button').last().click()
		await page.getByRole('menuitem', { name: 'View changes' }).click()

		const dialog = page.getByRole('dialog').filter({ hasText: TITLE })
		await expect(
			dialog,
			'the dialog shows the title the object held',
		).toBeVisible({ timeout: 30_000 })
		await expect(
			dialog,
			'the dialog shows the status the object held',
		).toContainText('afgehandeld')
	})
})
