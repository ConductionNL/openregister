import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The run page (/apps/openregister/flow-runs/{uuid}): what a failed run says
 * and which actions a finished run offers.
 *
 * The run is a real one, made by a synchronous test run of a flow with a bare
 * `set-fields` step (a draft refuses to publish it, a test run walks it and
 * stops there). The scenario with an empty step log needs a run no engine
 * produces on purpose, so the page's own run request is answered with the real
 * run minus its log; the page is what is under test, not the engine.
 *
 * @e2e flow-and-run-detail-pages::a-failed-run-names-the-step-it-stopped-at
 * @e2e flow-and-run-detail-pages::a-failed-run-without-a-step-log-still-shows-its-error
 * @e2e flow-and-run-detail-pages::resume-is-not-offered-on-a-finished-run
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { FlowRunPage } from '../_page-routes.ts'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

interface Run {
	uuid: string
	status: string
	error?: string | null
	log?: unknown[]
}

test.describe.configure({ mode: 'serial' })

test.describe('the run page', () => {
	let admin: APIRequestContext
	const flowIds: string[] = []
	let failedRun: Run
	let completedRun: Run

	async function createFlow(
		name: string,
		nodes: unknown[],
		edges: unknown[],
		publish: boolean,
	): Promise<string> {
		const created = await admin.post(`${API}/flows`, {
			data: { name: `e2e ${RUN} ${name}`, trigger: 'manual', nodes, edges },
		})
		expect(created.ok(), await created.text()).toBeTruthy()
		const id = String((await created.json()).id)
		flowIds.push(id)
		if (publish) {
			const published = await admin.post(`${API}/flows/${id}/publish`)
			expect(published.ok(), await published.text()).toBeTruthy()
		}
		return id
	}

	async function testRun(flowId: string): Promise<Run> {
		const ran = await admin.post(`${API}/flow-runs/test`, { data: { flowId } })
		expect(ran.status(), await ran.text()).toBe(200)
		return await ran.json()
	}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})

		const failing = await createFlow(
			'failing',
			[
				{ id: 'start', type: 'set-fields', config: {} },
				{ id: 'middle', type: 'openregister.end', config: {} },
			],
			[{ id: 'first', from: 'start', to: 'middle' }],
			false,
		)
		failedRun = await testRun(failing)
		expect(failedRun.status).not.toBe('completed')

		const finishing = await createFlow(
			'finishing',
			[
				{
					id: 'start',
					type: 'openregister.set-fields',
					config: { set: { touched: RUN } },
				},
				{
					id: 'middle',
					type: 'openregister.set-fields',
					config: { set: { second: RUN } },
					exit: true,
				},
			],
			[{ id: 'first', from: 'start', to: 'middle' }],
			true,
		)
		completedRun = await testRun(finishing)
		expect(completedRun.status, JSON.stringify(completedRun)).toBe('completed')
	})

	test.afterAll(async () => {
		for (const id of flowIds) {
			await admin.delete(`${API}/flows/${id}`)
		}
		await admin.dispose()
	})

	test('a failed run names the step it stopped at', async ({ page }) => {
		await page.goto(`/apps/openregister${FlowRunPage(failedRun.uuid)}`, {
			waitUntil: 'domcontentloaded',
		})

		const alert = page.getByTestId('run-detail-failure')
		await expect(alert).toContainText('Stopped at step 1', { timeout: 20_000 })
		await expect(alert).toContainText('set-fields')
	})

	test('a failed run without a step log still shows its error', async ({
		page,
	}) => {
		const error = `Connection refused by ${RUN}`
		// Answer the page's own run request (not /objects, not /retry) with the run minus its log.
		await page.route(
			new RegExp(`/api/v1/flow-runs/${failedRun.uuid}(\\?.*)?$`),
			async (route) => {
				if (route.request().method() !== 'GET') {
					return route.continue()
				}
				const real = await route.fetch()
				const body = await real.json()
				const run = body.results?.[0] ?? body
				Object.assign(run, { status: 'failed', error, log: [] })
				return route.fulfill({ response: real, json: body })
			},
		)

		await page.goto(`/apps/openregister${FlowRunPage(failedRun.uuid)}`, {
			waitUntil: 'domcontentloaded',
		})

		const alert = page.getByTestId('run-detail-failure')
		await expect(alert).toContainText('This run failed', { timeout: 20_000 })
		await expect(alert).toContainText(error)
		await expect(alert).not.toContainText('Stopped at step')
	})

	test('resume is not offered on a finished run', async ({ page }) => {
		await page.goto(`/apps/openregister${FlowRunPage(completedRun.uuid)}`, {
			waitUntil: 'domcontentloaded',
		})

		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
			{ timeout: 20_000 },
		)
		// Retry is the action a finished run does offer, so the page is settled before the absence is read.
		await expect(page.getByTestId('run-detail-retry')).toBeVisible()
		await expect(page.getByTestId('run-detail-resume')).toHaveCount(0)
	})
})
