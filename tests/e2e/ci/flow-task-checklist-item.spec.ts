/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A checklist item is addressable (flow-tasks): on a task with a three-item
 * checklist the assignee ticks one item on the task page; only that item stays
 * ticked after a reload, the other two do not, and the audit trail on the page
 * records the change.
 *
 * The assignee is driven with their own credentials, never as admin.
 *
 * @e2e flow-tasks::a-checklist-item-is-addressable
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
const ITEMS = [
	{ id: 'plans', label: `Check the plans ${RUN}`, checked: false },
	{ id: 'fee', label: `Check the fee ${RUN}`, checked: false },
	{ id: 'neighbours', label: `Ask the neighbours ${RUN}`, checked: false },
]
const TITLE = `Check the application ${RUN}`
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

test.describe('flow-task-checklist-item', () => {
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

		const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'zaak' },
		})
		expect(record.ok(), await record.text()).toBeTruthy()
		const body = await record.json()
		const objectUuid = String(body['@self']?.id ?? body.id)
		objectUuids.push(objectUuid)
		const made = await admin.post(`${API}/flow-tasks`, {
			data: {
				objectUuid,
				registerId,
				schemaId,
				title: TITLE,
				assignee: ASSIGNEE,
				requester: REQUESTER,
				checklist: ITEMS,
			},
		})
		expect(made.status(), await made.text()).toBe(201)
		taskUuids.push(String((await made.json()).uuid))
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

	// @e2e flow-tasks::a-checklist-item-is-addressable
	test('ticking one item changes only that item and the change is in the audit trail', async ({
		browser,
	}) => {
		const page = await pageFor(browser, ASSIGNEE)
		await page.goto(`${APP}/flow-tasks/${taskUuids[0]}`, {
			waitUntil: 'domcontentloaded',
		})
		const items = page.getByTestId('task-checklist-item')
		await expect(items).toHaveCount(3, { timeout: 60_000 })
		const labels: Record<string, string> = Object.fromEntries(
			ITEMS.map((item) => [item.id, item.label]),
		)
		const box = (id: string) => page.getByRole('checkbox', { name: labels[id] })
		for (const { id } of ITEMS) {
			await expect(box(id), `${id} starts unticked`).not.toBeChecked()
		}

		await page.getByText(labels.fee, { exact: true }).click()
		await expect(box('fee')).toBeChecked({ timeout: 30_000 })

		// Reload: the server kept the change, and only that item's.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(items).toHaveCount(3, { timeout: 60_000 })
		await expect(box('fee'), 'the ticked item stays ticked').toBeChecked()
		await expect(box('plans'), 'the others are untouched').not.toBeChecked()
		await expect(box('neighbours'), 'the others are untouched').not.toBeChecked()

		// The change is in the audit trail the page shows.
		await expect(
			page
				.getByTestId('task-audit')
				.locator('tbody tr[data-action="checklist"]'),
			'one checklist entry in the audit',
		).toHaveCount(1, { timeout: 30_000 })
		await page.context().close()
	})
})
