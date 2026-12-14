/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The data-subject rights surface of the AVG page (avg-verwerkingsregister,
 * "admin-gated DSAR HTTP surface"): a user outside the admin group is turned
 * away by every DSAR endpoint, the Access (Art 15) action needs a subject on
 * the page and at the API, and a rectification without an object or without
 * changes is refused before anything is written. The detected-PII entity
 * registry answers its statistics with entity and relation totals per type and
 * per category.
 *
 * @e2e avg-verwerkingsregister::dsar-endpoints-are-admin-gated
 * @e2e avg-verwerkingsregister::inzage-requires-a-subject
 * @e2e avg-verwerkingsregister::rectification-validates-input
 * @e2e avg-verwerkingsregister::entity-statistics
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { makeRunId } from '../_fixtures.ts'

const APP = '/index.php/apps/openregister'
const AVG = `${APP}/api/avg`
const RUN = makeRunId().replace(/[^a-zA-Z0-9]/g, '')
const OUTSIDER = `dsaroutsider${RUN}`.slice(0, 60)
const OUTSIDER_PASSWORD = `Dsar-${RUN}-pw!`
const OCS_HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const JSON_HEADERS = { Accept: 'application/json', 'Content-Type': 'application/json' }

test.describe('AVG data-subject rights surface', () => {
	let outsider: APIRequestContext

	test.beforeAll(async ({ request, baseURL }) => {
		const added = await request.post('/ocs/v2.php/cloud/users', {
			headers: OCS_HEADERS,
			form: { userid: OUTSIDER, password: OUTSIDER_PASSWORD },
		})
		expect(added.status(), 'the non-admin user is created').toBe(200)
		outsider = await playwrightRequest.newContext({
			baseURL,
			// No admin session: a Nextcloud session cookie outranks Basic auth.
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: `Basic ${Buffer.from(`${OUTSIDER}:${OUTSIDER_PASSWORD}`).toString('base64')}`,
			},
		})
	})

	test.afterAll(async ({ request }) => {
		await outsider?.dispose()
		await request.delete(`/ocs/v2.php/cloud/users/${OUTSIDER}`, { headers: OCS_HEADERS })
	})

	test('a user outside the admin group is refused by every DSAR endpoint', async () => {
		const calls: Array<[string, () => ReturnType<APIRequestContext['get']>]> = [
			['access', () => outsider.get(`${AVG}/access?subject=jan@example.nl`)],
			['portability', () => outsider.get(`${AVG}/portability?subject=jan@example.nl`)],
			['erasure', () => outsider.post(`${AVG}/erasure`, { headers: JSON_HEADERS, data: { subject: 'jan@example.nl', dryRun: true } })],
			['rectification', () => outsider.post(`${AVG}/rectification`, { headers: JSON_HEADERS, data: { objectId: 1, changes: { naam: 'x' } } })],
			['compliance', () => outsider.get(`${AVG}/compliance`)],
		]
		for (const [name, call] of calls) {
			const res = await call()
			expect(res.status(), `${name} refuses a non-admin`).toBe(403)
			const body = await res.json().catch(() => ({}))
			// The controller's own refusal carries {error}; the security
			// middleware's refusal of a non-admin route carries {message}.
			expect(String(body.error ?? body.message ?? ''), `${name} says why`).not.toBe('')
			expect(body.results, `${name} did no DSAR work`).toBeUndefined()
		}
	})

	test('Access (Art 15) needs a subject on the page and at the API', async ({ page, request }) => {
		await page.goto(`${APP}/avg`, { waitUntil: 'domcontentloaded' })
		// A fresh instance may still show the first-time setup wizard over the
		// page (global-setup's localStorage dismissal does not always reach it).
		const wizard = page.getByRole('dialog', { name: 'Set up Open Register' })
		if (await wizard.waitFor({ state: 'visible', timeout: 5_000 }).then(() => true, () => false)) {
			await wizard.getByRole('button', { name: 'Cancel' }).click()
		}
		await page.getByRole('button', { name: 'DSAR', exact: true }).click({ timeout: 30_000 })
		const subject = page.getByLabel('Subject identifier (email, BSN, name, etc.)')
		await expect(subject, 'the DSAR tab shows the subject field').toBeVisible()
		const access = page.getByRole('button', { name: 'Access (Art 15)' })
		await expect(access, 'Access is offered without a subject only as disabled').toBeDisabled()
		await subject.fill(`nobody-${RUN}@example.nl`)
		await expect(access, 'a subject enables Access').toBeEnabled()
		await subject.fill('')
		await expect(access, 'clearing the subject disables Access again').toBeDisabled()

		const missing = await request.get(`${AVG}/access`)
		expect(missing.status(), 'access without a subject').toBe(422)
		expect((await missing.json()).error).toBe('`subject` query parameter is required')

		const valid = await request.get(`${AVG}/access?subject=${encodeURIComponent(`nobody-${RUN}@example.nl`)}&type=email`)
		expect(valid.status(), 'access with a subject').toBe(200)
		const body = await valid.json()
		expect(Object.keys(body).sort()).toEqual(['count', 'results', 'subject', 'type'])
		expect(body.subject).toBe(`nobody-${RUN}@example.nl`)
		expect(body.type).toBe('email')
		expect(body.count).toBe(body.results.length)
	})

	test('a rectification without an object or without changes is refused', async ({ request }) => {
		const post = (data: Record<string, unknown>) => request.post(`${AVG}/rectification`, { headers: JSON_HEADERS, data })

		const noObject = await post({ objectId: 0, changes: { naam: 'Jan' } })
		expect(noObject.status(), 'objectId 0').toBe(422)
		expect((await noObject.json()).error).toBe('`objectId` is required')

		const noChanges = await post({ objectId: 987654321, changes: {} })
		expect(noChanges.status(), 'empty changes').toBe(422)
		expect((await noChanges.json()).error).toBe('`changes` must be a non-empty object')

		const unknown = await post({ objectId: 987654321, changes: { naam: 'Jan' } })
		expect(unknown.status(), 'an object that does not exist').toBe(404)
		const body = await unknown.json()
		expect(body.objectId).toBe(987654321)
		expect(String(body.error)).not.toBe('')
	})

	test('the detected-PII entity registry reports its statistics', async ({ request }) => {
		const res = await request.get(`${APP}/api/entities/stats`, { headers: { Accept: 'application/json' } })
		expect(res.status(), 'the statistics answer').toBe(200)
		const body = await res.json()
		expect(body.success).toBe(true)
		expect(Object.keys(body.data).sort()).toEqual(['byCategory', 'byType', 'totalEntities', 'totalRelations'])
		expect(Number.isInteger(body.data.totalEntities), 'totalEntities is a count').toBe(true)
		expect(Number.isInteger(body.data.totalRelations), 'totalRelations is a count').toBe(true)
		// Every entity has one type and one category, so both breakdowns add up to the total.
		const sum = (counts: Record<string, number> | number[]) => Object.values(counts).reduce((a, b) => a + Number(b), 0)
		expect(sum(body.data.byType), 'the per-type counts add up').toBe(body.data.totalEntities)
		expect(sum(body.data.byCategory), 'the per-category counts add up').toBe(body.data.totalEntities)
	})
})
