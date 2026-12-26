/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FAILED FOLLOW, AND A QUIET SCHEMA — the record page's Follow toggle
 * (openspec/specs/object-interactions, requirement "A record page offers
 * Follow").
 *
 * A watch route that answers with an error leaves the toggle on "Follow" and
 * shows the server's message. A schema without a notification rule says on
 * the toggle that following sends no change notifications.
 *
 * @e2e object-interactions::a-failed-follow-does-not-pretend
 * @e2e object-interactions::following-a-record-whose-schema-notifies-nobody-says-so
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own group, user, register,
 * schema and object, and afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

const RUN = Date.now().toString(36) + Math.random().toString(36).slice(2, 6)
const GROUP = `or-follow-q-${RUN}`
const READER = `or-follow-qreader-${RUN}`
const PASS = `Fw!${RUN}-Zq9-${Math.random().toString(36).slice(2)}`

let admin: APIRequestContext
let reader: APIRequestContext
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

test.describe.serial('a failed follow and a schema that notifies nobody', () => {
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
		for (const user of [READER]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS, groups: [GROUP] },
			})
			expect(
				made.ok(),
				`creating ${user} failed: ${await made.text()}`,
			).toBeTruthy()
		}
		reader = await contextFor(READER, PASS)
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
				title: `FollowQ ${RUN}`,
				slug: `followq-${RUN}`,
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
				title: `FollowQ ${RUN}`,
				slug: `followq-reg-${RUN}`,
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
		for (const user of [READER]) {
			await admin.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
		}
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`)
		await Promise.all([admin, reader].filter(Boolean).map((c) => c.dispose()))
	})

	test('the toggle of a record whose schema notifies nobody says following sends no change notifications', async ({
		page,
	}) => {
		// @e2e object-interactions::following-a-record-whose-schema-notifies-nobody-says-so
		await openRecord(page)
		await expect(page.getByTestId('cn-follow-toggle-button')).toHaveAttribute(
			'title',
			/sends no change notifications/,
		)
	})
	test('a failed follow returns the toggle to not following and shows the server message', async ({
		page,
	}) => {
		// @e2e object-interactions::a-failed-follow-does-not-pretend
		await openRecord(page)
		await page.route(/\/watch$/, (route) =>
			route.request().method() === 'PUT'
				? route.fulfill({
						status: 500,
						contentType: 'application/json',
						body: JSON.stringify({ message: 'Watch store unavailable' }),
					})
				: route.continue(),
		)

		const toggle = page.getByTestId('cn-follow-toggle-button')
		await expect(toggle).toHaveAttribute('aria-pressed', 'false')
		await toggle.click()

		await expect(page.getByText('Watch store unavailable')).toBeVisible()
		await expect(toggle).toHaveAttribute('aria-pressed', 'false')
		const read = await reader.get(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
		)
		expect(
			(await read.json())['@self'].watching,
			'nothing was stored',
		).toBeFalsy()
	})
})
