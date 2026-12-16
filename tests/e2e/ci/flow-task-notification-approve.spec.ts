import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * APPROVING FROM THE NOTIFICATION COMPLETES THE TASK (flow-task-projections,
 * "A binary decision is decidable from the notification").
 *
 * A task is assigned to Noor. Her Nextcloud notification ("Aan jou
 * toegewezen" / assigned to you) carries the decision as actions. She opens
 * the bell in the header and presses Approve, without visiting the task page.
 * The task is then completed with the approving outcome, by Noor, and the
 * task's audit trail names Noor as the actor of the completion.
 *
 * @e2e flow-task-projections::approving-from-the-notification-completes-the-task
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user and task over the OCS and
 * OpenRegister APIs and removes the user (the task ends completed).
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const PASS = `Besluit-${RUN}-e2e!`

const NOOR = `noor${RUN}`
const TITLE = `Subsidieaanvraag beoordelen ${RUN}`

let admin: APIRequestContext
let taskUuid = ''

/**
 * A browser page signed in as the spec's user.
 *
 * @param browser The browser.
 * @param user The uid.
 * @return The page.
 */
async function signedIn(browser: Browser, user: string): Promise<Page> {
	// Its own credentials, stated outright: the suite's config sends the
	// admin's Authorization header from every context unless replaced here.
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	const page = await context.newPage()
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('#user-menu, header [aria-label="Settings menu"]').first(),
	).toBeVisible({ timeout: 60_000 })
	const me = await page.evaluate(
		() =>
			(
				window as unknown as {
					OC?: { getCurrentUser?: () => { uid: string } }
				}
			).OC?.getCurrentUser?.().uid,
	)
	expect(me).toBe(user)
	return page
}

test.describe('a decision from the notification', () => {
	// A new user's first sign-in sets up their files, which takes a while.
	test.describe.configure({ mode: 'serial', timeout: 120_000 })

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: NOOR, password: PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
		const created = await admin.post(`${API}/flow-tasks`, {
			data: {
				title: TITLE,
				state: 'active',
				performerType: 'user',
				assignee: NOOR,
				requester: ADMIN,
				priority: 'normal',
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		taskUuid = String((await created.json()).uuid)
	})

	test.afterAll(async () => {
		if (taskUuid !== '') {
			await admin
				.post(`${API}/flow-tasks/${taskUuid}/cancel`, {
					data: { reason: `e2e ${RUN} cleanup` },
				})
				.catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${NOOR}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	test('the assignee presses Approve in the notification and the task is completed by her', async ({
		browser,
	}) => {
		const noor = await signedIn(browser, NOOR)

		// The bell in the header opens the notification list.
		await noor
			.locator('#notifications button, header [aria-label="Notifications"]')
			.first()
			.click()
		const notification = noor.locator('.notification').filter({ hasText: TITLE })
		await expect(notification).toBeVisible({ timeout: 30_000 })
		const approve = notification.getByRole('button', { name: 'Approve' })
		await expect(approve).toBeVisible()
		await expect(notification.getByText('Reject')).toBeVisible()

		const answered = noor.waitForResponse(
			(response) =>
				response.url().includes(`/flow-tasks/${taskUuid}/complete`)
				&& response.request().method() === 'POST',
		)
		await approve.click()
		expect((await answered).status()).toBe(200)
		// Still on the page she was on: the decision did not navigate.
		expect(noor.url()).toContain('/apps/dashboard')
		await noor.context().close()

		const task = await (await admin.get(`${API}/flow-tasks/${taskUuid}`)).json()
		expect(task.state).toBe('completed')
		expect(task.outcome).toBe('approved')
		expect(task.completedBy).toBe(NOOR)

		const audit = await (
			await admin.get(`${API}/flow-tasks/${taskUuid}/audit`)
		).json()
		const rows: Array<Record<string, unknown>> = Array.isArray(audit)
			? audit
			: (audit.results ?? [])
		const completion = rows.find((row) =>
			String(row.action).startsWith('complet'),
		)
		expect(completion, JSON.stringify(rows)).toBeTruthy()
		expect(JSON.stringify(completion)).toContain(NOOR)
	})
})
