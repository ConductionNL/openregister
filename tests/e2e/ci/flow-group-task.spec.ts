import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task assigned to a GROUP, through a flow step whose assignee is
 * `{type: 'group', id}`.
 *
 * A member who joins the group after the task was raised opens it and
 * completes it in the browser; someone outside the group gets "No such task"
 * for the same address. A step whose group does not exist, or exists with
 * nobody in it, fails the run, and the run page says which of the two it is.
 *
 * @e2e flow-typed-principals::a-typed-reference-names-a-group
 * @e2e flow-typed-principals::membership-is-read-when-it-is-asked-not-when-the-task-was-made
 * @e2e flow-typed-principals::a-group-as-the-direct-assignee-lets-its-members-read-and-complete-the-task
 * @e2e flow-typed-principals::an-empty-resolution-fails-the-step-instead-of-parking-the-run
 * @e2e flow-typed-principals::a-group-that-exists-but-is-empty-is-also-nobody
 * @e2e flow-tasks::a-resolved-performer-may-answer
 * @e2e flow-tasks::a-caller-outside-every-resolution-may-not-answer
 * @e2e flow-tasks::the-recorded-resolution-does-not-authorise-a-former-member
 *
 * And a member who LEFT the group after the task was raised can no longer
 * open or answer it, while the task still records that they were asked.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own users, groups and flows over
 * the OCS and OpenRegister APIs and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const PASS = `Vergunning-${RUN}-e2e!`

const GROUP = `vergunningen${RUN}`
const JURISTS = `juristen${RUN}`
const EMPTY = `leeg${RUN}`
const RITA = `rita${RUN}`
const JAMAL = `jamal${RUN}`
const BRAM = `bram${RUN}`

let admin: APIRequestContext
const flows: string[] = []

/**
 * A flow start -> ask (a task for the group) -> end, published.
 *
 * @param name The flow's name.
 * @param group The group the task is assigned to.
 * @return The flow id.
 */
async function groupTaskFlow(name: string, group: string): Promise<string> {
	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-group-task e2e spec.',
			trigger: 'manual',
			enabled: true,
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				{
					id: 'ask',
					type: 'openregister.user-task',
					config: {
						title: `Beoordeel ${name}`,
						assignee: { type: 'group', id: group },
					},
				},
				{ id: 'done', type: 'openregister.end', config: {} },
			],
			edges: [
				{ id: 'e1', from: 'start', to: 'ask' },
				{ id: 'e2', from: 'ask', to: 'done' },
			],
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const id = String((await created.json()).id)
	flows.push(id)
	const published = await admin.post(`${API}/flows/${id}/publish`, { data: {} })
	expect(published.status(), await published.text()).toBeLessThan(300)
	return id
}

/**
 * Run a flow to its first stop and return the run.
 *
 * @param id The flow id.
 * @return The run as the API answered it.
 */
async function run(id: string): Promise<{ uuid: string; status: string }> {
	const started = await admin.post(`${API}/flows/${id}/run`, {
		data: { sync: true },
	})
	expect(started.status(), await started.text()).toBeLessThan(300)
	return await started.json()
}

/**
 * A browser page signed in as one of the spec's users.
 *
 * @param browser The browser.
 * @param user The uid.
 * @return The page.
 */
async function signedIn(browser: Browser, user: string): Promise<Page> {
	// Its own credentials, stated outright: the suite's config sends the
	// admin's Authorization header from every context, this one included,
	// unless it is replaced here.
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

test.describe('a task for a group', () => {
	// A new user's first sign-in sets up their files, which takes a while.
	test.describe.configure({ mode: 'serial', timeout: 120_000 })

	let taskUuid = ''
	let runUuid = ''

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

		for (const user of [RITA, JAMAL, BRAM]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		for (const group of [GROUP, EMPTY, JURISTS]) {
			const made = await admin.post('/ocs/v2.php/cloud/groups?format=json', {
				data: { groupid: group },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		// Only rita is in the group when the task is raised.
		const joined = await admin.post(
			`/ocs/v2.php/cloud/users/${RITA}/groups?format=json`,
			{ data: { groupid: GROUP } },
		)
		expect(joined.ok(), await joined.text()).toBeTruthy()

		const flowId = await groupTaskFlow(`Groepstaak ${RUN}`, GROUP)
		const started = await run(flowId)
		expect(started.status).toBe('suspended')
		runUuid = started.uuid

		const tasks = await (
			await admin.get(`${API}/flow-tasks?runUuid=${runUuid}`)
		).json()
		expect(tasks.results).toHaveLength(1)
		taskUuid = String(tasks.results[0].uuid)

		// jamal joins AFTER the task was raised.
		const late = await admin.post(
			`/ocs/v2.php/cloud/users/${JAMAL}/groups?format=json`,
			{ data: { groupid: GROUP } },
		)
		expect(late.ok(), await late.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`).catch(() => undefined)
		}
		for (const user of [RITA, JAMAL, BRAM]) {
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		for (const group of [GROUP, EMPTY, JURISTS]) {
			await admin
				.delete(`/ocs/v2.php/cloud/groups/${group}?format=json`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	test('someone outside the group gets No such task for its address', async ({
		browser,
	}) => {
		const page = await signedIn(browser, BRAM)
		await page.goto(`${APP}/flow-tasks/${taskUuid}`, {
			waitUntil: 'domcontentloaded',
		})

		await expect(page.getByText('No such task')).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('task-title')).toHaveCount(0)
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
		await page.context().close()
	})

	test('a member who joined after the task was raised opens it and completes it', async ({
		browser,
	}) => {
		const page = await signedIn(browser, JAMAL)
		await page.goto(`${APP}/flow-tasks/${taskUuid}`, {
			waitUntil: 'domcontentloaded',
		})

		await expect(page.getByTestId('task-title')).toContainText(
			`Beoordeel Groepstaak ${RUN}`,
			{ timeout: 30_000 },
		)
		// A first visit shows the app's welcome dialogs over the page.
		for (const dialog of await page.getByRole('dialog').all()) {
			await dialog.getByRole('button', { name: 'Close' }).first().click()
		}
		const complete = page.getByTestId('task-complete').first()
		await expect(complete).toBeVisible()
		await complete.click()

		await expect
			.poll(
				async () =>
					(await (await admin.get(`${API}/flow-tasks/${taskUuid}`)).json())
						.state,
			)
			.toBe('completed')
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
		await page.context().close()
	})

	test('a step for a group that does not exist fails the run, and its page says so', async ({
		page,
	}) => {
		const name = `Geen groep ${RUN}`
		const started = await run(await groupTaskFlow(name, `bestaatniet${RUN}`))
		expect(started.status).toBe('failed')

		await page.goto(`${APP}/flow-runs/${started.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(name, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('run-detail-status')).toHaveText('Failed')
		const failure = page.getByTestId('run-detail-failure')
		await expect(failure).toContainText(
			`No such principal: group:bestaatniet${RUN}`,
		)
		await expect(failure).not.toContainText('resolved to no users')

		const tasks = await (
			await admin.get(`${API}/flow-tasks?runUuid=${started.uuid}`)
		).json()
		expect(tasks.results ?? []).toHaveLength(0)
	})

	test('a step for a group with nobody in it fails the run, and its page says the group is empty', async ({
		page,
	}) => {
		const name = `Lege groep ${RUN}`
		const started = await run(await groupTaskFlow(name, EMPTY))
		expect(started.status).toBe('failed')

		await page.goto(`${APP}/flow-runs/${started.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(name, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('run-detail-status')).toHaveText('Failed')
		const failure = page.getByTestId('run-detail-failure')
		await expect(failure).toContainText(
			`Exists, but resolved to no users: group:${EMPTY}`,
		)
		await expect(failure).not.toContainText('No such principal')
	})

	test('a member who left the group after the task was raised can no longer answer it', async ({
		browser,
	}) => {
		const joined = await admin.post(
			`/ocs/v2.php/cloud/users/${RITA}/groups?format=json`,
			{ data: { groupid: JURISTS } },
		)
		expect(joined.ok(), await joined.text()).toBeTruthy()
		const started = await run(await groupTaskFlow(`Juristen ${RUN}`, JURISTS))
		expect(started.status).toBe('suspended')
		const [task] = (
			await (
				await admin.get(`${API}/flow-tasks?runUuid=${started.uuid}`)
			).json()
		).results
		const raised = await (
			await admin.get(`${API}/flow-tasks/${task.uuid}`)
		).json()
		expect(raised.metadata.performersAtCreation.users).toContain(RITA)

		// rita leaves the group.
		const left = await admin.delete(
			`/ocs/v2.php/cloud/users/${RITA}/groups?format=json`,
			{ data: { groupid: JURISTS } },
		)
		expect(left.ok(), await left.text()).toBeTruthy()

		const page = await signedIn(browser, RITA)
		await page.goto(`${APP}/flow-tasks/${task.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByText('No such task')).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
		await page.context().close()

		// Nothing was answered, and the task still shows who was asked.
		const after = await (
			await admin.get(`${API}/flow-tasks/${task.uuid}`)
		).json()
		expect(after.state).not.toBe('completed')
		expect(after.metadata.performersAtCreation.users).toContain(RITA)
	})
})
