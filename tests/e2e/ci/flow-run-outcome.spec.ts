import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A RUN SAYS HOW IT ENDED — a run that reached its End step reads "completed".
 *
 * @e2e flow-engine::a-run-that-reached-its-end-step
 *
 * The engine stores a run that ends at an End step with status `stopped`,
 * because the End step stops the walk. A reader must not take that for a run
 * someone or something halted. So the run carries `outcome` beside `status`,
 * and `outcome` reads `completed` when the stop came from an End step.
 *
 * An administrator presses Run on a published manual flow whose only path
 * ends at an End step. Once the background job has worked the run, the
 * stored run reads `status: stopped` and `outcome: completed`, the run summary
 * `lastRun` says the same, and the flow page's Runs tab lists the run as
 * "completed", not "stopped".
 *
 * WHAT THIS PROVES THAT THE UNIT SUITES CANNOT. FlowRunOutcomeTest derives the
 * outcome from a log it is handed; whether a real run's stored log, the
 * serialised run and the Runs tab agree is only visible here.
 *
 * HERMETIC. It creates its own flow and removes it.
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
let flowUuid = ''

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
 * Work the background jobs until the run has ended, and return it.
 *
 * @param runUuid The run.
 */
async function endedRun(runUuid: string): Promise<Record<string, any>> {
	let run: Record<string, any> = {}
	const deadline = Date.now() + 360_000
	while (Date.now() < deadline) {
		await admin.get('/cron.php')
		const answer = await admin.get(`${API}/flow-runs/${runUuid}`)
		expect(answer.ok(), await answer.text()).toBeTruthy()
		run = await answer.json()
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
	const created = await admin.post(`${API}/flows`, {
		data: {
			name: `e2e einde bereikt ${RUN}`,
			description: 'Created by the flow-run-outcome e2e spec.',
			enabled: true,
			executionMode: 'sync',
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				{ id: 'end', type: 'openregister.end', label: 'Klaar', config: {} },
			],
			edges: [{ id: 'e0', from: 'start', to: 'end' }],
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	flowUuid = String((await created.json()).id)
	const published = await admin.post(`${API}/flows/${flowUuid}/publish`, {
		data: {},
	})
	expect(published.status(), await published.text()).toBe(200)
})

test.afterAll(async () => {
	if (flowUuid !== '') {
		await admin.delete(`${API}/flows/${flowUuid}`)
	}
	await admin.dispose()
})

test('a run that reached its End step is stopped by status and completed by outcome, and the Runs tab says completed', async ({
	page,
}) => {
	await quietDialogs(page)
	await page.goto(`/index.php/apps/openregister/flows/${flowUuid}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByText('This flow has never run.')).toBeVisible({
		timeout: 30_000,
	})

	// The administrator presses Run.
	const run = page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Run', exact: true })
	await expect(run).toBeEnabled({ timeout: 30_000 })
	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& new URL(response.url()).pathname.endsWith(`/flows/${flowUuid}/run`),
		{ timeout: 30_000 },
	)
	await run.dispatchEvent('click')
	const started = await answered
	expect(started.status(), await started.text()).toBeLessThan(300)
	const runUuid = String((await started.json()).uuid)

	// GIVEN a stored run with status stopped whose last log entry is the End step, stopped, without checkId.
	const stored = await endedRun(runUuid)
	const log = (stored.log ?? []) as Array<Record<string, unknown>>
	expect(stored.status, JSON.stringify(log)).toBe('stopped')
	const last = log[log.length - 1]
	expect(last?.type).toBe('openregister.end')
	expect(last?.status).toBe('stopped')
	expect(last?.checkId ?? null).toBeNull()

	// WHEN it is read THEN outcome is completed and status is stopped.
	expect(stored.outcome).toBe('completed')
	const summary = await (
		await admin.get(`${API}/flow-runs/summary?flowIds=${flowUuid}`)
	).json()
	const lastRun = summary.results?.[flowUuid]?.lastRun
	expect(lastRun?.uuid, JSON.stringify(summary)).toBe(runUuid)
	expect(lastRun.status).toBe('stopped')
	expect(lastRun.outcome).toBe('completed')

	// The flow page's Runs tab lists the run as completed, not stopped.
	await page.reload({ waitUntil: 'domcontentloaded' })
	const listed = page.locator('[data-testid="flow-run-link"]')
	await expect(listed).toHaveCount(1, { timeout: 30_000 })
	const status = listed.first().locator('.cn-flow-sidebar__status')
	await expect(status).toHaveText('completed')
	await expect(status).toHaveClass(/cn-flow-sidebar__status--completed/)
	await expect(listed.first()).not.toContainText('stopped')
})
