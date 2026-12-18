import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DASHBOARD LIVE UPDATES: a scoped dashboard follows another session's writes.
 *
 * openspec/changes/archive/2026-12-05-dashboard-live-updates task 5.4. One browser session opens
 * the tables view for a register and schema (which scopes the stores), then
 * the dashboard through the app navigation, so the dashboard holds its
 * `or-collection-{register}-{schema}` subscription. A second session, an API
 * client, creates two objects and deletes one. The first session's Objects
 * card follows each change without a reload, and the socket carries the
 * collection hint (slugs and action, never the object).
 *
 * The schema has no read rule, which is the case that pushed nothing before:
 * an open object has no resolved readers, and notify_push refuses a message
 * without a user. Needs notify_push configured on the instance; skips when
 * the capability is absent. Hermetic: creates and removes its own register,
 * schema and objects.
 */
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
let registerSlug = ''
let schemaSlug = ''
let pushConfigured = false
const created: string[] = []

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** The number on the dashboard's Objects card. */
async function objectsCard(page: Page): Promise<number> {
	const text = await page.evaluate(() => {
		const label = [...document.querySelectorAll('#app-content *, main *')].find(
			(element) =>
				element.children.length === 0
				&& element.textContent?.trim() === 'Objects',
		)
		return label?.parentElement?.innerText ?? ''
	})
	const match = text.match(/\d+/)
	return match ? Number(match[0]) : -1
}

/** Create one object through the API, as the second session. */
async function createObject(titel: string): Promise<void> {
	const response = await api.post(`${API}/objects/${registerSlug}/${schemaSlug}`, {
		data: { titel },
	})
	expect(response.ok(), `object create: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	created.push(body.id ?? body['@self']?.id)
}

test.describe.configure({ mode: 'serial' })

test.describe('a scoped dashboard follows another session live', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const capabilities = await api.get(
			'/ocs/v2.php/cloud/capabilities?format=json',
		)
		pushConfigured =
			capabilities.ok()
			&& Boolean(
				(await capabilities.json())?.ocs?.data?.capabilities?.notify_push
					?.endpoints?.websocket,
			)
		if (!pushConfigured) {
			return
		}

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Melding ${RUN}`,
				slug: `melding-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Live ${RUN}`,
				slug: `live-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		await createObject('Lantaarnpaal kapot')
	})

	test.afterAll(async () => {
		for (const uuid of created) {
			await api
				.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`)
				.catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	test('the Objects card follows a create and a delete without a reload', async ({
		page,
	}) => {
		test.skip(!pushConfigured, 'notify_push is not configured on this instance')

		const hints: string[] = []
		page.on('websocket', (socket) =>
			socket.on('framereceived', (frame) => {
				if (
					String(frame.payload).startsWith(
						`or-collection-${registerSlug}-${schemaSlug}`,
					)
				) {
					hints.push(String(frame.payload))
				}
			}),
		)

		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
			{ waitUntil: 'domcontentloaded' },
		)
		await clearDialogs(page)
		// The tables view has scoped the stores once it lists the register's object.
		await expect(
			page.getByText('Lantaarnpaal kapot').first(),
			'the scoped tables view',
		).toBeVisible({ timeout: 30_000 })
		await clearDialogs(page)
		await page
			.locator('#app-navigation a, .app-navigation a')
			.filter({ hasText: /^\s*Dashboard\s*$/ })
			.first()
			.click()
		await expect
			.poll(() => objectsCard(page), {
				timeout: 30_000,
				message: 'the scoped Objects card',
			})
			.toBe(1)
		await clearDialogs(page)
		const loads = await page.evaluate(
			() => performance.getEntriesByType('navigation').length,
		)

		await createObject('Stoeptegel los')
		await createObject('Afval naast container')
		await expect
			.poll(() => objectsCard(page), {
				timeout: 15_000,
				message: 'after two creates elsewhere',
			})
			.toBe(3)

		const removed = created.pop() as string
		expect(
			(
				await api.delete(
					`${API}/objects/${registerSlug}/${schemaSlug}/${removed}`,
				)
			).ok(),
		).toBeTruthy()
		await expect
			.poll(() => objectsCard(page), {
				timeout: 15_000,
				message: 'after a delete elsewhere',
			})
			.toBe(2)

		expect(
			await page.evaluate(
				() => performance.getEntriesByType('navigation').length,
			),
			'no reload',
		).toBe(loads)
		expect(
			hints.some((hint) => hint.includes('"action":"create"')),
			'a create hint arrived',
		).toBeTruthy()
		expect(
			hints.some((hint) => hint.includes('"action":"delete"')),
			'a delete hint arrived',
		).toBeTruthy()
		expect(
			hints.every((hint) => !hint.includes('"uuid"')),
			'the hint names no object',
		).toBeTruthy()
	})
})
