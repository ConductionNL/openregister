import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A WATCHER READS THE TASK AND IS OFFERED NOTHING (flow-task-projections,
 * "The task surfaces speak the task vocabulary").
 *
 * A task assigned to Sanne with Willem as a watcher. Willem opens the task's
 * own page (/apps/openregister/flow-tasks/{uuid}): the title, the state and
 * the assignee are there, and there is no Claim, no Complete and no comment
 * field. Sanne, on the same page, is offered Complete: the control that shows
 * the buttons do render for someone who may act, so their absence for
 * Willem is the verb check and not an empty page. The task is unchanged
 * afterwards.
 *
 * @e2e flow-task-projections::a-verb-the-user-cannot-perform-is-not-offered
 *
 * HERMETIC BY CONSTRUCTION. It creates its own users and task over the OCS
 * and OpenRegister APIs, cancels the task and removes the users.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const PASS = `Meekijker-${RUN}-e2e!`

const SANNE = `sanne${RUN}`
const WILLEM = `willem${RUN}`
const TITLE = `Vergunning controleren ${RUN}`

let admin: APIRequestContext
let taskUuid = ''

/**
 * A browser page signed in as one of the spec's users.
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

/**
 * Open the task page and close the first-visit dialogs that sit over it.
 *
 * @param page The page.
 */
async function openTask(page: Page): Promise<void> {
	await page.goto(`${APP}/flow-tasks/${taskUuid}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByTestId('task-title')).toContainText(TITLE, {
		timeout: 30_000,
	})
	for (const dialog of await page.getByRole('dialog').all()) {
		await dialog.getByRole('button', { name: 'Close' }).first().click()
	}
}

test.describe('a watcher on the task page', () => {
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
		for (const user of [SANNE, WILLEM]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		const created = await admin.post(`${API}/flow-tasks`, {
			data: {
				title: TITLE,
				state: 'active',
				performerType: 'user',
				assignee: SANNE,
				requester: ADMIN,
				watchers: [WILLEM],
				priority: 'normal',
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const task = await created.json()
		taskUuid = String(task.uuid)
		expect(task.watchers).toEqual([WILLEM])
	})

	test.afterAll(async () => {
		if (taskUuid !== '') {
			await admin
				.post(`${API}/flow-tasks/${taskUuid}/cancel`, {
					data: { reason: `e2e ${RUN} cleanup` },
				})
				.catch(() => undefined)
		}
		for (const user of [SANNE, WILLEM]) {
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	test('the assignee is offered Complete on the task page', async ({
		browser,
	}) => {
		const sanne = await signedIn(browser, SANNE)
		await openTask(sanne)
		await expect(sanne.getByTestId('task-complete').first()).toBeVisible()
		await expect(sanne.getByTestId('task-comment')).toBeVisible()
		await sanne.context().close()
	})

	test('a watcher reads the task and is offered no lifecycle verb', async ({
		browser,
	}) => {
		const willem = await signedIn(browser, WILLEM)
		await openTask(willem)

		// Readable: the facts of the task are on the page.
		await expect(willem.getByTestId('task-state')).not.toHaveText('')
		await expect(willem.getByRole('row', { name: /Assignee/ })).toContainText(
			SANNE,
		)
		await expect(willem.getByText('No such task')).toHaveCount(0)

		// Offered nothing: no claim, no complete, no comment to complete with.
		await expect(willem.getByTestId('task-claim')).toHaveCount(0)
		await expect(willem.getByTestId('task-complete')).toHaveCount(0)
		await expect(willem.getByTestId('task-comment')).toHaveCount(0)
		await expect(
			willem.getByRole('button', { name: /^(Claim|Complete|Approve|Reject)/ }),
		).toHaveCount(0)
		await willem.context().close()

		// And the task is as it was.
		const after = await (await admin.get(`${API}/flow-tasks/${taskUuid}`)).json()
		expect(after.assignee).toBe(SANNE)
		expect(after.state).not.toBe('completed')
	})
})
