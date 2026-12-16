import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A flow step that asks a person, answered from the task's own page.
 *
 * A run that reaches an "Ask a person or group" step waits, and its page says
 * so with the step after it not reached. The person answers on the task page
 * and the run carries on. An answer other than approval sends the run down
 * the other branch, and with an "all" budget the click itself finishes the run. Two
 * asks in a row need two answers. Someone else who knows the task's address
 * gets "No such task" and changes nothing.
 *
 * @e2e flow-user-task-node::the-first-firing-produces-a-task-and-a-suspended-run
 * @e2e flow-user-task-node::completing-the-task-advances-the-run
 * @e2e flow-user-task-node::the-resume-endpoint-cannot-answer-for-a-performer
 * @e2e flow-user-task-node::a-downstream-switch-branches-on-the-outcome
 * @e2e flow-user-task-node::a-budget-of-all-runs-to-the-next-stopping-point
 * @e2e flow-user-task-node::two-approvals-require-two-answers
 * @e2e flow-tasks::a-stranger-cannot-complete-someone-elses-task
 * @e2e flow-engine::an-answer-wakes-the-run
 *
 * HERMETIC BY CONSTRUCTION. It creates its own users and flows over the OCS
 * and OpenRegister APIs and removes them.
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
const PASS = `Aanvraag-${RUN}-e2e!`

const SANNE = `sanne${RUN}`
const OMAR = `omar${RUN}`

let admin: APIRequestContext
const flows: string[] = []

type FlowNode = {
	id: string
	type: string
	label?: string
	config?: Record<string, unknown>
	exits?: Array<Record<string, unknown>>
}
type FlowEdge = { id: string; from: string; to: string; fromExit?: string }

/**
 * Create and publish a manual flow.
 *
 * @param name The flow's name.
 * @param nodes The steps after the manual trigger `start`; an end step is added.
 * @param edges The edges, the first from `start`.
 * @return The flow id.
 */
async function publishedFlow(
	name: string,
	nodes: FlowNode[],
	edges: FlowEdge[],
): Promise<string> {
	// Every last step leads to an end node: a step a run cannot leave is
	// refused at publish.
	const ends = nodes.filter((node) => !edges.some((edge) => edge.from === node.id))
	nodes = [...nodes, { id: 'end', type: 'openregister.end', config: {} }]
	edges = [
		...edges,
		...ends.map((node) => ({ id: `${node.id}-end`, from: node.id, to: 'end' })),
	]
	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-user-task-page e2e spec.',
			trigger: 'manual',
			enabled: true,
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				...nodes,
			],
			edges,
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
 * Run a flow to its first stop.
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
 * The tasks a run raised, as the admin reads them.
 *
 * @param runUuid The run.
 * @return The task rows.
 */
async function tasksOf(runUuid: string): Promise<Array<Record<string, unknown>>> {
	const answer = await admin.get(`${API}/flow-tasks?runUuid=${runUuid}`)
	expect(answer.status(), await answer.text()).toBe(200)
	return (await answer.json()).results ?? []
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
 * Open a task page and close the first-visit dialogs that sit over it.
 *
 * @param page The page.
 * @param uuid The task.
 * @param title The title the page must show.
 */
async function openTask(page: Page, uuid: string, title: string): Promise<void> {
	await page.goto(`${APP}/flow-tasks/${uuid}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByTestId('task-title')).toContainText(title, {
		timeout: 30_000,
	})
	for (const dialog of await page.getByRole('dialog').all()) {
		await dialog.getByRole('button', { name: 'Close' }).first().click()
	}
}

/**
 * The run page's row for one step.
 *
 * @param page The page.
 * @param label The step's label.
 * @return The row.
 */
function stepRow(page: Page, label: string) {
	return page
		.getByTestId('run-detail-steps')
		.locator('li')
		.filter({ has: page.locator('strong').getByText(label, { exact: true }) })
}

test.describe('a flow step that asks a person', () => {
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
		for (const user of [SANNE, OMAR]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), await made.text()).toBeTruthy()
		}
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`).catch(() => undefined)
		}
		for (const user of [SANNE, OMAR]) {
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	test('the run waits on the ask, and answering it on the task page carries the run on', async ({
		browser,
		page,
	}) => {
		const name = `Vraag ${RUN}`
		const flowId = await publishedFlow(
			name,
			[
				{
					id: 'ask',
					type: 'openregister.user-task',
					label: 'Beoordeel aanvraag',
					config: {
						title: `Beoordeel ${name}`,
						assignee: { type: 'user', id: SANNE },
						advance: 2,
					},
				},
				{
					id: 'done',
					type: 'openregister.set-fields',
					label: 'Afgerond',
					config: { set: { uitkomst: 'afgerond' } },
				},
			],
			[
				{ id: 'e1', from: 'start', to: 'ask' },
				{ id: 'e2', from: 'ask', to: 'done' },
			],
		)
		const started = await run(flowId)
		expect(started.status).toBe('suspended')

		// Exactly one task, carrying the run and the step.
		const tasks = await tasksOf(started.uuid)
		expect(tasks).toHaveLength(1)
		expect(tasks[0].runUuid).toBe(started.uuid)
		expect(tasks[0].nodeId).toBe('ask')
		const taskUuid = String(tasks[0].uuid)

		await page.goto(`${APP}/flow-runs/${started.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(name, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('run-detail-status')).toHaveText('Waiting')
		await expect(stepRow(page, 'Afgerond')).toContainText('Not reached')

		// The admin may run the flow but is not the one asked: Resume does
		// not answer the task for sanne, and the run keeps waiting.
		await page.getByTestId('run-detail-resume').click()
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('run-detail-status')).toHaveText('Waiting', {
			timeout: 30_000,
		})
		await expect(stepRow(page, 'Afgerond')).toContainText('Not reached')
		const untouched = await (
			await admin.get(`${API}/flow-tasks/${taskUuid}`)
		).json()
		expect(['completed', 'terminated']).not.toContain(untouched.state)

		const sanne = await signedIn(browser, SANNE)
		await openTask(sanne, taskUuid, `Beoordeel ${name}`)
		await sanne.getByTestId('task-complete').first().click()
		await expect(sanne.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await expect(sanne.getByTestId('task-complete')).toHaveCount(0)
		await sanne.context().close()

		// The answer makes the run due, and the step's budget of two
		// transitions advances it in the same request: past the next step to
		// the end, without asking again.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('run-detail-status')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await expect(stepRow(page, 'Afgerond')).not.toContainText('Not reached')
		// The step did not ask again.
		expect(await tasksOf(started.uuid)).toHaveLength(1)
	})

	test('an answer other than approval sends the run down the other branch, finished by the click itself', async ({
		browser,
		page,
	}) => {
		const name = `Keuze ${RUN}`
		const flowId = await publishedFlow(
			name,
			[
				{
					id: 'ask',
					type: 'openregister.user-task',
					label: 'Beslis over aanvraag',
					config: {
						title: `Beslis ${name}`,
						assignee: { type: 'user', id: SANNE },
						outcomes: ['approved', 'escalated'],
						advance: 'all',
					},
				},
				{
					id: 'route',
					type: 'openregister.switch',
					label: 'Op uitkomst',
					config: {},
					exits: [
						{
							id: 'approved',
							condition: {
								'==': [{ var: 'json.task.outcome' }, 'approved'],
							},
						},
						// Anything but an approval goes back: an exclusive switch needs an else.
						{ id: 'escalated' },
					],
				},
				{
					id: 'yes',
					type: 'openregister.set-fields',
					label: 'Goedgekeurd',
					config: { set: { uitkomst: 'goedgekeurd' } },
				},
				{
					id: 'no',
					type: 'openregister.set-fields',
					label: 'Teruggestuurd',
					config: { set: { uitkomst: 'teruggestuurd' } },
				},
			],
			[
				{ id: 'e1', from: 'start', to: 'ask' },
				{ id: 'e2', from: 'ask', to: 'route' },
				{ id: 'e3', from: 'route', fromExit: 'approved', to: 'yes' },
				{ id: 'e4', from: 'route', fromExit: 'escalated', to: 'no' },
			],
		)
		const started = await run(flowId)
		expect(started.status).toBe('suspended')
		const [task] = await tasksOf(started.uuid)

		const sanne = await signedIn(browser, SANNE)
		await openTask(sanne, String(task.uuid), `Beslis ${name}`)
		await expect(
			sanne.getByRole('button', { name: 'Complete: approved' }),
		).toBeVisible()
		// "escalated" rather than "rejected": a rejecting outcome (rejected,
		// returned, declined, denied) needs a comment, and this page has no
		// comment field yet; the server refuses it without one.
		await sanne.getByRole('button', { name: 'Complete: escalated' }).click()
		await expect(sanne.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await sanne.context().close()

		// No background job ran in between: the answer itself finished the run.
		await page.goto(`${APP}/flow-runs/${started.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(name, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('run-detail-status')).toHaveText('Completed')
		await expect(stepRow(page, 'Teruggestuurd')).not.toContainText('Not reached')
		await expect(stepRow(page, 'Goedgekeurd')).toContainText('Not reached')
	})

	test('two asks in a row need two answers', async ({ browser, page }) => {
		const name = `Twee akkoorden ${RUN}`
		const flowId = await publishedFlow(
			name,
			[
				{
					id: 'first',
					type: 'openregister.user-task',
					label: 'Eerste akkoord',
					config: {
						title: `Eerste akkoord ${RUN}`,
						assignee: { type: 'user', id: SANNE },
						advance: 'all',
					},
				},
				{
					id: 'second',
					type: 'openregister.user-task',
					label: 'Tweede akkoord',
					config: {
						title: `Tweede akkoord ${RUN}`,
						assignee: { type: 'user', id: OMAR },
						advance: 'all',
					},
				},
				{
					id: 'done',
					type: 'openregister.set-fields',
					label: 'Akkoord',
					config: { set: { uitkomst: 'akkoord' } },
				},
			],
			[
				{ id: 'e1', from: 'start', to: 'first' },
				{ id: 'e2', from: 'first', to: 'second' },
				{ id: 'e3', from: 'second', to: 'done' },
			],
		)
		const started = await run(flowId)
		const [first] = await tasksOf(started.uuid)
		expect(first.nodeId).toBe('first')

		const sanne = await signedIn(browser, SANNE)
		await openTask(sanne, String(first.uuid), `Eerste akkoord ${RUN}`)
		await sanne.getByTestId('task-complete').first().click()
		await expect(sanne.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await sanne.context().close()

		// The run waits again, on a second, distinct task.
		await page.goto(`${APP}/flow-runs/${started.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(name, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('run-detail-status')).toHaveText('Waiting')
		await expect(stepRow(page, 'Akkoord')).toContainText('Not reached')
		const second = (await tasksOf(started.uuid)).find(
			(row) => row.nodeId === 'second',
		)
		expect(second).toBeTruthy()
		expect(second?.uuid).not.toBe(first.uuid)

		const omar = await signedIn(browser, OMAR)
		await openTask(omar, String(second?.uuid), `Tweede akkoord ${RUN}`)
		await expect(omar.getByTestId('task-state')).not.toHaveText('Completed')
		await omar.getByTestId('task-complete').first().click()
		await expect(omar.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await omar.context().close()

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('run-detail-status')).toHaveText('Completed', {
			timeout: 30_000,
		})
	})

	test('someone else who knows the address gets No such task and changes nothing', async ({
		browser,
	}) => {
		const name = `Andermans taak ${RUN}`
		const flowId = await publishedFlow(
			name,
			[
				{
					id: 'ask',
					type: 'openregister.user-task',
					label: 'Controleer',
					config: {
						title: `Controleer ${name}`,
						assignee: { type: 'user', id: SANNE },
					},
				},
				{
					id: 'done',
					type: 'openregister.set-fields',
					config: { set: { uitkomst: 'klaar' } },
				},
			],
			[
				{ id: 'e1', from: 'start', to: 'ask' },
				{ id: 'e2', from: 'ask', to: 'done' },
			],
		)
		const started = await run(flowId)
		const [task] = await tasksOf(started.uuid)
		const before = await (
			await admin.get(`${API}/flow-tasks/${task.uuid}`)
		).json()

		const omar = await signedIn(browser, OMAR)
		await omar.goto(`${APP}/flow-tasks/${task.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(omar.getByText('No such task')).toBeVisible({ timeout: 30_000 })
		await expect(omar.getByTestId('task-title')).toHaveCount(0)
		await expect(omar.getByTestId('task-complete')).toHaveCount(0)
		await omar.context().close()

		const after = await (
			await admin.get(`${API}/flow-tasks/${task.uuid}`)
		).json()
		expect(after.state).toBe(before.state)
		expect(after.assignee).toBe(before.assignee)
		expect(after.state).not.toBe('completed')
	})
})
