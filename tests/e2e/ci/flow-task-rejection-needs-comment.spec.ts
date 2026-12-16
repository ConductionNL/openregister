import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A rejection needs a reason (flow-tasks, "A rejection without a comment is
 * refused").
 *
 * The person asked opens the task page. While the Comment box is empty the
 * rejecting answer is not offered as a live button and the task stays open;
 * a plain approval is not held back. Once she writes a reason the rejecting
 * answer goes through, the task is completed and the reason is on its audit trail.
 *
 * Driven as the person asked, never as admin.
 *
 * @e2e flow-tasks::a-rejection-without-a-comment-is-refused
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user and flow over the OCS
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

test.describe('a rejection needs a reason', () => {
	test.describe.configure({ mode: 'serial', timeout: 120_000 })

	let taskUuid = ''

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
			data: { userid: SANNE, password: PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()

		const name = `Afwijzing ${RUN}`
		const flowId = await publishedFlow(
			name,
			[
				{
					id: 'ask',
					type: 'openregister.user-task',
					label: 'Beoordeel',
					config: {
						title: `Beoordeel ${name}`,
						assignee: { type: 'user', id: SANNE },
						outcomes: ['approved', 'rejected'],
						advance: 'all',
					},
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
					label: 'Afgewezen',
					config: { set: { uitkomst: 'afgewezen' } },
				},
			],
			[
				{ id: 'e1', from: 'start', to: 'ask' },
				{ id: 'e2', from: 'ask', fromExit: 'approved', to: 'yes' },
				{ id: 'e3', from: 'ask', fromExit: 'rejected', to: 'no' },
			],
		)
		const started = await run(flowId)
		expect(started.status).toBe('suspended')
		const [task] = await tasksOf(started.uuid)
		taskUuid = String(task.uuid)
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`).catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${SANNE}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	// @e2e flow-tasks::a-rejection-without-a-comment-is-refused
	test('rejecting is held back until a reason is written, then it goes through with the reason on the trail', async ({
		browser,
	}) => {
		const sanne = await signedIn(browser, SANNE)
		await openTask(sanne, taskUuid, 'Afwijzing')

		const reject = sanne.getByRole('button', { name: 'Reject', exact: true })
		const approve = sanne.getByRole('button', { name: 'Approve', exact: true })
		await expect(reject).toBeVisible()
		await expect(
			sanne.getByText('A comment is required to reject or return the task.'),
		).toBeVisible()
		await expect(
			reject,
			'a rejection without a reason is not live',
		).toBeDisabled()
		await expect(approve, 'an approval needs no reason').toBeEnabled()
		// The refusal leaves the task as it was.
		const before = await (
			await admin.get(`${API}/flow-tasks/${taskUuid}`)
		).json()
		expect(['completed', 'terminated']).not.toContain(before.state)
		await expect(sanne.getByTestId('task-state')).not.toHaveText('Completed')

		await sanne
			.getByRole('textbox', { name: 'Comment' })
			.fill('Niet volledig aangeleverd')
		await expect(reject).toBeEnabled()
		await reject.click()
		await expect(sanne.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await expect(sanne.getByTestId('task-audit')).toContainText(
			'Niet volledig aangeleverd',
		)
		await sanne.context().close()
	})
})
