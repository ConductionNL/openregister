/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * HOW A WORKFLOW'S WORK IS GOING — end to end.
 *
 * openspec/changes/archive/2026-12-05-tasks-progress-report task 4.2. A two-step flow (two
 * people's tasks, the first already past its due date) runs three times; two
 * runs get past the first step and one stays there, overdue. The progress
 * API and the progress page both say: one open and overdue at the first
 * step, two open at the second. The overdue count equals what the task
 * inbox's overdue filter returns, and the page's overdue link opens the
 * inbox narrowed to that flow, step and filter.
 *
 * THE WORKER ADVANCES A RUN PAST A COMPLETED TASK. Completing a task parks its
 * run as due; the FlowRunWorker background job moves it to the next step. The
 * spec runs that job through occ: `OR_OCC` (a command prefix such as
 * `php /path/to/occ`) or `NC_CONTAINER` (docker exec as www-data). Without
 * either it skips, and says so.
 *
 * @e2e flow-progress-report::from-the-flow-to-the-overdue-tasks
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own flow and deletes it,
 * which removes its runs; the tasks the runs made are closed by that delete.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = Date.now().toString(36) + Math.random().toString(36).slice(2, 6)

type Row = Record<string, unknown>

let admin: APIRequestContext
let flowId = ''

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
function occ(args: string): string | null {
	const prefix = occPrefix()
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/**
 * Run the FlowRunWorker once, so parked runs advance.
 *
 * @return Whether it ran
 */
function runWorker(): boolean {
	const line = (occ('background-job:list') ?? '')
		.split('\n')
		.find((l) => l.includes('FlowRunWorker'))
	const id = line?.match(/\|\s*(\d+)\s*\|/)?.[1]
	if (!id) {
		return false
	}
	occ(`background-job:execute ${id} --force-execute`)
	return true
}

/**
 * A person's task, assigned to the administrator.
 *
 * @param id The node id
 * @param dueAt When it is due
 * @return The node
 */
function ask(id: string, dueAt: string): Row {
	return {
		id,
		type: 'openregister.user-task',
		config: {
			title: `${RUN} ${id}`,
			assignee: ADMIN,
			outcomes: 'approved, rejected',
			dueAt,
		},
		position: { x: 0, y: 0 },
	}
}

/**
 * The administrator's open tasks of this flow at one step.
 *
 * @param nodeId The step
 * @param extra More query parameters
 * @return The task rows
 */
async function openTasks(nodeId: string, extra = ''): Promise<Row[]> {
	const response = await admin.get(
		`${API}/flow-tasks?scope=all&isTerminal=false&flow=${flowId}&node=${nodeId}&limit=100${extra}`,
	)
	expect(response.status(), await response.text()).toBe(200)
	return (await response.json()).results as Row[]
}

/**
 * The progress report of the flow.
 *
 * @return The report
 */
async function progress(): Promise<Record<string, unknown>> {
	const response = await admin.get(`${API}/flows/${flowId}/progress`)
	expect(response.status(), await response.text()).toBe(200)
	return await response.json()
}

/**
 * One step of the report.
 *
 * @param report The report
 * @param nodeId The step
 * @return The step row
 */
function step(report: Record<string, unknown>, nodeId: string): Row {
	const found = (report.steps as Row[]).find((row) => row.nodeId === nodeId)
	expect(found, `the report has no step ${nodeId}`).toBeTruthy()
	return found as Row
}

test.describe
	.serial('the progress of a workflow (tasks-progress-report 4.2)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: {
				username: ADMIN,
				password: ADMIN_PASS,
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `${RUN} progress`,
				description: 'Created by the flow-progress e2e spec.',
				trigger: 'manual',
				enabled: true,
				// The last step ends the flow on purpose: a dead end without `exit` is refused as not runnable.
				nodes: [
					ask('check', '2026-01-01'),
					{ ...ask('decide', '+30 days'), exit: true },
				],
				edges: [{ id: 'e1', from: 'check', to: 'decide' }],
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		flowId = String(body.uuid ?? body.id)

		for (let i = 0; i < 3; i++) {
			// The test endpoint runs in the request; `POST /flows/{id}/run` queues for a worker.
			const run = await admin.post(`${API}/flow-runs/test`, {
				data: { flowId, seedItems: [{ json: { name: `Run ${i + 1}` } }] },
			})
			expect(
				run.status(),
				`run ${i + 1} failed: ${await run.text()}`,
			).toBeLessThan(300)
		}
		await expect
			.poll(async () => (await openTasks('check')).length, { timeout: 30_000 })
			.toBe(3)

		// Two runs get past the first step; one stays there, overdue.
		for (const task of (await openTasks('check')).slice(0, 2)) {
			const done = await admin.post(
				`${API}/flow-tasks/${task.uuid}/complete`,
				{ data: { outcome: 'approved', comment: null } },
			)
			expect(done.status(), await done.text()).toBe(200)
		}
		test.skip(
			!runWorker(),
			'FlowRunWorker not reachable through occ (set OR_OCC or NC_CONTAINER)',
		)
		await expect
			.poll(async () => (await openTasks('decide')).length, {
				timeout: 30_000,
			})
			.toBe(2)
	})

	test.afterAll(async () => {
		if (flowId !== '') {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin.dispose()
	})

	test('the API counts the open and overdue work per step', async () => {
		const report = await progress()
		expect(step(report, 'check')).toMatchObject({ open: 1, overdue: 1 })
		expect(step(report, 'decide')).toMatchObject({ open: 2, overdue: 0 })

		// The overdue count is what the inbox's overdue filter returns.
		expect(await openTasks('check', '&overdue=true')).toHaveLength(1)
	})

	test.describe('the page', () => {
		test.use({
			storageState: STORAGE_STATE,
			viewport: { width: 1440, height: 900 },
		})

		// @e2e flow-progress-report::from-the-flow-to-the-overdue-tasks
		test('shows the counts and links the overdue work to the inbox', async ({
			page,
		}) => {
			await page.goto(
				`/index.php/apps/openregister/flows/${flowId}/progress`,
				{ waitUntil: 'domcontentloaded' },
			)
			await expect(page.getByTestId('flow-progress-title')).toBeVisible({
				timeout: 30_000,
			})

			const overdue = page.getByTestId('flow-progress-overdue-check')
			await expect(overdue).toHaveText('1')
			await expect(
				page.getByTestId('flow-progress-overdue-decide'),
			).toHaveCount(0)
			await expect(page.getByTestId('flow-progress-open-decide')).toHaveText(
				'2',
			)

			// The link names the flow, the step and the overdue filter.
			const target = new URL(String(await overdue.getAttribute('href')), BASE)
			expect(target.pathname).toMatch(/\/apps\/openregister\/flow-tasks$/)
			expect(Object.fromEntries(target.searchParams)).toMatchObject({
				flow: flowId,
				node: 'check',
				overdue: 'true',
			})

			// Following it, the inbox lists that one overdue task and nothing of the
			// flow's other step: the inbox reads flow, node and overdue from its address.
			await overdue.click()
			await expect(page).toHaveURL(/\/flow-tasks\?/)
			await expect(
				page.getByText(`${RUN} check`, { exact: true }),
			).toHaveCount(1, { timeout: 30_000 })
			await expect(
				page.getByText(`${RUN} decide`, { exact: true }),
			).toHaveCount(0)
		})
	})
})
