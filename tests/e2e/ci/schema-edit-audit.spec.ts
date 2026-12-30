/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A schema edit is audited and shown on the schema's Changes tab
 * (history-schema-and-settings-edits-audited task 4.2).
 *
 * An administrator narrows a property (its maxLength from 200 to 50). The
 * schema's Changes tab then lists that edit with the property's path and the
 * old and new value. The changes read is administrator-only: a signed-in user
 * who is not an administrator gets 403 on `GET /api/schemas/{id}/changes`.
 *
 * @e2e openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/specs
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

/** A unique suffix so a re-run against the same instance never collides. */
const RUN = randomBytes(4).toString('hex')
const SLUG = `e2e-audit-${RUN}`
const READER = `e2e-audit-reader-${RUN}`
const READER_PASS = `E2e-Audit-${RUN}-Pass-7`

/** An API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		// Without this the context inherits the describe's admin storageState,
		// and Nextcloud answers the admin session cookie, not the Basic header:
		// every "other user" request would silently run as admin.
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** The schema body with the title property capped at the given length. */
function schemaBody(maxLength: number): Record<string, unknown> {
	return {
		slug: SLUG,
		title: `e2e audited schema ${RUN}`,
		properties: { title: { type: 'string', maxLength } },
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('schema-edit-audit', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let schemaId = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		const created = await admin.post(`${API}/schemas`, { data: schemaBody(200) })
		expect(created.ok(), await created.text()).toBeTruthy()
		schemaId = String((await created.json()).id)

		const user = await admin.post('/ocs/v1.php/cloud/users?format=json', {
			form: { userid: READER, password: READER_PASS },
		})
		expect(user.ok(), await user.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.delete(`/ocs/v1.php/cloud/users/${READER}?format=json`)
	})

	test('an administrator narrows a property and sees the edit on the Changes tab', async ({
		page,
	}) => {
		// Narrowing is a breaking change, so the save says it knows.
		const narrowed = await admin.put(`${API}/schemas/${schemaId}`, {
			data: { ...schemaBody(50), acknowledgeBreaking: true },
		})
		expect(narrowed.ok(), await narrowed.text()).toBeTruthy()

		// The read the tab uses names the narrowed path with both values.
		const changes = await admin.get(`${API}/schemas/${schemaId}/changes`)
		expect(changes.status()).toBe(200)
		const fields = ((await changes.json()).results ?? [])
			.filter((row: { action: string }) => row.action === 'schema.updated')
			.flatMap(
				(row: {
					changed?: {
						fields?: Array<{ path: string; old: unknown; new: unknown }>
					}
				}) => row.changed?.fields ?? [],
			)
		expect(fields).toContainEqual({
			path: 'properties.title.maxLength',
			old: 200,
			new: 50,
		})

		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		const tab = page.locator('button.tabButton', { hasText: 'Changes' })
		await expect(tab, 'an administrator has the Changes tab').toBeVisible({
			timeout: 30_000,
		})
		await tab.click()

		const row = page.locator('.entityChanges__fields tr', {
			hasText: 'properties.title.maxLength',
		})
		await expect(row, 'the narrowed property is listed by its path').toBeVisible(
			{ timeout: 15_000 },
		)
		const cells = row.locator('td')
		await expect(cells.nth(0)).toHaveText('properties.title.maxLength')
		await expect(cells.nth(1), 'the old value').toHaveText('200')
		await expect(cells.nth(2), 'the new value').toHaveText('50')
	})

	test('a user who is not an administrator cannot read the changes', async () => {
		const reader = await contextFor(READER, READER_PASS)
		const who = await reader.get('/ocs/v2.php/cloud/user?format=json')
		expect(
			(await who.json()).ocs.data.id,
			'the request runs as the reader, not as admin',
		).toBe(READER)
		const response = await reader.get(`${API}/schemas/${schemaId}/changes`)
		expect(response.status()).toBe(403)
		await reader.dispose()
	})
})
