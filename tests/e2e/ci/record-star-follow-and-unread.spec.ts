/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FOLLOW, AND CATCH UP ON WHAT CHANGED — end to end.
 *
 * openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen task 3.1. A reader
 * follows a record from its page and finds it under Following; switching its
 * notifications off keeps it there. A colleague's change makes it unread for
 * the reader; opening its page clears that, and "Mark as unread" brings it
 * back. The lenses are read through the list query the tables page sends for
 * each lens tab (`_watching`, `_unread`), and the record page is driven in
 * the browser as the reader.
 *
 * @e2e object-read-state::an-opened-record-is-no-longer-unread
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own group, two users,
 * register, schema and object, and afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

const RUN = Date.now().toString(36) + Math.random().toString(36).slice(2, 6)
const GROUP = `or-follow-${RUN}`
const READER = `or-follow-reader-${RUN}`
const COLLEAGUE = `or-follow-colleague-${RUN}`
const PASS = `Fw!${RUN}-Zq9-${Math.random().toString(36).slice(2)}`

let admin: APIRequestContext
let reader: APIRequestContext
let colleague: APIRequestContext
let registerId = 0
let schemaId = 0
let objectId = ''

/**
 * An API context signed in as one user.
 *
 * @param user The user id
 * @param password The password
 * @return The context
 */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		httpCredentials: { username: user, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
}

/**
 * The ids the reader's list holds under one lens.
 *
 * @param lens The list parameter of the lens tab
 * @return The object ids
 */
async function idsUnder(lens: '_watching' | '_unread'): Promise<string[]> {
	const response = await reader.get(
		`${API}/objects/${registerId}/${schemaId}?${lens}=true&_limit=20`,
	)
	expect(
		response.status(),
		`the ${lens} list failed: ${await response.text()}`,
	).toBe(200)
	const body = await response.json()
	return (body.results ?? []).map((row: Record<string, unknown>) =>
		String((row['@self'] as Record<string, unknown>)?.id ?? row.id),
	)
}

/**
 * Open the record page and wait for it to render.
 *
 * @param page The browser page
 * @return Nothing
 */
async function openRecord(page: Page): Promise<void> {
	const readState = page.waitForResponse(
		(response) =>
			response.request().method() === 'PUT'
			&& /\/read-state$/.test(new URL(response.url()).pathname),
		{ timeout: 30_000 },
	)
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(page.getByTestId('cn-follow-toggle')).toBeVisible({
		timeout: 30_000,
	})
	expect(
		(await readState).status(),
		'opening the page did not mark the record read',
	).toBeLessThan(300)
}

test.describe
	.serial('follow a record and catch up on it (record-star-follow-and-unread-on-screen 3.1)', () => {
	test.use({
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${READER}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		expect(
			(
				await admin.post('/ocs/v2.php/cloud/groups?format=json', {
					data: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()
		for (const user of [READER, COLLEAGUE]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS, groups: [GROUP] },
			})
			expect(
				made.ok(),
				`creating ${user} failed: ${await made.text()}`,
			).toBeTruthy()
		}
		reader = await contextFor(READER, PASS)
		colleague = await contextFor(COLLEAGUE, PASS)
		// A new user gets the first-open support note over the page; this reader has seen it.
		const seen = await reader.put(
			'/index.php/apps/openregister/api/preferences/support-dialog-seen',
			{ data: { value: '1' } },
		)
		expect(
			seen.ok(),
			`marking the support note seen failed: ${await seen.text()}`,
		).toBeTruthy()

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Follow ${RUN}`,
				slug: `follow-${RUN}`,
				properties: { titel: { type: 'string' } },
				authorization: { read: [GROUP], update: [GROUP] },
			},
		})
		expect(
			schema.ok(),
			`schema create failed: ${await schema.text()}`,
		).toBeTruthy()
		schemaId = (await schema.json()).id

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Follow ${RUN}`,
				slug: `follow-reg-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(
			register.ok(),
			`register create failed: ${await register.text()}`,
		).toBeTruthy()
		registerId = (await register.json()).id

		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Aanvraag' },
		})
		expect(
			object.ok(),
			`object create failed: ${await object.text()}`,
		).toBeTruthy()
		const created = await object.json()
		objectId = String(created['@self']?.id ?? created.id)
	})

	test.afterAll(async () => {
		if (objectId !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (registerId !== 0) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== 0) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		for (const user of [READER, COLLEAGUE]) {
			await admin.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
		}
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`)
		await Promise.all(
			[admin, reader, colleague].filter(Boolean).map((c) => c.dispose()),
		)
	})

	test('following from the record page puts it under Following', async ({
		page,
	}) => {
		expect(await idsUnder('_watching')).not.toContain(objectId)

		await openRecord(page)
		const followed = page.waitForResponse(
			(response) =>
				response.request().method() === 'PUT'
				&& /\/watch$/.test(new URL(response.url()).pathname),
		)
		await page.getByTestId('cn-follow-toggle-button').click()
		expect((await followed).status(), 'following failed').toBeLessThan(300)

		expect(await idsUnder('_watching')).toContain(objectId)
	})

	test("the records table draws a follow toggle per row beside the schema's own columns", async ({
		page,
	}) => {
		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
			{ waitUntil: 'domcontentloaded' },
		)
		const row = page.locator('tbody tr').filter({ hasText: 'Aanvraag' })
		await expect(
			row,
			"the schema's own column still shows the record",
		).toHaveCount(1, { timeout: 60_000 })
		await expect(
			row.getByTestId('cn-follow-toggle-button'),
			'the followed record reads as followed',
		).toHaveAttribute('aria-pressed', 'true')
	})

	test('switching its notifications off keeps it under Following', async () => {
		const quiet = await reader.put(
			`${API}/objects/${registerId}/${schemaId}/${objectId}/watch`,
			{ data: { notify: false } },
		)
		expect(
			quiet.status(),
			`switching notifications off failed: ${await quiet.text()}`,
		).toBeLessThan(300)

		const read = await reader.get(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
		)
		const self = (await read.json())['@self']
		expect(self.watching).toBe(true)
		expect(self.watchNotify).toBe(false)
		expect(await idsUnder('_watching')).toContain(objectId)
	})

	test("a colleague's change makes it unread, and opening it clears that", async ({
		page,
	}) => {
		const changed = await colleague.put(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			{ data: { titel: 'Aanvraag, aangevuld' } },
		)
		expect(
			changed.ok(),
			`the colleague's change failed: ${await changed.text()}`,
		).toBeTruthy()

		expect(await idsUnder('_unread')).toContain(objectId)

		await openRecord(page)
		expect(await idsUnder('_unread')).not.toContain(objectId)
	})

	test('Mark as unread brings it back', async ({ page }) => {
		await openRecord(page)

		await page
			.locator('.detailContainer .head')
			.getByRole('button', { name: /Actions|Acties/ })
			.first()
			.click()
		const unread = page.waitForResponse(
			(response) =>
				response.request().method() === 'DELETE'
				&& /\/read-state$/.test(new URL(response.url()).pathname),
		)
		await page
			.getByRole('menuitem', { name: /Mark as unread|Markeren als ongelezen/ })
			.click()
		expect((await unread).status(), 'marking unread failed').toBeLessThan(300)

		expect(await idsUnder('_unread')).toContain(objectId)
	})
})
