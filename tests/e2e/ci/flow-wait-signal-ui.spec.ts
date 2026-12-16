import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A process waits for an answer from outside: a run that reaches an
 * await-signal node shows on its run page as waiting at that node, and once
 * the signal arrives the run continues to the step after it.
 *
 * The run is a synchronous test run (it suspends at the wait); the signal is
 * delivered through its correlation key, and the background worker (occ
 * background-job:execute) walks the run on. Where occ is not reachable the
 * second half skips loudly; the first half (the waiting page) still runs.
 *
 * @e2e flow-engine::a-process-waits-for-an-answer-from-outside
 * @spec openspec/specs/flow-engine/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'node:child_process'
import { FlowRunPage } from '../_page-routes.ts'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const KEY = `e2e-wait-${RUN}`
const WAIT_NAME = `Wachten op advies ${RUN}`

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

test.describe('a run waiting for a signal', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let flowId = ''
	let runUuid = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})
		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `e2e ${RUN} advies`,
				trigger: 'manual',
				nodes: [
					{
						id: 'start',
						type: 'openregister.set-fields',
						config: { set: { stage: 'aanvraag' } },
					},
					{
						id: 'wait',
						name: WAIT_NAME,
						type: 'openregister.await-signal',
						config: {
							question: 'Go ahead?',
							signalKey: 'advies',
							correlationKey: KEY,
						},
					},
					{
						id: 'decide',
						name: `Beslissen ${RUN}`,
						type: 'openregister.set-fields',
						config: { set: { decided: true } },
						exit: true,
					},
				],
				edges: [
					{ id: 'e1', from: 'start', to: 'wait' },
					{ id: 'e2', from: 'wait', to: 'decide' },
				],
			},
		})
		expect(created.ok(), await created.text()).toBeTruthy()
		flowId = String((await created.json()).id)
		const published = await admin.post(`${API}/flows/${flowId}/publish`)
		expect(published.ok(), await published.text()).toBeTruthy()

		const started = await admin.post(`${API}/flow-runs/test`, {
			data: { flowId },
		})
		expect(started.status(), await started.text()).toBe(200)
		const run = await started.json()
		expect(run.status).toBe('suspended')
		runUuid = run.uuid
	})

	test.afterAll(async () => {
		if (flowId) {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin.dispose()
	})

	test('the run page shows the run waiting at that node, and the signal lets it continue', async ({
		page,
	}) => {
		await page.goto(`/apps/openregister${FlowRunPage(runUuid)}`, {
			waitUntil: 'domcontentloaded',
		})

		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Waiting',
			{ timeout: 20_000 },
		)
		const steps = page.getByTestId('run-detail-steps')
		const waiting = steps.locator('li', { hasText: WAIT_NAME })
		await expect(waiting).toBeVisible()
		await expect(waiting.locator('.runSteps__dot--waiting')).toBeVisible()
		await expect(
			steps.locator('li', { hasText: `Beslissen ${RUN}` }),
		).toContainText('Not reached')

		const worker = occ('background-job:list')
			?.split('\n')
			.find((line) => line.includes('FlowRunWorker'))
		const job = worker?.match(/\|\s*(\d+)\s*\|/)?.[1]
		test.skip(
			!job,
			'FlowRunWorker not reachable via occ; a signal parks the run for the worker',
		)

		const signalled = await admin.post(`${API}/flow-run-signals/${KEY}`, {
			data: { decision: 'approved' },
		})
		expect(signalled.status(), await signalled.text()).toBe(200)
		occ(`background-job:execute ${job} --force-execute`)

		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
			{ timeout: 20_000 },
		)
		const decided = steps.locator('li', { hasText: `Beslissen ${RUN}` })
		await expect(decided).not.toContainText('Not reached')
		await expect(decided.locator('.runSteps__dot--ok')).toBeVisible()
	})
})
