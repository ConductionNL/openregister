/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EVERY WRITE LEAVES ITS AUDIT ENTRY, as the audit trail page lists it
 * (openspec/specs/audit-trail-immutable, requirement "Audit Trail Entry
 * Creation").
 *
 * The fixture creates an object, changes its title and deletes it. The
 * audit trail page must list one CREATE, one UPDATE and one DELETE row for
 * that register and schema, each attributed to the acting user.
 *
 * @e2e audit-trail-immutable::audit-entry-for-object-creation
 * @e2e audit-trail-immutable::audit-entry-for-object-update
 * @e2e audit-trail-immutable::audit-entry-for-object-deletion
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own register and schema, so
 * its rows are told apart by their ids; afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
let registerId = ''
let schemaId = ''

/**
 * The audit rows of this run's register and schema, one text line per row.
 *
 * @param page The page.
 * @return The row texts, newest first.
 */
async function ownRows(page: Page): Promise<string[]> {
	const pattern = new RegExp(`\\t${registerId}\\t${ADMIN}\\t${schemaId}\\t`)
	const rows = await page.locator('table tbody tr').allInnerTexts()
	return rows.filter((row) => pattern.test(row))
}

test.describe.configure({ mode: 'serial' })

test.describe('every write leaves its audit entry', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.setTimeout(90_000)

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
				title: `Melding ${RUN}`,
				slug: `melding-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: `meldingen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: 'Overlast' },
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		const uuid = String(body['@self']?.id ?? body.id)
		const updated = await api.put(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ data: { title: 'Geluidsoverlast' } },
		)
		expect(updated.status(), await updated.text()).toBeLessThan(300)
		const deleted = await api.delete(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect(deleted.status(), await deleted.text()).toBeLessThan(300)
	})

	test.afterAll(async () => {
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('the audit trail page lists a create, an update and a delete entry by the acting user', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/audit-trails')
		await expect(page.locator('table tbody tr').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(async () => {
			const rows = await ownRows(page)
			const actions = rows
				.map((row) => row.split('\t')[0])
				.filter((action) => action !== 'READ')
				.sort()
			expect(actions, 'one entry per write, by the acting user').toEqual([
				'CREATE',
				'DELETE',
				'UPDATE',
			])
		}).toPass({ timeout: 30_000, intervals: [2000] })
	})
})
