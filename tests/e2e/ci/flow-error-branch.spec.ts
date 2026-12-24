import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * flow-error-branch-and-step-retry 2.2: a step that keeps failing is tried
 * three times (`retry.attempts: 2`), then its item leaves through the node's
 * `error` output and the error branch writes a note.
 *
 * The task names an HTTP step to an unreachable host. OpenRegister's own node
 * catalogue has no HTTP node (that is openconnector's), so the failing step is
 * an object write refused by validation: deterministic, side-effect free, and
 * failing the same way on every try, which is what a retry test needs.
 *
 * A retry suspends the run until its delay has passed and the run worker picks
 * it up again, so the spec drives `/cron.php` (background jobs in ajax mode)
 * while it waits. That worker runs at most once a minute, so the spec takes
 * two to three minutes.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-error-branch-and-step-retry/specs/flow-engine/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

interface LogEntry {
	transition?: string
	status?: string
	attempt?: number
	outcome?: string
	itemsBranched?: number
}

test.describe.configure({ mode: 'serial' })

test.describe('a failing step retries, then takes its error branch', () => {
	test.setTimeout(420_000)

	let admin: APIRequestContext
	let registerId = 0
	let strictSchema = 0
	let noteSchema = 0
	let flowId = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})

		const strict = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e strikt ${RUN}`,
				slug: `e2e-strikt-${RUN}`,
				required: ['verplicht'],
				properties: { verplicht: { type: 'string' } },
			},
		})
		expect(strict.ok(), await strict.text()).toBeTruthy()
		strictSchema = Number((await strict.json()).id)

		const note = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e notitie ${RUN}`,
				slug: `e2e-notitie-${RUN}`,
				properties: {
					bericht: { type: 'string' },
					stap: { type: 'string' },
				},
			},
		})
		expect(note.ok(), await note.text()).toBeTruthy()
		noteSchema = Number((await note.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e flow errors ${RUN}`,
				slug: `e2e-flow-errors-${RUN}`,
				schemas: [strictSchema, noteSchema],
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = Number((await register.json()).id)
	})

	test.afterAll(async () => {
		if (flowId !== '') {
			await admin.delete(`${API}/flows/${flowId}`).catch(() => undefined)
		}
		const notes = await admin.get(`${API}/objects/${registerId}/${noteSchema}`)
		for (const row of notes.ok() ? ((await notes.json()).results ?? []) : []) {
			await admin
				.delete(`${API}/objects/${registerId}/${noteSchema}/${row.id}`)
				.catch(() => undefined)
		}
		await admin.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		await admin.delete(`${API}/schemas/${strictSchema}`).catch(() => undefined)
		await admin.delete(`${API}/schemas/${noteSchema}`).catch(() => undefined)
		await admin.dispose()
	})

	test('three attempts in the trace, then the error branch writes the note', async () => {
		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `e2e error branch ${RUN}`,
				enabled: true,
				executionMode: 'sync',
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{
						id: 'strict',
						type: 'openregister.object-write',
						config: {
							operation: 'create',
							register: String(registerId),
							schema: String(strictSchema),
							fields: { anders: 'x' },
						},
						retry: { attempts: 2, delaySeconds: 1 },
						onError: 'branch',
					},
					{
						id: 'note',
						type: 'openregister.object-write',
						config: {
							operation: 'create',
							register: String(registerId),
							schema: String(noteSchema),
							fields: {
								bericht: `fout opgevangen ${RUN}`,
								stap: 'strict',
							},
						},
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [
					{ id: 'e1', from: 'start', to: 'strict' },
					{ id: 'e2', from: 'strict', to: 'end' },
					{ id: 'e3', from: 'strict', fromExit: 'error', to: 'note' },
					{ id: 'e4', from: 'note', to: 'end' },
				],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		flowId = (await created.json()).uuid
		const published = await admin.post(`${API}/flows/${flowId}/publish`)
		expect(published.status(), await published.text()).toBeLessThan(300)

		const started = await admin.post(`${API}/flows/${flowId}/run`, { data: {} })
		expect(started.status(), await started.text()).toBeLessThan(300)
		const runId = (await started.json()).uuid

		let run: { status?: string; log?: LogEntry[] } = {}
		// The worker that resumes a suspended run is a once-a-minute job, so each
		// retry waits about a minute whatever its delay: allow three of them.
		const deadline = Date.now() + 360_000
		while (Date.now() < deadline) {
			await admin.get('/cron.php')
			const res = await admin.get(`${API}/flow-runs/${runId}`)
			expect(res.ok(), await res.text()).toBeTruthy()
			run = await res.json()
			if (
				['completed', 'stopped', 'failed', 'dead_letter'].includes(
					String(run.status),
				)
			) {
				break
			}
			await new Promise((resolve) => setTimeout(resolve, 3_000))
		}

		const tries = (run.log ?? []).filter(
			(entry) => entry.transition === 'strict' && entry.status === 'failed',
		)
		expect(
			tries.map((entry) => entry.attempt),
			JSON.stringify(run.log),
		).toEqual([1, 2, 3])
		expect(tries.map((entry) => entry.outcome)).toEqual([
			'retrying',
			'retrying',
			'branched',
		])
		expect(run.status, 'the error branch ends the run normally').not.toBe(
			'failed',
		)
		expect(
			(run.log ?? []).some(
				(entry) =>
					entry.transition === 'note' && entry.status === 'completed',
			),
		).toBe(true)

		const notes = await admin.get(`${API}/objects/${registerId}/${noteSchema}`)
		expect(notes.ok(), await notes.text()).toBeTruthy()
		const written = ((await notes.json()).results ?? []).filter(
			(row: { bericht?: string }) => row.bericht === `fout opgevangen ${RUN}`,
		)
		expect(written).toHaveLength(1)

		const strictRows = await admin.get(
			`${API}/objects/${registerId}/${strictSchema}`,
		)
		expect(
			((await strictRows.json()).results ?? []).length,
			'the refused write stored nothing',
		).toBe(0)
	})
})
