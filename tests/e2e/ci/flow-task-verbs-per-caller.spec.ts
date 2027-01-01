/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each task row says which verbs the caller may run (flow-tasks, "Each task row
 * says which verbs the caller may run on it"): on an open task assigned to one
 * person and requested by another, the assignee's task page offers the answer
 * and the requester's does not, and the row's `can` names the verbs per caller.
 *
 * Both people are driven with their own credentials, never as admin: an
 * administrator is offered everything, so the page driven as admin would prove nothing.
 *
 * @e2e flow-tasks::the-assignee-may-complete
 * @e2e flow-tasks::the-requester-may-cancel-and-reassign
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
const ASSIGNEE = `e2e-can-jan-${RUN}`
const REQUESTER = `e2e-can-ann-${RUN}`
const PASS = `E2e-Can-${RUN}-Pass-9`
const TITLE = `Review the permit ${RUN}`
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

test.describe('flow-task-verbs-per-caller', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectUuid = ''
	let taskUuid = ''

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
			data: { slug: `e2e-can-${RUN}`, title: `e2e verbs ${RUN}` },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: `e2e-can-zaak-${RUN}`,
				title: `e2e verbs zaak ${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				slug: `e2e-can-${RUN}`,
				title: `e2e verbs ${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(linked.ok(), await linked.text()).toBeTruthy()

		const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'zaak' },
		})
		expect(record.ok(), await record.text()).toBeTruthy()
		const body = await record.json()
		objectUuid = String(body['@self']?.id ?? body.id)

		const made = await admin.post(`${API}/flow-tasks`, {
			data: {
				objectUuid,
				registerId,
				schemaId,
				title: TITLE,
				assignee: ASSIGNEE,
				requester: REQUESTER,
			},
		})
		expect(made.status(), await made.text()).toBe(201)
		taskUuid = String((await made.json()).uuid)
	})

	test.afterAll(async () => {
		if (taskUuid !== '') {
			await admin
				.post(`${API}/flow-tasks/${taskUuid}/cancel`, {
					data: { reason: 'e2e teardown' },
				})
				.catch(() => undefined)
		}
		if (objectUuid !== '') {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${objectUuid}`)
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

	/** Open the task page as one person and wait for the task to render. */
	async function openTask(browser: Browser, user: string): Promise<Page> {
		const page = await pageFor(browser, user)
		await page.goto(`${APP}/flow-tasks/${taskUuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('task-title')).toContainText(TITLE, {
			timeout: 60_000,
		})
		return page
	}

	// @e2e flow-tasks::the-assignee-may-complete
	test("the assignee's task page offers the answer and the row lists complete, unclaim and delegate but not cancel or reassign", async ({
		browser,
	}) => {
		const page = await openTask(browser, ASSIGNEE)
		await expect(page.getByTestId('task-complete').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByTestId('task-claim')).toHaveCount(0)
		await page.context().close()

		const own = await contextFor(ASSIGNEE, PASS)
		const rows = (
			await (
				await own.get(`${API}/flow-tasks?objectUuid=${objectUuid}`)
			).json()
		).results
		expect(rows).toHaveLength(1)
		expect(rows[0].can).toEqual(
			expect.arrayContaining(['complete', 'unclaim', 'delegate']),
		)
		expect(rows[0].can).not.toContain('cancel')
		expect(rows[0].can).not.toContain('reassign')
		await own.dispose()
	})

	// @e2e flow-tasks::the-requester-may-cancel-and-reassign
	test('the requester is offered no answer on the page and the row lists cancel, reassign and assign but not complete', async ({
		browser,
	}) => {
		const page = await openTask(browser, REQUESTER)
		await expect(page.getByTestId('task-state')).toBeVisible()
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
		await expect(page.getByTestId('task-claim')).toHaveCount(0)
		await page.context().close()

		const own = await contextFor(REQUESTER, PASS)
		// The requester's inbox lists only their own work; the task read carries the same `can`.
		const row = await (await own.get(`${API}/flow-tasks/${taskUuid}`)).json()
		expect(row.can).toEqual(
			expect.arrayContaining(['cancel', 'reassign', 'assign']),
		)
		expect(row.can).not.toContain('complete')
		await own.dispose()
	})
})
