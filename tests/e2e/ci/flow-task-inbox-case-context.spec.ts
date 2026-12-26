/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One request lists my work with case context (flow-tasks): a user assigned four
 * tasks anchored to four different records opens the task inbox and finds four
 * rows, each naming the case (its subject's display title) it belongs to.
 *
 * The assignee is driven with their own credentials, never as admin.
 *
 * @e2e flow-tasks::one-request-lists-my-work-with-case-context
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A unique suffix so a re-run against the same instance never collides. */
const RUN = randomBytes(4).toString('hex')
const ASSIGNEE = `e2e-ctx-jan-${RUN}`
const REQUESTER = `e2e-ctx-ann-${RUN}`
const PASS = `E2e-Ctx-${RUN}-Pass-9`
const CASES = [
	`Bouwvergunning ${RUN}`,
	`Kapvergunning ${RUN}`,
	`Evenement ${RUN}`,
	`Subsidie ${RUN}`,
]
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

/** An API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		// Never inherit a configured admin storageState: Nextcloud answers a
		// session cookie before the Basic header, so the request would run as admin.
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** A browser page whose every request, navigations included, is that user's. */
async function pageFor(browser: Browser, user: string): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		viewport: { width: 1600, height: 900 },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})

	// A new user meets the support dialog, the walkthrough and the setup
	// wizard on the first visit; each one's mask swallows every click.
	await seedFirstVisitOverlaysSeen(context, 'openregister')
	await context.addInitScript(() => {
		window.localStorage.setItem('cn-walkthrough-seen:openregister', '999.0.0')
		for (let v = 0; v <= 20; v++) {
			window.localStorage.setItem(
				`cn-setup-wizard-dismissed:openregister:${v}`,
				'1',
			)
		}
	})

	return context.newPage()
}

test.describe.configure({ mode: 'serial' })

test.describe('flow-task-inbox-case-context', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	const objectUuids: string[] = []
	const taskUuids: string[] = []

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		for (const user of [ASSIGNEE, REQUESTER]) {
			const created = await admin.post('/ocs/v1.php/cloud/users?format=json', {
				form: { userid: user, password: PASS },
			})
			expect(
				created.ok(),
				`user ${user}: ${await created.text()}`,
			).toBeTruthy()
		}

		const register = await admin.post(`${API}/registers`, {
			data: { slug: `e2e-ctx-${RUN}`, title: `e2e verbs ${RUN}` },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: `e2e-ctx-zaak-${RUN}`,
				title: `e2e verbs zaak ${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				slug: `e2e-ctx-${RUN}`,
				title: `e2e verbs ${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(linked.ok(), await linked.text()).toBeTruthy()

		for (const n of [1, 2, 3, 4]) {
			const record = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { titel: `${CASES[n - 1]}` } },
			)
			expect(record.ok(), await record.text()).toBeTruthy()
			const body = await record.json()
			const objectUuid = String(body['@self']?.id ?? body.id)
			objectUuids.push(objectUuid)
			const made = await admin.post(`${API}/flow-tasks`, {
				data: {
					objectUuid,
					registerId,
					schemaId,
					title: `Task ${n} ${RUN}`,
					assignee: ASSIGNEE,
					requester: REQUESTER,
				},
			})
			expect(made.status(), await made.text()).toBe(201)
			taskUuids.push(String((await made.json()).uuid))
		}
	})

	test.afterAll(async () => {
		for (const uuid of taskUuids) {
			await admin
				.post(`${API}/flow-tasks/${uuid}/cancel`, {
					data: { reason: 'e2e teardown' },
				})
				.catch(() => undefined)
		}
		for (const uuid of objectUuids) {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
				.catch(() => undefined)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		}
		if (registerId !== '') {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		for (const user of [ASSIGNEE, REQUESTER]) {
			await admin
				.delete(`/ocs/v1.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
	})

	// @e2e flow-tasks::one-request-lists-my-work-with-case-context
	test('the inbox lists the four tasks, each with the title of its own case', async ({
		browser,
	}) => {
		const page = await pageFor(browser, ASSIGNEE)
		await page.goto(`${APP}/flow-tasks`, { waitUntil: 'domcontentloaded' })
		const rows = page.locator('tbody tr').filter({ hasText: RUN })
		await expect(rows).toHaveCount(4, { timeout: 60_000 })
		for (let n = 1; n <= 4; n++) {
			const row = rows.filter({ hasText: `Task ${n} ${RUN}` })
			await expect(row, `task ${n} has one row`).toHaveCount(1)
			await expect(row, `task ${n} names its own case`).toContainText(
				CASES[n - 1],
			)
			for (const other of CASES.filter((_, i) => i !== n - 1)) {
				await expect(
					row,
					`task ${n} does not name another case`,
				).not.toContainText(other)
			}
		}
		await page.context().close()
	})
})
