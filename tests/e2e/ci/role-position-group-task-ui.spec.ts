import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A role position is a group task (flow-approval-consolidation).
 *
 * A schema declares an approval chain with one position, a group. A change to
 * the gated field opens the sequence. Its task has no assignee: a member of the
 * group finds it open for claiming on the task page and in the task inbox. A
 * user added to the group AFTER the sequence was opened can claim and decide it.
 *
 * @e2e flow-approval-consolidation::a-role-position-is-a-group-task-with-no-assignee
 * @e2e flow-approval-consolidation::group-membership-is-evaluated-at-decision-time
 *
 * HERMETIC BY CONSTRUCTION. It creates its own users, groups, schema, register
 * and records over the OCS and OpenRegister APIs and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const PASS = `Goedkeuren-${RUN}-e2e!`

const MEMBER = `lid${RUN}`
const LATE = `laat${RUN}`
const GROUP = `rol-${RUN}`
const USERS = [MEMBER, LATE]

let admin: APIRequestContext
let registerId = ''
let schemaId = ''
const objects: string[] = []

type Task = {
	uuid: string
	state: string
	position?: number
	ordinal?: number
	assignee?: string | null
}

/**
 * A browser page signed in as one of the spec's users.
 *
 * @param browser The browser.
 * @param user The uid.
 * @return The page.
 */
async function signedIn(browser: Browser, user: string): Promise<Page> {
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
	return page
}

/**
 * Open a task page and close the first-visit dialogs that sit over it.
 *
 * @param page The page.
 * @param uuid The task.
 */
async function openTask(page: Page, uuid: string): Promise<void> {
	await page.goto(`${APP}/flow-tasks/${uuid}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByTestId('task-title')).toBeVisible({ timeout: 30_000 })
	for (const dialog of await page.getByRole('dialog').all()) {
		await dialog.getByRole('button', { name: 'Close' }).first().click()
	}
}

/**
 * The record's tasks as the admin reads them.
 *
 * @param uuid The record.
 * @return The rows.
 */
async function tasksOf(uuid: string): Promise<Task[]> {
	const listed = await admin.get(`${API}/flow-tasks?objectUuid=${uuid}&scope=all`)
	expect(listed.status(), await listed.text()).toBe(200)
	return ((await listed.json()).results ?? []) as Task[]
}

test.describe('a role position is a group task', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })
	let uuid = ''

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
		for (const user of USERS) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		expect(
			(
				await admin.post('/ocs/v2.php/cloud/groups', {
					form: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()
		expect(
			(
				await admin.post(`/ocs/v2.php/cloud/users/${MEMBER}/groups`, {
					form: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Rol ${RUN}`,
				slug: `rol-${RUN}`,
				properties: {
					name: { type: 'string', title: 'Name' },
					iban: { type: 'string', title: 'IBAN' },
				},
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
				},
				configuration: {
					'x-openregister-approval-chains': {
						'bank-details': {
							gate: { change: { properties: ['iban'] } },
							approvers: [{ role: GROUP }],
							onApprove: 'applyChange',
						},
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Rol ${RUN}`,
				slug: `rol-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const created = await admin.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{ data: { name: `Leverancier ${RUN}` } },
		)
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		uuid = String(body['@self']?.id ?? body.id)
		objects.push(uuid)
		const held = await admin.patch(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ data: { iban: 'NL91ABNA0417164300' } },
		)
		expect(held.status(), await held.text()).toBe(202)
	})

	test.afterAll(async () => {
		for (const o of objects) {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${o}`)
				.catch(() => undefined)
		}
		if (registerId)
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		if (schemaId)
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		for (const user of USERS) {
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/groups/${GROUP}`)
			.catch(() => undefined)
		await admin.dispose()
	})

	// @e2e flow-approval-consolidation::a-role-position-is-a-group-task-with-no-assignee
	test('the position is open for claiming by the group, with nobody assigned', async ({
		browser,
	}) => {
		const [task] = await tasksOf(uuid)
		expect(task.state).toBe('enabled')
		expect(task.assignee ?? null).toBeNull()
		const page = await signedIn(browser, MEMBER)
		await openTask(page, task.uuid)
		await expect(page.getByTestId('task-title')).toContainText('step 1 of 1')
		await expect(page.getByTestId('task-state')).toHaveText('Ready to claim')
		await expect(page.getByText('Unassigned, open for claiming')).toBeVisible()
		await expect(page.getByTestId('task-claim')).toBeVisible()
		await page.context().close()
	})

	// @e2e flow-approval-consolidation::group-membership-is-evaluated-at-decision-time
	test('a user added to the group after the sequence opened can decide the task', async ({
		browser,
	}) => {
		const [task] = await tasksOf(uuid)
		expect(
			(
				await admin.post(`/ocs/v2.php/cloud/users/${LATE}/groups`, {
					form: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()
		const page = await signedIn(browser, LATE)
		await openTask(page, task.uuid)
		await page.getByTestId('task-claim').click()
		await page.getByRole('button', { name: 'Complete', exact: true }).click()
		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await page.context().close()
		const read = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect((await read.json()).iban).toBe('NL91ABNA0417164300')
	})
})
