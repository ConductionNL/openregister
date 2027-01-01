import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An approval sequence, decided position by position on the task page
 * (flow-approval-consolidation).
 *
 * A schema declares an approval chain with three ordered positions, each a
 * group. A change to the gated field opens a sequence. Each approver opens
 * their own task page: the later positions are not live until the earlier
 * one has approved, an approval makes the next position ready and the last
 * approval completes the sequence.
 *
 * @e2e flow-approval-consolidation::provisioning-enables-only-the-first-position
 * @e2e flow-approval-consolidation::an-approving-decision-enables-the-next-position-in-the-same-request
 * @e2e flow-approval-consolidation::the-last-approving-decision-completes-the-sequence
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

const USERS = [`eerste${RUN}`, `tweede${RUN}`, `derde${RUN}`]
const GROUPS = USERS.map((_, i) => `keten${i + 1}-${RUN}`)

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
 * Change the gated field of a fresh record, which opens a sequence.
 *
 * @return The record uuid and its three tasks, first position first.
 */
async function openSequence(): Promise<{ uuid: string; tasks: Task[] }> {
	const created = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: { name: `Leverancier ${RUN}-${objects.length}` },
	})
	expect(created.status(), await created.text()).toBe(201)
	const body = await created.json()
	const uuid = String(body['@self']?.id ?? body.id)
	objects.push(uuid)
	const held = await admin.patch(
		`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		{ data: { iban: 'NL91ABNA0417164300' } },
	)
	expect(held.status(), await held.text()).toBe(202)
	const listed = await admin.get(`${API}/flow-tasks?objectUuid=${uuid}&scope=all`)
	expect(listed.status(), await listed.text()).toBe(200)
	const rows = ((await listed.json()).results ?? []) as Task[]
	expect(rows).toHaveLength(3)
	return { uuid, tasks: rows }
}

/**
 * The tasks of a record read back, keyed by the group that is asked.
 *
 * @param uuid The record.
 * @return The rows.
 */
async function reread(uuid: string): Promise<Task[]> {
	const listed = await admin.get(`${API}/flow-tasks?objectUuid=${uuid}&scope=all`)
	return ((await listed.json()).results ?? []) as Task[]
}

test.describe('an approval sequence on the task page', () => {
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
		for (const [i, user] of USERS.entries()) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
			expect(
				(
					await admin.post('/ocs/v2.php/cloud/groups', {
						form: { groupid: GROUPS[i] },
					})
				).ok(),
			).toBeTruthy()
			expect(
				(
					await admin.post(`/ocs/v2.php/cloud/users/${user}/groups`, {
						form: { groupid: GROUPS[i] },
					})
				).ok(),
			).toBeTruthy()
		}
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Keten ${RUN}`,
				slug: `keten-${RUN}`,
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
							approvers: GROUPS.map((role) => ({ role })),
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
				title: `Keten ${RUN}`,
				slug: `keten-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		for (const uuid of objects) {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
				.catch(() => undefined)
		}
		if (registerId)
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		if (schemaId)
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		for (const [i, user] of USERS.entries()) {
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
			await admin
				.delete(`/ocs/v2.php/cloud/groups/${GROUPS[i]}`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	// @e2e flow-approval-consolidation::provisioning-enables-only-the-first-position
	// @e2e flow-approval-consolidation::an-approving-decision-enables-the-next-position-in-the-same-request
	// @e2e flow-approval-consolidation::the-last-approving-decision-completes-the-sequence
	test('each position is answered in turn and the last approval completes the sequence', async ({
		browser,
	}) => {
		const { uuid, tasks } = await openSequence()
		const states = tasks.map((task) => task.state)
		expect(
			states.filter((state) => state === 'enabled'),
			JSON.stringify(tasks),
		).toHaveLength(1)
		expect(
			states.filter(
				(state) => !['enabled', 'completed', 'terminated'].includes(state),
			),
		).toHaveLength(2)

		// Before the first position has decided, the third approver finds a task that is not live.
		const waiting = await signedIn(browser, USERS[2])
		const notLive = tasks.find(
			(task) =>
				task.state !== 'enabled'
				&& task.uuid !== undefined
				&& (task.position ?? task.ordinal) !== 1,
		)
		expect(notLive).toBeTruthy()
		await openTask(
			waiting,
			String(tasks.filter((task) => task.state !== 'enabled').pop()?.uuid),
		)
		await expect(waiting.getByTestId('task-state')).not.toHaveText(
			'Ready to claim',
		)
		await waiting.context().close()

		for (const [index, user] of USERS.entries()) {
			const page = await signedIn(browser, user)
			const mine = (await reread(uuid)).filter(
				(task) => task.state === 'enabled',
			)
			expect(mine, `position ${index + 1} is the only one live`).toHaveLength(
				1,
			)
			await openTask(page, mine[0].uuid)
			await expect(page.getByTestId('task-state')).toHaveText('Ready to claim')
			await expect(page.getByTestId('task-title')).toContainText(
				`step ${index + 1} of 3`,
			)
			await page.getByTestId('task-claim').click()
			await page.getByRole('button', { name: 'Complete', exact: true }).click()
			await expect(page.getByTestId('task-state')).toHaveText('Completed', {
				timeout: 30_000,
			})
			await page.context().close()

			const after = await reread(uuid)
			const live = after.filter((task) => task.state === 'enabled')
			expect(live, `after position ${index + 1}`).toHaveLength(
				index < 2 ? 1 : 0,
			)
		}
		const read = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect((await read.json()).iban).toBe('NL91ABNA0417164300')
	})
})
