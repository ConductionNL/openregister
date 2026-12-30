/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task put on a record for a GROUP is a pool, and the record's Tasks tab marks an
 * overdue task (flow-tasks, "A record's page lists and creates the flow tasks
 * anchored on it").
 *
 * A caseworker adds a task for a group on the Tasks tab. The create body carries
 * `candidateGroups` and no `assignee`; the task shows on the tab as a pool with no
 * assignee; a member of the group sees Claim on it (and nothing else). A second task with a deadline in the past shows
 * its due date marked overdue.
 *
 * Every user is driven with their own credentials, never as admin: an
 * administrator may run every verb, so a tab driven as admin would show buttons
 * nobody had to be given. Admin only builds and removes the fixture.
 *
 * @e2e flow-tasks::a-task-for-a-group-is-a-pool
 * @e2e flow-tasks::a-pool-member-may-claim
 * @e2e flow-tasks::an-overdue-task-stands-out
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
const CASEWORKER = `e2e-pool-cw-${RUN}`
const MEMBER = `e2e-pool-mb-${RUN}`
const PASS = `E2e-Pool-${RUN}-Pass-9`
const GROUP = `e2e-backoffice-${RUN}`
const POOL_TITLE = `Pick up the post ${RUN}`
const LATE_TITLE = `Send the reminder ${RUN}`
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

test.describe('record-tasks-pool-and-overdue', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let caseworker: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectUuid = ''
	let recordPath = ''
	let createBody: Record<string, unknown> | null = null

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		for (const user of [CASEWORKER, MEMBER]) {
			const created = await admin.post('/ocs/v1.php/cloud/users?format=json', {
				form: { userid: user, password: PASS },
			})
			expect(
				created.ok(),
				`user ${user}: ${await created.text()}`,
			).toBeTruthy()
		}
		const group = await admin.post('/ocs/v1.php/cloud/groups?format=json', {
			form: { groupid: GROUP },
		})
		expect(group.ok(), `group: ${await group.text()}`).toBeTruthy()
		const joined = await admin.post(
			`/ocs/v1.php/cloud/users/${MEMBER}/groups?format=json`,
			{ form: { groupid: GROUP } },
		)
		expect(joined.ok(), `join: ${await joined.text()}`).toBeTruthy()

		const register = await admin.post(`${API}/registers`, {
			data: { slug: `e2e-pool-${RUN}`, title: `e2e task pool ${RUN}` },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: `e2e-pool-zaak-${RUN}`,
				title: `e2e task pool zaak ${RUN}`,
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
				slug: `e2e-pool-${RUN}`,
				title: `e2e task pool ${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(linked.ok(), await linked.text()).toBeTruthy()

		caseworker = await contextFor(CASEWORKER, PASS)
		const record = await caseworker.post(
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
		for (const user of [CASEWORKER, MEMBER]) {
			await admin.delete(`/ocs/v1.php/cloud/users/${user}?format=json`)
		}
		await admin.delete(`/ocs/v1.php/cloud/groups/${GROUP}?format=json`)
	})

	// @e2e flow-tasks::a-task-for-a-group-is-a-pool
	test('a caseworker adds a task for a group and it shows as a pool with no assignee', async ({
		browser,
	}) => {
		const page = await pageFor(browser, CASEWORKER)
		const panel = await openTasksTab(page, recordPath)

		page.on('request', (req) => {
			if (
				req.method() === 'POST'
				&& /\/api(\/v1)?\/flow-tasks(\?|$)/.test(req.url())
			) {
				createBody = req.postDataJSON()
			}
		})

		await panel.getByTestId('cn-flow-tasks-title').fill(POOL_TITLE)
		const assignee = panel.getByTestId('cn-flow-tasks-assignee')
		await assignee.getByRole('combobox').fill(GROUP)
		const option = page.locator('.vs__dropdown-option', { hasText: GROUP })
		await expect(option, 'the picker offers the group').toBeVisible({
			timeout: 15_000,
		})
		await expect(option, 'the group is marked as a group').toContainText(
			'(group)',
		)
		await option.click()
		await panel.getByTestId('cn-flow-tasks-add').click()
		await expect(panel.getByTestId('cn-flow-tasks-form-error')).toHaveCount(0)

		const row = panel
			.getByTestId('cn-flow-tasks-open')
			.locator('li', { hasText: POOL_TITLE })
		await expect(row, 'the new task is on the tab').toBeVisible({
			timeout: 15_000,
		})
		await expect(row, 'the row names the pool, not a person').toContainText(
			`Pool: ${GROUP}`,
		)
		await expect(row).not.toContainText(CASEWORKER)

		// The create body names the group as a pool: no assignee, the record anchored.
		expect(createBody, 'the tab posted the task').not.toBeNull()
		expect(createBody?.performerType).toBe('group')
		expect(createBody?.candidateGroups).toEqual([GROUP])
		expect(createBody?.assignee ?? null).toBeNull()
		expect(createBody?.objectUuid).toBe(objectUuid)
		expect(String(createBody?.registerId)).toBe(registerId)
		expect(String(createBody?.schemaId)).toBe(schemaId)

		await page.context().close()
	})

	// @e2e flow-tasks::a-pool-member-may-claim
	test('a member of the group is offered Claim on the pool task and nothing else', async ({
		browser,
	}) => {
		const page = await pageFor(browser, MEMBER)
		const panel = await openTasksTab(page, recordPath)

		const row = panel
			.getByTestId('cn-flow-tasks-open')
			.locator('li', { hasText: POOL_TITLE })
		await expect(row, 'the member sees the pool task').toBeVisible({
			timeout: 15_000,
		})
		await expect(
			row.getByTestId('cn-flow-tasks-verb-claim'),
			'the member may claim it',
		).toBeVisible()
		for (const verb of ['complete', 'cancel', 'reassign', 'unclaim']) {
			await expect(
				row.getByTestId(`cn-flow-tasks-verb-${verb}`),
				`${verb} is not offered to a pool member`,
			).toHaveCount(0)
		}

		await page.context().close()
	})

	// @e2e flow-tasks::an-overdue-task-stands-out
	test('a task whose deadline has passed has its due date marked overdue', async ({
		browser,
	}) => {
		const page = await pageFor(browser, CASEWORKER)
		const panel = await openTasksTab(page, recordPath)

		await panel.getByTestId('cn-flow-tasks-title').fill(LATE_TITLE)
		await panel.locator('input[type="date"]').fill('2020-01-02')
		await panel.getByTestId('cn-flow-tasks-add').click()
		await expect(panel.getByTestId('cn-flow-tasks-form-error')).toHaveCount(0)

		const late = panel
			.getByTestId('cn-flow-tasks-open')
			.locator('li', { hasText: LATE_TITLE })
		await expect(late, 'the late task is on the tab').toBeVisible({
			timeout: 15_000,
		})
		const due = late.getByTestId('cn-flow-tasks-due')
		await expect(due).toContainText(/^Overdue/)
		await expect(due).toHaveClass(/cn-flow-tasks__due--overdue/)

		// A task with no deadline in the past is not marked.
		const pool = panel
			.getByTestId('cn-flow-tasks-open')
			.locator('li', { hasText: POOL_TITLE })
		await expect(pool.locator('.cn-flow-tasks__due--overdue')).toHaveCount(0)

		await page.context().close()
	})
})
