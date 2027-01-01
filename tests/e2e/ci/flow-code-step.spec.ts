/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A flow code step runs in the flow-code-runner ExApp and leaves its trace
 * on the run (flow-code-step-in-a-sidecar task 3.1).
 *
 * Needs a stack with AppAPI and the `flow-code-runner` ExApp registered and
 * answering (`exapps/flow-code-runner`, on a Docker daemon or AppAPI's
 * manual-install daemon). Without it the suite skips, naming why: the
 * refusal itself is covered by the unit tests on the preflight.
 *
 * The test saves a manual flow whose one step upper-cases `naam`, runs it,
 * and reads the run back through `GET /api/flow-runs/{uuid}`: the item comes
 * out upper-cased, and the code step's trace entry carries the source, its
 * SHA-256, the mode, the runner's counts and the line the code logged.
 *
 * @e2e openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { createHash } from 'crypto'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SOURCE = `console.log('hoofdletters ${RUN}'); return { json: { ...item.json, naam: item.json.naam.toUpperCase() } }`

interface TraceEntry {
	transition: string
	type: string
	status: string
	itemsIn: number
	itemsOut: number
	report?: {
		code?: { language: string; mode: string; source: string; sourceHash: string }
		runner?: { itemsIn: number; itemsOut: number; durationMs: number }
		lines?: Array<{ level: string; message: string }>
	}
}

test.describe('flow-code-step-in-a-sidecar: a code step through the runner', () => {
	let admin: APIRequestContext
	let flow = ''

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
		if (flow !== '') {
			await admin.delete(`${API}/flows/${flow}`)
		}
		await admin.dispose()
	})

	test('a code step upper-cases a field and the run keeps what ran', async () => {
		const probe = await admin.post(`${API}/flow-code/test`, {
			data: { source: 'return item', items: [{ naam: 'probe' }] },
		})
		test.skip(
			probe.status() === 503,
			'the flow-code-runner ExApp is not registered or not answering on this stack',
		)
		expect(probe.status(), await probe.text()).toBe(200)

		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `e2e code ${RUN}`,
				enabled: true,
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{
						id: 'code',
						type: 'openregister.code',
						config: { source: SOURCE },
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [
					{ id: 'e1', from: 'start', to: 'code' },
					{ id: 'e2', from: 'code', to: 'end' },
				],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		flow = (await created.json()).uuid

		const res = await admin.post(`${API}/flows/${flow}/run`, {
			data: { sync: true, context: { payload: { naam: `sanne ${RUN}` } } },
		})
		expect(res.status(), await res.text()).toBe(201)
		const run = await res.json()
		expect(['completed', 'stopped']).toContain(run.status)
		expect(
			run.items.map((item: { json: object }) => item.json),
			'the item comes out upper-cased',
		).toEqual([{ naam: `SANNE ${RUN.toUpperCase()}` }])

		const stored = await admin.get(`${API}/flow-runs/${run.uuid}`)
		expect(stored.status(), await stored.text()).toBe(200)
		const trace = (await stored.json()).log as TraceEntry[]
		const step = trace.find((entry) => entry.transition === 'code')
		expect(step, 'the run trace has the code step').toBeTruthy()
		expect(step!.type).toBe('openregister.code')
		expect(step!.status).toBe('completed')
		expect([step!.itemsIn, step!.itemsOut]).toEqual([1, 1])
		expect(step!.report?.code, 'the trace keeps what ran').toEqual({
			language: 'javascript',
			mode: 'perItem',
			source: SOURCE,
			sourceHash: createHash('sha256').update(SOURCE).digest('hex'),
		})
		expect(step!.report?.runner?.itemsOut).toBe(1)
		expect(
			step!.report?.lines?.map((line) => line.message),
			'the line the code logged',
		).toContain(`hoofdletters ${RUN}`)
	})
})
