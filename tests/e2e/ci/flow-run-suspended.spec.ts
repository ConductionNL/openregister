import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A run that waits: what its run page shows.
 *
 * A flow start -> wait 2 days -> end is run inline. The wait step pauses the
 * run; the run page then reads Waiting, says when it wakes up, offers Resume,
 * and shows the run standing on the wait step with the step after it not
 * reached.
 *
 * @e2e flow-runs::a-suspended-run-stays-where-it-was
 *
 * HERMETIC BY CONSTRUCTION. It creates its own flow and removes it. It needs
 * no `occ` and no worker: the run is started with `sync`, so it has already
 * paused when the page opens.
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
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

test.describe('a run that waits', () => {
	let admin: APIRequestContext
	let flowId = ''
	let runUuid = ''
	let resumeAt = ''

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
				name: `Wacht ${RUN}`,
				description: 'Created by the flow-run-suspended e2e spec.',
				trigger: 'manual',
				enabled: true,
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{
						id: 'pause',
						type: 'openregister.wait',
						config: { for: '2 days' },
					},
					{ id: 'after', type: 'openregister.end', config: {} },
				],
				edges: [
					{ id: 'e1', from: 'start', to: 'pause' },
					{ id: 'e2', from: 'pause', to: 'after' },
				],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		flowId = String((await created.json()).id)

		const run = await admin.post(`${API}/flows/${flowId}/run`, {
			data: { sync: true },
		})
		expect(run.status(), await run.text()).toBeLessThan(300)
		const body = await run.json()
		runUuid = String(body.uuid)
		resumeAt = String(body.resumeAt ?? '')
	})

	test.afterAll(async () => {
		if (flowId !== '') {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin.dispose()
	})

	test('the run page reads Waiting, says when it wakes up and stands on the wait step', async ({
		page,
	}) => {
		await page.goto(`${APP}/flow-runs/${runUuid}`, {
			waitUntil: 'domcontentloaded',
		})
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}

		await expect(page.getByTestId('run-detail-title')).toContainText(
			`Wacht ${RUN}`,
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('run-detail-status')).toHaveText('Waiting')

		// resumeAt is set, about two days on, and the page says so.
		expect(resumeAt).not.toBe('')
		const wakes = new Date(resumeAt).getTime() - Date.now()
		expect(wakes).toBeGreaterThan(47 * 60 * 60 * 1000)
		expect(wakes).toBeLessThan(49 * 60 * 60 * 1000)
		const wakesUp = page.locator('dt', { hasText: 'Wakes up at' })
		await expect(wakesUp).toBeVisible()
		await expect(
			wakesUp.locator('xpath=following-sibling::dd[1]'),
		).not.toHaveText('')

		// A waiting run can be woken by hand; a finished one could not.
		await expect(page.getByTestId('run-detail-resume')).toBeVisible()

		// The marking has not moved past the wait: that step waits, the step after it was never reached.
		const steps = page.getByTestId('run-detail-steps')
		const pause = steps
			.locator('li')
			.filter({ has: page.locator('strong', { hasText: /^Wait$/ }) })
		const after = steps
			.locator('li')
			.filter({ has: page.locator('strong', { hasText: /^End$/ }) })
		await expect(pause).toContainText('Waiting')
		await expect(after).toContainText('Not reached')
		await expect(after).toHaveClass(/runSteps__row--skipped/)
	})
})
