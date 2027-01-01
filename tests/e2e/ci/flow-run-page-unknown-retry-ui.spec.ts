import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The run page (/apps/openregister/flow-runs/{uuid}): an address nobody owns,
 * and Retry on a finished run.
 *
 * The run is a real one, made by a synchronous test run of a flow with a bare
 * `set-fields` step (a draft refuses to publish it, a test run walks it and
 * stops there). The scenario with an empty step log needs a run no engine
 * produces on purpose, so the page's own run request is answered with the real
 * run minus its log; the page is what is under test, not the engine.
 *
 * @e2e flow-and-run-detail-pages::an-unknown-run-says-so
 * @e2e flow-and-run-detail-pages::retry-opens-the-new-run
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

test.describe('the run page addresses', () => {
	let admin: APIRequestContext
	const flowIds: string[] = []
	let failedRun: Run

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
		failedRun = await testRun(finishing)
		expect(failedRun.status, JSON.stringify(failedRun)).toBe('completed')
	})

	test.afterAll(async () => {
		for (const id of flowIds) {
			await admin.delete(`${API}/flows/${id}`)
		}
		await admin.dispose()
	})

	test('an unknown run says so', async ({ page }) => {
		const unknown = '00000000-0000-4000-8000-000000000000'
		const address = `/apps/openregister${FlowRunPage(unknown)}`
		await page.goto(address, { waitUntil: 'domcontentloaded' })

		await expect(page.getByText('No such run')).toBeVisible({ timeout: 20_000 })
		expect(new URL(page.url()).pathname).toBe(address)
	})

	test('retry opens the new run', async ({ page }) => {
		// A published flow is needed for a retry to back a new run, and the engine will not fail one on demand,
		// so the page's own run request reads as failed; the retry request and the new run are real.
		await page.route(
			new RegExp(`/api/v1/flow-runs/${failedRun.uuid}(\\?.*)?$`),
			async (route) => {
				if (route.request().method() !== 'GET') {
					return route.continue()
				}
				const real = await route.fetch()
				const body = await real.json()
				Object.assign(body.results?.[0] ?? body, {
					status: 'failed',
					error: 'Boom',
				})
				return route.fulfill({ response: real, json: body })
			},
		)
		await page.goto(`/apps/openregister${FlowRunPage(failedRun.uuid)}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-retry')).toBeVisible({
			timeout: 20_000,
		})
		// The first-run setup wizard opens over the page and would take the click; it is optional.
		await page
			.getByRole('dialog')
			.getByRole('button', { name: 'Cancel' })
			.click({ timeout: 5000 })
			.catch(() => undefined)
		await page.getByTestId('run-detail-retry').click()

		await expect(page).not.toHaveURL(new RegExp(failedRun.uuid), {
			timeout: 20_000,
		})
		await expect(page).toHaveURL(/\/flow-runs\/[0-9a-f-]{36}$/)
		await expect(page.getByTestId('run-detail-title')).toBeVisible()
	})
})
