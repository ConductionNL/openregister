import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A finished task offers nothing: once a task is completed its page shows no
 * Claim, Complete or Comment control, and the list row names no verb in `can`.
 *
 * @e2e flow-tasks::a-finished-task-offers-nothing
 *
 * HERMETIC BY CONSTRUCTION. It creates its own flow and removes it.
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

let admin: APIRequestContext
let flowId = ''

test.describe('a finished task offers nothing', () => {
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
	})

	test.afterAll(async () => {
		if (flowId) {
			await admin.delete(`${API}/flows/${flowId}`).catch(() => undefined)
		}
		await admin.dispose()
	})

	test('after completing, the task page shows no claim, complete or comment control', async ({
		page,
	}) => {
		const title = `Afgerond ${RUN}`
		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `Finished ${RUN}`,
				description:
					'Created by the flow-task-finished-offers-nothing e2e spec.',
				trigger: 'manual',
				enabled: true,
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{
						id: 'ask',
						type: 'openregister.user-task',
						label: 'Beoordeel',
						config: { title, assignee: { type: 'user', id: ADMIN } },
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [
					{ id: 'e1', from: 'start', to: 'ask' },
					{ id: 'e2', from: 'ask', to: 'end' },
				],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		flowId = String((await created.json()).id)
		const published = await admin.post(`${API}/flows/${flowId}/publish`, {
			data: {},
		})
		expect(published.status(), await published.text()).toBeLessThan(300)
		const started = await admin.post(`${API}/flows/${flowId}/run`, {
			data: { sync: true },
		})
		expect(started.status(), await started.text()).toBeLessThan(300)
		const startedBody = await started.json()
		expect(startedBody.status, JSON.stringify(startedBody)).toBe('suspended')
		const runUuid = String(startedBody.uuid)
		const tasks = (
			await (await admin.get(`${API}/flow-tasks?runUuid=${runUuid}`)).json()
		).results
		expect(tasks).toHaveLength(1)
		const uuid = String(tasks[0].uuid)

		await page.goto(`${APP}/flow-tasks/${uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('task-title')).toContainText(title, {
			timeout: 30_000,
		})
		for (const dialog of await page.getByRole('dialog').all()) {
			await dialog.getByRole('button', { name: 'Close' }).first().click()
		}
		// Open: the assignee is offered the answer.
		await expect(page.getByTestId('task-complete').first()).toBeVisible()

		await page.getByTestId('task-complete').first().click()
		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})

		// Finished: nothing is offered, on the page and in the list row.
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
		await expect(page.getByTestId('task-claim')).toHaveCount(0)
		await expect(page.getByTestId('task-comment')).toHaveCount(0)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
		await expect(page.getByTestId('task-claim')).toHaveCount(0)

		const row = (
			await (await admin.get(`${API}/flow-tasks?runUuid=${runUuid}`)).json()
		).results[0]
		expect(row.can ?? []).toEqual([])
	})
})
