/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task for a GROUP has no assignee until someone claims it, and until then it
 * is in the unclaimed inbox of every member of that group (flow-tasks, "A group
 * task has no assignee until someone claims it").
 *
 * Two members of a group and one outsider each open the task inbox page with their
 * own credentials. Both members see the task, with the Assignee cell empty;
 * the outsider does not see it. Once one member claims it, it names them as
 * the assignee and leaves the other member's list of unclaimed work.
 *
 * Every user is driven with their own credentials, never as admin: an
 * administrator sees every task, so the inbox driven as admin would prove nothing.
 *
 * @e2e flow-tasks::a-group-task-has-no-assignee-until-someone-claims-it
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
const FIRST = `e2e-grp-a-${RUN}`
const SECOND = `e2e-grp-b-${RUN}`
const OUTSIDER = `e2e-grp-x-${RUN}`
const PASS = `E2e-Grp-${RUN}-Pass-9`
const GROUP = `e2e-postroom-${RUN}`
const TITLE = `Sort the incoming post ${RUN}`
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

/** Close any first-visit modal that would swallow clicks. */
async function dismissBlockingModals(page: Page): Promise<void> {
	const mask = page.locator('.modal-mask:visible')
	for (let attempt = 0; attempt < 3 && (await mask.count()) > 0; attempt++) {
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** The inbox rows of this run's task. */
function taskRows(page: Page) {
	return page.locator('tbody tr').filter({ hasText: TITLE })
}

/** Open the task inbox page as the user the page belongs to, on its Pool tab (unclaimed work for the user's groups). */
async function openPool(page: Page): Promise<void> {
	await page.goto(`${APP}/flow-tasks`, { waitUntil: 'domcontentloaded' })
	const pool = page.getByRole('tab', { name: 'Pool', exact: true })
	await expect(pool).toBeVisible({ timeout: 60_000 })
	await pool.click()
	await expect(pool).toHaveAttribute('aria-selected', 'true')
}

test.describe.configure({ mode: 'serial' })

test.describe('flow-task-group-unclaimed', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectUuid = ''
	let taskUuid = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		for (const user of [FIRST, SECOND, OUTSIDER]) {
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
		for (const user of [FIRST, SECOND]) {
			const joined = await admin.post(
				`/ocs/v1.php/cloud/users/${user}/groups?format=json`,
				{ form: { groupid: GROUP } },
			)
			expect(joined.ok(), `join ${user}: ${await joined.text()}`).toBeTruthy()
		}

		const register = await admin.post(`${API}/registers`, {
			data: { slug: `e2e-grp-${RUN}`, title: `e2e group task ${RUN}` },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: `e2e-grp-zaak-${RUN}`,
				title: `e2e group task zaak ${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				slug: `e2e-grp-${RUN}`,
				title: `e2e group task ${RUN}`,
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

		// The task is made for the group alone: a candidate group and no assignee.
		const made = await admin.post(`${API}/flow-tasks`, {
			data: {
				objectUuid,
				registerId,
				schemaId,
				title: TITLE,
				performerType: 'group',
				candidateGroups: [GROUP],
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
		for (const user of [FIRST, SECOND, OUTSIDER]) {
			await admin
				.delete(`/ocs/v1.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v1.php/cloud/groups/${GROUP}?format=json`)
			.catch(() => undefined)
	})

	// @e2e flow-tasks::a-group-task-has-no-assignee-until-someone-claims-it
	test('every member of the group finds the unassigned task in the inbox and an outsider does not', async ({
		browser,
	}) => {
		for (const user of [FIRST, SECOND]) {
			const page = await pageFor(browser, user)
			await openPool(page)
			await expect(taskRows(page), `${user} finds the group task`).toHaveCount(
				1,
				{ timeout: 30_000 },
			)
			await expect(
				taskRows(page).first(),
				'nobody is its assignee yet',
			).not.toContainText(FIRST)
			await expect(taskRows(page).first()).not.toContainText(SECOND)
			await page.context().close()
		}

		const outside = await pageFor(browser, OUTSIDER)
		await openPool(outside)
		await expect(outside.getByText('No items found')).toBeVisible({
			timeout: 30_000,
		})
		await expect(taskRows(outside), 'an outsider does not see it').toHaveCount(0)
		await outside.context().close()
	})

	// @e2e flow-tasks::a-group-task-has-no-assignee-until-someone-claims-it
	test("once one member picks the task up it is theirs and leaves the other member's unclaimed list", async ({
		browser,
	}) => {
		const first = await pageFor(browser, FIRST)
		await openPool(first)
		const row = taskRows(first).first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		// The task's page, which says nobody holds it and offers Claim.
		await first.goto(`${APP}/flow-tasks/${taskUuid}`, {
			waitUntil: 'domcontentloaded',
		})
		const assignee = first.locator('tr', {
			has: first.getByRole('rowheader', { name: 'Assignee', exact: true }),
		})
		await expect(
			assignee,
			'nobody is the assignee until someone claims it',
		).toContainText('Unassigned, open for claiming', { timeout: 30_000 })
		const claimed = first.waitForResponse(
			(response) =>
				response.request().method() === 'POST'
				&& /\/flow-tasks\/[^/]+\/claim$/.test(response.url()),
		)
		await first.getByTestId('task-claim').click()
		expect((await claimed).status()).toBeLessThan(300)
		await expect(assignee, 'the claimer is now the assignee').toContainText(
			FIRST,
			{ timeout: 30_000 },
		)

		// It is now the first member's own work.
		await openPool(first)
		await expect(
			taskRows(first),
			'the claimed task leaves the unclaimed list',
		).toHaveCount(0, { timeout: 30_000 })
		await first.getByRole('tab', { name: 'Assigned to me', exact: true }).click()
		await expect(taskRows(first)).toHaveCount(1, { timeout: 30_000 })
		await first.context().close()

		// And the other member's unclaimed list no longer offers it.
		const second = await pageFor(browser, SECOND)
		await openPool(second)
		await expect(second.getByText('No items found')).toBeVisible({
			timeout: 30_000,
		})
		await expect(taskRows(second)).toHaveCount(0)
		await second.context().close()
	})
})
