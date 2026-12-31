/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Parallel paths and waits, run as drawn, over the live HTTP API.
 *
 * A flow with a split into two paths, a node that waits for both (`join:
 * true`) and an await-signal step after it is authored through
 * `POST /api/flows` and run through the synchronous test endpoint
 * (`POST /api/flow-runs/test`). The walk must run both paths, pass the join
 * once, and stop at the wait: the run is `suspended` and the step after the
 * wait has not run. A signal addressed by its correlation key
 * (`POST /api/flow-run-signals/{key}`) answers the wait; the background worker
 * then walks the run to its end, and the run page (`GET /api/flow-runs/{uuid}`)
 * shows it completed with both paths' fields and the signal's payload.
 *
 * The worker half drives `occ background-job:execute` through the dev
 * container, like flow-user-task.spec.ts, and SKIPS loudly where occ is not
 * reachable.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-person-draws-parallel-paths-and-waits-in-the-flow-editor-and-the-flow-runs-as-drawn
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { execSync } from 'node:child_process'
import { resolveContainer } from '../base-url.ts'

const API = '/index.php/apps/openregister/api'
const JSON_HEADERS = {
	'Content-Type': 'application/json',
	Accept: 'application/json',
}
const RUN_ID = `e2e-parallel-${Date.now().toString(36)}`
const ADMIN = process.env.NEXTCLOUD_ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS =
	process.env.NEXTCLOUD_ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const NO_SESSION = { cookies: [], origins: [] }
const ADMIN_HEADERS = {
	'OCS-APIRequest': 'true',
	Accept: 'application/json',
	Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
}

test.use({ storageState: NO_SESSION, extraHTTPHeaders: ADMIN_HEADERS })
test.describe.configure({ mode: 'serial' })

const CONTAINER = resolveContainer()

function occ(args: string): string {
	if (CONTAINER === null) {
		throw new Error('NC_CONTAINER is not set; refusing to guess a container.')
	}
	return execSync(`docker exec -u www-data ${CONTAINER} php occ ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/** The FlowRunWorker's background-job id. Null when occ is unreachable. */
function runWorkerJobId(): string | null {
	try {
		const line = occ('background-job:list')
			.split('\n')
			.find((l) => l.includes('FlowRunWorker'))
		return line ? (line.match(/\|\s*(\d+)\s*\|/)?.[1] ?? null) : null
	} catch {
		return null
	}
}

function setFields(
	id: string,
	set: Record<string, unknown>,
): Record<string, unknown> {
	return {
		id,
		type: 'openregister.set-fields',
		config: { set },
		position: { x: 0, y: 0 },
	}
}

async function readRun(request: APIRequestContext, uuid: string) {
	const resp = await request.get(`${API}/flow-runs/${uuid}`)
	expect(resp.status(), await resp.text()).toBe(200)
	return resp.json()
}

/** The node ids the run's log names as having run. */
function ranNodes(run: {
	log?: Array<{ transition?: string; status?: string }>
}): string[] {
	return (run.log ?? [])
		.filter((entry) => entry.status !== 'suspended')
		.map((entry) => String(entry.transition))
}

test.describe('flow-designer-parallel-paths-and-waits: a drawn split, join and wait run as drawn', () => {
	let flowId = ''
	const correlationKey = `${RUN_ID}-go`

	test.afterAll(async ({ request }) => {
		if (flowId) {
			await request.delete(`${API}/flows/${flowId}`)
		}
	})

	test('the run passes both paths and the join, then waits; the signal finishes it', async ({
		request,
	}) => {
		const created = await request.post(`${API}/flows`, {
			headers: JSON_HEADERS,
			data: {
				name: `${RUN_ID} split join wait`,
				description:
					'Created by the flow-parallel-paths-and-waits e2e suite.',
				trigger: 'manual',
				enabled: true,
				nodes: [
					{
						id: 'split',
						type: 'openregister.merge',
						config: {},
						position: { x: 0, y: 0 },
					},
					setFields('budget', { budgetChecked: true }),
					setFields('permit', { permitChecked: true }),
					{
						id: 'decide',
						type: 'openregister.merge',
						config: { mode: 'mergeByKey', key: 'name' },
						join: true,
						position: { x: 0, y: 0 },
					},
					{
						id: 'wait',
						type: 'openregister.await-signal',
						config: {
							question: 'Go ahead?',
							signalKey: 'goAhead',
							correlationKey,
						},
						position: { x: 0, y: 0 },
					},
					setFields('done', { finished: true }),
				],
				edges: [
					{ id: 'e1', from: 'split', to: 'budget' },
					{ id: 'e2', from: 'split', to: 'permit' },
					{ id: 'e3', from: 'budget', to: 'decide' },
					{ id: 'e4', from: 'permit', to: 'decide' },
					{ id: 'e5', from: 'decide', to: 'wait' },
					{ id: 'e6', from: 'wait', to: 'done' },
				],
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		flowId = (await created.json()).uuid

		const started = await request.post(`${API}/flow-runs/test`, {
			headers: JSON_HEADERS,
			data: { flowId, seedItems: [{ json: { name: 'Aanvraag 12' } }] },
		})
		expect(started.status(), await started.text()).toBe(200)
		const run = await started.json()

		expect(run.status, 'the wait holds the run').toBe('suspended')
		const before = ranNodes(await readRun(request, run.uuid))
		expect(before, 'both paths ran before the wait').toEqual(
			expect.arrayContaining(['budget', 'permit', 'decide']),
		)
		expect(
			before.filter((node) => node === 'decide'),
			'the join ran once, after both paths',
		).toHaveLength(1)
		expect(before.indexOf('decide')).toBeGreaterThan(
			Math.max(before.indexOf('budget'), before.indexOf('permit')),
		)
		expect(before, 'nothing after the wait ran').not.toContain('done')

		const job = runWorkerJobId()
		test.skip(
			job === null,
			'FlowRunWorker not reachable via occ; a signal parks the run for the worker',
		)

		const signalled = await request.post(
			`${API}/flow-run-signals/${correlationKey}`,
			{
				headers: JSON_HEADERS,
				data: { decision: 'approved', by: 'e2e' },
			},
		)
		expect(signalled.status(), await signalled.text()).toBe(200)
		occ(`background-job:execute ${job} --force-execute`)

		const after = await readRun(request, run.uuid)
		expect(after.status, 'the signal let the run reach its end').toBe(
			'completed',
		)
		expect(ranNodes(after)).toContain('done')
		const item = (after.items ?? [])[0]?.json ?? {}
		expect(item.budgetChecked, 'the budget path reached the end').toBe(true)
		expect(item.permitChecked, 'the permit path reached the end').toBe(true)
		expect(item.finished).toBe(true)
		expect(item.goAhead?.decision, 'the wait holds the signal').toBe('approved')
	})
})
