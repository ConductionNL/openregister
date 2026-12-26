/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task put on a record from its Tasks tab reaches the assignee, and only the
 * assignee can complete it (record-tasks-tab task 2.2).
 *
 * The requester creates the record and, on its Tasks tab, a task for another
 * user with a deadline. The task shows on the tab and in the assignee's
 * /flow-tasks inbox; the requester's row offers no Complete (the row's `can`
 * does not list it), the assignee's does, and completing it moves the task
 * out of the open list for both of them.
 *
 * Both users are driven by their own credentials, never as admin: an
 * administrator may do every verb, so a tab driven as admin would show a
 * Complete button nobody had to be given. Admin only builds and removes the
 * fixture.
 *
 * @e2e openspec/specs/flow-tasks/spec.md#requirement-a-records-page-lists-and-creates-the-flow-tasks-anchored-on-it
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
const REQUESTER = `e2e-rt-req-${RUN}`
const ASSIGNEE = `e2e-rt-asg-${RUN}`
const PASS = `E2e-Tasks-${RUN}-Pass-9`
const TITLE = `Check the case ${RUN}`
const API = '/index.php/apps/openregister/api'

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

/** Close any first-visit modal that would swallow clicks. */
async function dismissBlockingModals(page: Page): Promise<void> {
	const mask = page.locator('.modal-mask:visible')
	for (let attempt = 0; attempt < 3 && (await mask.count()) > 0; attempt++) {
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** Open the record and its Tasks tab, and return the tab's panel. */
async function openTasksTab(page: Page, path: string) {
	await page.goto(path, { waitUntil: 'domcontentloaded' })
	await dismissBlockingModals(page)
	const tab = page.getByRole('tab', { name: /^Tasks/ })
	await expect(tab, 'the record has a Tasks tab').toBeVisible({ timeout: 30_000 })
	await tab.click()
	const panel = page.getByTestId('cn-flow-tasks-panel')
	await expect(panel).toBeVisible()

	return panel
}

test.describe.configure({ mode: 'serial' })

test.describe('record-tasks-tab', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let requester: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectUuid = ''
	let recordPath = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		for (const user of [REQUESTER, ASSIGNEE]) {
			const created = await admin.post('/ocs/v1.php/cloud/users?format=json', {
				form: { userid: user, password: PASS },
			})
			expect(
				created.ok(),
				`user ${user}: ${await created.text()}`,
			).toBeTruthy()
		}

		const register = await admin.post(`${API}/registers`, {
			data: { slug: `e2e-rt-${RUN}`, title: `e2e record tasks ${RUN}` },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: `e2e-rt-zaak-${RUN}`,
				title: `e2e record tasks zaak ${RUN}`,
				properties: { titel: { type: 'string' } },
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
					delete: ['authenticated'],
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				slug: `e2e-rt-${RUN}`,
				title: `e2e record tasks ${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(linked.ok(), await linked.text()).toBeTruthy()

		requester = await contextFor(REQUESTER, PASS)
		const record = await requester.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{ data: { titel: 'zaak' } },
		)
		expect(record.ok(), await record.text()).toBeTruthy()
		const body = await record.json()
		objectUuid = String(body['@self']?.id ?? body.id)
		recordPath = `/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectUuid}`
	})

	test.afterAll(async () => {
		if (objectUuid !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const user of [REQUESTER, ASSIGNEE]) {
			await admin.delete(`/ocs/v1.php/cloud/users/${user}?format=json`)
		}
	})

	// @e2e flow-tasks::a-caseworker-hands-a-callback-to-a-colleague
	test('the requester puts a task with a deadline on the record for another user', async ({
		browser,
	}) => {
		const page = await pageFor(browser, REQUESTER)
		const panel = await openTasksTab(page, recordPath)

		await expect(panel.getByTestId('cn-flow-tasks-empty')).toBeVisible()

		await panel.getByTestId('cn-flow-tasks-title').fill(TITLE)
		await panel.locator('input[type="date"]').fill('2026-12-15')

		const assignee = panel.getByTestId('cn-flow-tasks-assignee')
		await assignee.getByRole('combobox').fill(ASSIGNEE)
		const option = page.locator('.vs__dropdown-option', { hasText: ASSIGNEE })
		await expect(option, 'the user search offers the assignee').toBeVisible({
			timeout: 15_000,
		})
		await option.click()

		await panel.getByTestId('cn-flow-tasks-add').click()
		await expect(panel.getByTestId('cn-flow-tasks-form-error')).toHaveCount(0)

		const row = panel
			.getByTestId('cn-flow-tasks-open')
			.locator('li', { hasText: TITLE })
		await expect(row, 'the new task is on the tab').toBeVisible({
			timeout: 15_000,
		})
		await expect(
			row.getByTestId('cn-flow-tasks-due'),
			'the deadline is shown',
		).toBeVisible()
		await expect(row, 'the row names the assignee').toContainText(ASSIGNEE)

		// The requester is not the assignee: the row offers no Complete.
		await expect(row.getByTestId('cn-flow-tasks-verb-complete')).toHaveCount(0)

		// The API agrees: the task is the assignee's, with the deadline set.
		const listed = await requester.get(
			`${API}/flow-tasks?objectUuid=${objectUuid}&scope=all`,
		)
		expect(listed.status()).toBe(200)
		const task = ((await listed.json()).results ?? []).find(
			(t: { title?: string }) => t.title === TITLE,
		)
		expect(task, 'the task is stored on the record').toBeTruthy()
		expect(task.assignee).toBe(ASSIGNEE)
		expect(String(task.dueAt)).toContain('2026-12-15')
		expect(task.can ?? []).not.toContain('complete')

		await page.context().close()
	})

	// @e2e flow-tasks::a-caseworker-hands-a-callback-to-a-colleague
	test('the assignee finds it in their inbox and completes it on the record', async ({
		browser,
	}) => {
		const page = await pageFor(browser, ASSIGNEE)

		await page.goto('/index.php/apps/openregister/flow-tasks', {
			waitUntil: 'domcontentloaded',
		})
		await dismissBlockingModals(page)
		// The inbox row, not the (hidden) notification that also names the task.
		const inboxRow = page
			.locator('main')
			.getByRole('row', { name: new RegExp(TITLE) })
		await expect(inboxRow, "the task is in the assignee's inbox").toBeVisible({
			timeout: 30_000,
		})
		await expect(inboxRow).toContainText(ASSIGNEE)

		const panel = await openTasksTab(page, recordPath)
		const row = panel
			.getByTestId('cn-flow-tasks-open')
			.locator('li', { hasText: TITLE })
		await expect(row).toBeVisible({ timeout: 15_000 })

		const complete = row.getByTestId('cn-flow-tasks-verb-complete')
		await expect(complete, 'the assignee may complete it').toBeVisible()
		await complete.click()

		await expect(
			panel
				.getByTestId('cn-flow-tasks-open')
				.locator('li', { hasText: TITLE }),
		).toHaveCount(0, { timeout: 15_000 })
		await expect(panel.getByTestId('cn-flow-tasks-done-toggle')).toContainText(
			'Done (1)',
		)

		await page.context().close()
	})

	test('after completion the requester sees it done and still no Complete', async ({
		browser,
	}) => {
		const page = await pageFor(browser, REQUESTER)
		const panel = await openTasksTab(page, recordPath)

		await expect(
			panel
				.getByTestId('cn-flow-tasks-open')
				.locator('li', { hasText: TITLE }),
		).toHaveCount(0)
		await expect(panel.getByTestId('cn-flow-tasks-done-toggle')).toContainText(
			'Done (1)',
		)
		await expect(panel.getByTestId('cn-flow-tasks-verb-complete')).toHaveCount(0)

		const listed = await requester.get(
			`${API}/flow-tasks?objectUuid=${objectUuid}&scope=all`,
		)
		const task = ((await listed.json()).results ?? []).find(
			(t: { title?: string }) => t.title === TITLE,
		)
		expect(task.isTerminal).toBe(true)
		expect(task.completedBy).toBe(ASSIGNEE)
		expect(task.can).toEqual([])

		await page.context().close()
	})
})
