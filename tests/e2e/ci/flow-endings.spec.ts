import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FLOW EITHER EXITS DELIBERATELY OR REPORTS AN ERROR (flow-storage REQ-FS-010..012).
 *
 * @e2e flow-storage::a-dead-end-refuses-to-run
 * @e2e flow-storage::a-stop-node-is-a-legitimate-ending
 * @e2e flow-storage::an-explicitly-declared-exit-is-a-legitimate-ending
 * @e2e flow-storage::a-flow-that-has-never-run-reports-no-last-run
 * @e2e flow-storage::a-finished-run-is-recorded-on-the-flow
 *
 * An administrator opens a flow in the editor and presses Run.
 *
 * - A draft whose `review` step has no outgoing edge is refused: the editor
 *   says the flow is not runnable and names `review`, no run appears in the
 *   Runs list, and the stored flow reads `status: error` naming `review`.
 *   (Until this spec, the editor's Run on a draft skipped the dead-end check
 *   and recorded the dead-ended walk as a completed run.)
 * - A flow ending on an `openregister.stop` step, and one whose last step is
 *   an ordinary step marked `exit: true`, run: the run is listed.
 * - A new flow's overview says "Not run yet"; once a run has ended, its Last
 *   run card shows that run's status and links to it.
 *
 * HERMETIC. It creates its own flows and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 420_000 })

let admin: APIRequestContext
const created: string[] = []

/**
 * Keep the first-use support dialog from covering the canvas.
 *
 * @param page The page.
 */
async function quietDialogs(page: Page): Promise<void> {
	await page.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& key.startsWith('cn-support-dialog-shown:')
			) {
				return '1'
			}
			return read.call(this, key)
		}
	})
}

/**
 * Create a manual flow ending on the given last step.
 *
 * @param name The flow's name.
 * @param last The last node.
 */
async function flowEndingOn(
	name: string,
	last: Record<string, unknown>,
): Promise<string> {
	const answer = await admin.post(`${API}/flows`, {
		data: {
			name: `${name} ${RUN}`,
			description: 'Created by the flow-endings e2e spec.',
			enabled: true,
			executionMode: 'sync',
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				last,
			],
			edges: [{ id: 'e0', from: 'start', to: String(last.id) }],
		},
	})
	expect(answer.status(), await answer.text()).toBeLessThan(300)
	const uuid = String((await answer.json()).id)
	created.push(uuid)
	return uuid
}

/**
 * Press Run in the editor of a flow and return the run call's answer.
 *
 * @param page The page.
 * @param flow The flow.
 */
async function pressRun(page: Page, flow: string) {
	await page.goto(`/index.php/apps/openregister/flows/${flow}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText('This flow has never run.')).toBeVisible({
		timeout: 30_000,
	})
	const run = page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Run', exact: true })
	await expect(run).toBeEnabled({ timeout: 30_000 })
	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& new URL(response.url()).pathname.endsWith(`/flows/${flow}/run`),
		{ timeout: 30_000 },
	)
	await run.dispatchEvent('click')
	return answered
}

/**
 * Work the background jobs until the run has ended.
 *
 * @param runUuid The run.
 */
async function endedRun(runUuid: string): Promise<Record<string, any>> {
	let run: Record<string, any> = {}
	const deadline = Date.now() + 360_000
	while (Date.now() < deadline) {
		await admin.get('/cron.php')
		run = await (await admin.get(`${API}/flow-runs/${runUuid}`)).json()
		if (
			['completed', 'stopped', 'failed', 'dead_letter'].includes(
				String(run.status),
			)
		) {
			return run
		}
		await new Promise((resolve) => setTimeout(resolve, 3_000))
	}
	throw new Error(`the run never ended: ${JSON.stringify(run).slice(0, 400)}`)
}

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
})

test.afterAll(async () => {
	for (const uuid of created) {
		await admin.delete(`${API}/flows/${uuid}`)
	}
	await admin.dispose()
})

test('Run on a draft with a dead end is refused naming the step, no run is listed and the flow is in error', async ({
	page,
}) => {
	await quietDialogs(page)
	const flow = await flowEndingOn('e2e doodlopend', {
		id: 'review',
		type: 'openregister.set-fields',
		label: 'review',
		config: { set: { beoordeeld: true } },
	})

	const answer = await pressRun(page, flow)
	expect(answer.status(), await answer.text()).toBe(409)

	// The editor tells the author why, naming the dead end.
	await expect(page.getByText(/not runnable.*review/i).first()).toBeVisible({
		timeout: 15_000,
	})

	// No run is created.
	await page.reload({ waitUntil: 'domcontentloaded' })
	await expect(page.getByText('This flow has never run.')).toBeVisible({
		timeout: 30_000,
	})
	await expect(page.locator('[data-testid="flow-run-link"]')).toHaveCount(0)
	const runs = await (await admin.get(`${API}/flow-runs?flowId=${flow}`)).json()
	expect(runs.results ?? [], JSON.stringify(runs).slice(0, 400)).toHaveLength(0)

	// The flow carries its own status: error, naming review.
	const stored = await (await admin.get(`${API}/flows/${flow}`)).json()
	expect(stored.status).toBe('error')
	expect(String(stored.statusMessage)).toContain('review')
})

for (const [title, last] of [
	[
		'a flow ending on a stop step',
		{ id: 'halt', type: 'openregister.stop', label: 'Stop', config: {} },
	],
	[
		'a flow whose last step is marked exit',
		{
			id: 'done',
			type: 'openregister.set-fields',
			label: 'Klaar',
			exit: true,
			config: { set: { klaar: true } },
		},
	],
] as const) {
	test(`Run on ${title} is accepted and the run is listed`, async ({ page }) => {
		await quietDialogs(page)
		const flow = await flowEndingOn(`e2e ${title}`, last)

		const answer = await pressRun(page, flow)
		expect(answer.status(), await answer.text()).toBeLessThan(300)
		const runUuid = String((await answer.json()).uuid)
		await expect(page.getByText(/not runnable/i)).toHaveCount(0)

		const ended = await endedRun(runUuid)
		expect(
			['completed', 'stopped'],
			JSON.stringify(ended.log ?? []).slice(0, 400),
		).toContain(String(ended.status))

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="flow-run-link"]')).toHaveCount(1, {
			timeout: 30_000,
		})
		const stored = await (await admin.get(`${API}/flows/${flow}`)).json()
		expect(stored.status ?? 'ok').not.toBe('error')
	})
}

test("a new flow's overview says it has not run yet, and after a run its Last run card shows that run", async ({
	page,
}) => {
	await quietDialogs(page)
	const flow = await flowEndingOn('e2e laatste run', {
		id: 'end',
		type: 'openregister.end',
		label: 'Klaar',
		config: {},
	})

	// GIVEN a newly created flow WHEN it is read THEN its last-run fields are null.
	const fresh = await (await admin.get(`${API}/flows/${flow}`)).json()
	expect(fresh.lastRunUuid ?? null).toBeNull()
	expect(fresh.lastRunStatus ?? null).toBeNull()
	expect(fresh.lastRunAt ?? null).toBeNull()
	await page.goto(`/index.php/apps/openregister/flows/${flow}/overview`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText('Not run yet')).toBeVisible({ timeout: 30_000 })

	// WHEN a run reaches a terminal state THEN the flow's last-run fields describe it, and the card shows it.
	const answer = await pressRun(page, flow)
	expect(answer.status(), await answer.text()).toBeLessThan(300)
	const runUuid = String((await answer.json()).uuid)
	await endedRun(runUuid)

	const stored = await (await admin.get(`${API}/flows/${flow}`)).json()
	expect(stored.lastRunUuid).toBe(runUuid)
	expect(stored.lastRunAt).toBeTruthy()

	await page.goto(`/index.php/apps/openregister/flows/${flow}/overview`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText('Last run')).toBeVisible({ timeout: 30_000 })
	await expect(page.getByText('Not run yet')).toHaveCount(0)
	await expect(page.locator(`a[href*="${runUuid}"]`).first()).toBeVisible()
})
