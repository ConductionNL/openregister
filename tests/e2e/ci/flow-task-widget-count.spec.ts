import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE TASKS WIDGET COUNTS THE WORK, NOT THE PAGE (flow-task-projections,
 * "The inbox surfaces read the inbox, and count from its total").
 *
 * Ilse, a fresh user, has 20 open tasks. The OpenRegister dashboard's Tasks
 * widget asks the inbox for a page of 6 (dashboardWidgets.js, limit 6): it
 * draws 6 rows, its count line reads 20 open tasks and the remainder line
 * says +14 more. A count taken from the rows it holds would read 6.
 * Completing one task from the API and reloading moves the count to 19 with
 * the page still full: the number follows the server total.
 *
 * @e2e flow-task-projections::a-badge-counts-the-work-not-the-page
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user and tasks over the OCS
 * and OpenRegister APIs, cancels the tasks and removes the user.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const PASS = `Werkvoorraad-${RUN}-e2e!`

const ILSE = `ilse${RUN}`
const OPEN_TASKS = 20
const PAGE = 6

let admin: APIRequestContext
const tasks: string[] = []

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

/**
 * Open the OpenRegister dashboard and hand back its Tasks widget.
 *
 * @param page The page.
 * @return The widget locator.
 */
async function tasksWidget(page: Page) {
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
	for (const dialog of await page.getByRole('dialog').all()) {
		await dialog.getByRole('button', { name: 'Close' }).first().click()
	}
	const widget = page.locator('.cn-tasks-widget')
	await expect(widget).toBeVisible({ timeout: 30_000 })
	await expect(widget.locator('.cn-tasks-widget__row').first()).toBeVisible({
		timeout: 30_000,
	})
	return widget
}

test.describe('the dashboard tasks widget', () => {
	// A new user's first sign-in sets up their files, which takes a while.
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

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
			data: { userid: ILSE, password: PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
		for (let i = 1; i <= OPEN_TASKS; i++) {
			const created = await admin.post(`${API}/flow-tasks`, {
				data: {
					title: `Aanvraag ${i} beoordelen ${RUN}`,
					state: 'active',
					performerType: 'user',
					assignee: ILSE,
					requester: ADMIN,
					priority: 'normal',
				},
			})
			expect(created.status(), await created.text()).toBe(201)
			tasks.push(String((await created.json()).uuid))
		}
	})

	test.afterAll(async () => {
		for (const uuid of tasks) {
			await admin
				.post(`${API}/flow-tasks/${uuid}/cancel`, {
					data: { reason: `e2e ${RUN} cleanup` },
				})
				.catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${ILSE}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	test('the widget draws a page of rows and counts every open task', async ({
		browser,
	}) => {
		const ilse = await signedIn(browser, ILSE)
		const widget = await tasksWidget(ilse)

		await expect(widget.locator('.cn-tasks-widget__row')).toHaveCount(PAGE)
		await expect(widget.locator('.cn-tasks-widget__count')).toHaveText(
			`${OPEN_TASKS} open tasks`,
		)
		await expect(widget.locator('.cn-tasks-widget__more')).toHaveText(
			`+${OPEN_TASKS - PAGE} more`,
		)

		// One task less on the server: the count follows the total, the page stays full.
		const cancelled = await admin.post(`${API}/flow-tasks/${tasks[0]}/cancel`, {
			data: { reason: `e2e ${RUN}` },
		})
		expect(cancelled.status(), await cancelled.text()).toBeLessThan(300)
		await ilse.reload({ waitUntil: 'domcontentloaded' })
		const after = await tasksWidget(ilse)
		await expect(after.locator('.cn-tasks-widget__count')).toHaveText(
			`${OPEN_TASKS - 1} open tasks`,
		)
		await expect(after.locator('.cn-tasks-widget__row')).toHaveCount(PAGE)
		await expect(after.locator('.cn-tasks-widget__more')).toHaveText(
			`+${OPEN_TASKS - 1 - PAGE} more`,
		)
		await ilse.context().close()
	})
})
