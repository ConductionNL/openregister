/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task raised about a case: its page names the case it is about.
 *
 * @e2e flow-tasks::a-task-page
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema, flow and case
 * and removes them.
 */

import type { APIRequestContext } from '@playwright/test'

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
const CASE_TITLE = `Zaak ${RUN}`

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('a task raised about a case', () => {
	let admin: APIRequestContext
	let registerId = 0
	let schemaId = 0
	let flowId = ''
	let caseId = ''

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
		const register = await admin.post(`${API}/registers`, {
			data: { slug: `e2e-tp-${RUN}`, title: `E2E task page ${RUN}` },
		})
		expect(register.status(), await register.text()).toBeLessThanOrEqual(201)
		registerId = (await register.json()).id
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				slug: `e2e-case-${RUN}`,
				title: `E2E case ${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThanOrEqual(201)
		schemaId = (await schema.json()).id
		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				slug: `e2e-tp-${RUN}`,
				title: `E2E task page ${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(linked.status(), await linked.text()).toBe(200)

		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `e2e task page ${RUN}`,
				description: 'Created by flow-task-subject-page.spec.ts',
				enabled: true,
				executionMode: 'sync',
				nodes: [
					{
						id: 'created',
						type: 'openregister.trigger-object',
						config: {
							event: 'object.created',
							register: String(registerId),
							schema: String(schemaId),
						},
					},
					{
						id: 'ask',
						type: 'openregister.user-task',
						label: 'Beoordeel zaak',
						config: {
							title: `Beoordeel ${CASE_TITLE}`,
							assignee: { type: 'user', id: ADMIN },
						},
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [
					{ id: 'a', from: 'created', to: 'ask' },
					{ id: 'b', from: 'ask', to: 'end' },
				],
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		flowId = String((await created.json()).id)
		const published = await admin.post(`${API}/flows/${flowId}/publish`, {
			data: {},
		})
		expect(published.status(), await published.text()).toBe(200)
	})

	test.afterAll(async () => {
		if (flowId) {
			await admin.delete(`${API}/flows/${flowId}`).catch(() => undefined)
		}
		if (caseId) {
			await admin
				.delete(`${API}/objects/${registerId}/${schemaId}/${caseId}`)
				.catch(() => undefined)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		}
		if (registerId) {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	test('the task page names the case it is about', async ({ page }) => {
		const res = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: CASE_TITLE },
		})
		expect(res.status(), await res.text()).toBeLessThanOrEqual(201)
		const body = await res.json()
		caseId = String(body.id ?? body['@self']?.id ?? body.uuid ?? '')
		expect(caseId, 'the created case has an id').not.toBe('')

		const runs = (
			(await (await admin.get(`${API}/flow-runs?limit=200`)).json())
				.results as Array<Record<string, any>>
		).filter((run) => run.flowId === flowId && run.subjectUuid === caseId)
		expect(runs, 'creating the case started one run').toHaveLength(1)
		const tasks = (
			await (
				await admin.get(`${API}/flow-tasks?runUuid=${runs[0].uuid}`)
			).json()
		).results
		expect(tasks).toHaveLength(1)
		const uuid = String(tasks[0].uuid)

		await page.goto(`${APP}/flow-tasks/${uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('task-title')).toContainText(CASE_TITLE, {
			timeout: 30_000,
		})
		// The page names the case the task is about.
		await expect(page.getByTestId('task-subject-link')).toContainText(CASE_TITLE)
	})
})
