import type { APIRequestContext, Browser, BrowserContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO ELSE HAS THIS OBJECT OPEN — object-presence 3.1.
 *
 * Two browser contexts, two people, one object. Each beats `PUT .../presence`
 * as `useObjectPresence` does every `beatSeconds`; each beat answers the OTHER
 * readers. One leaves (`DELETE`, what the composable sends on unmount) and
 * drops off the other's list at once, without waiting for the window.
 *
 * The avatars that draw this list are nextcloud-vue's CnPresenceAvatars and
 * are tested there; this spec pins the server half the two browsers share.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OTHER = 'e2e-other'
const OTHER_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

test.describe.configure({ mode: 'serial' })

/**
 * A browser context signed in as one account, as a second tab would be.
 *
 * @param browser The browser.
 * @param user The user id.
 * @param password The password.
 */
async function personIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<BrowserContext> {
	return browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		// Sent on every request: Nextcloud's API answers 401 without a challenge,
		// so `httpCredentials` would never be offered.
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/**
 * The user ids an answer lists as present.
 *
 * @param body The presence answer.
 */
function users(body: { present?: Array<{ user: string }> }): string[] {
	return (body.present ?? []).map((entry) => entry.user)
}

test.describe('two people on one object', () => {
	let admin: APIRequestContext
	let first: BrowserContext
	let second: BrowserContext
	let path: string

	test.beforeAll(async ({ browser }) => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e presence register ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		const registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e presence schema ${RUN}`,
				description: 'e2e',
				properties: {
					title: { type: 'string', title: 'Title', maxLength: 255 },
				},
				// Both people may read it, so presence is theirs to see.
				authorization: {
					read: ['authenticated'],
					create: ['admin'],
					update: ['admin'],
					delete: ['admin'],
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		const schemaId = String((await sch.json()).id)

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Aanvraag ${RUN}` },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const body = await obj.json()
		path = `${API}/objects/${registerId}/${schemaId}/${String(body['@self']?.id ?? body.id)}/presence`

		first = await personIn(browser, ADMIN, ADMIN_PASS)
		second = await personIn(browser, OTHER, OTHER_PASS)
	})

	test.afterAll(async () => {
		await first?.close()
		await second?.close()
		await admin?.dispose()
	})

	test('each sees the other, never themselves', async () => {
		const arrived = await first.request.put(path)
		expect(
			arrived.ok(),
			`first beat failed: ${await arrived.text()}`,
		).toBeTruthy()
		expect(
			(await arrived.json()).beatSeconds,
			'the server names its beat pace',
		).toBeGreaterThan(0)

		const second1 = await second.request.put(path)
		expect(
			second1.ok(),
			`second beat failed: ${await second1.text()}`,
		).toBeTruthy()
		expect(users(await second1.json())).toEqual([ADMIN])

		const first2 = await first.request.put(path)
		expect(users(await first2.json())).toEqual([OTHER])
	})

	test('one closes the object and disappears for the other', async () => {
		const left = await second.request.delete(path)
		expect(left.ok(), `departure failed: ${await left.text()}`).toBeTruthy()

		const list = await first.request.get(path)
		expect(list.ok()).toBeTruthy()
		expect(users(await list.json())).toEqual([])

		await first.request.delete(path)
	})
})
