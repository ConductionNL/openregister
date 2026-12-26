/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DSAR DEADLINES AND DPIA DETECTION, OVER HTTP.
 *
 * Change `dsar-escalation-and-dpia`, task 4.2. The two jobs are started by hand
 * through the operations console (`POST /api/operations/run-now`), so the spec
 * needs no cron and no shell:
 *
 * - DPIA: eleven requests of one type in the window under the default pack
 *   (threshold 10) are all flagged `dpiaRequired`; a second run rewrites none of
 *   them; eleven under a pack without a `dpiaDetection` block stay unflagged.
 * - Breach: a request past its deadline is `breached` with `breachedAt`
 *   stamped, and the stamp does not move on a later write or sweep.
 *
 * Not claimed here: the notifications. They go out through the deferred-event
 * queue, which only cron drains; nothing here guarantees cron runs between two
 * steps. They were walked live on 5 Dec 2026 with cron forced between steps
 * (see the change's tasks.md, 1.2 and 4.2).
 *
 * HERMETIC BY CONSTRUCTION. Every request it creates carries a run id in its
 * subject and is deleted afterwards. It writes no pack.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const CASES = `${API}/objects/data-subject-requests/dataSubjectRequest`
const RUN = Math.random().toString(36).slice(2, 10)
const DAY = 24 * 60 * 60 * 1000

/** An ISO date `days` from now. */
function inDays(days: number): string {
	return new Date(Date.now() + days * DAY).toISOString()
}

/** Start a background job by hand and wait for its run to end. */
async function runJob(admin: APIRequestContext, name: string): Promise<void> {
	const res = await admin.post(`${API}/operations/run-now`, {
		data: { job: `OCA\\OpenRegister\\BackgroundJob\\${name}` },
	})
	expect(res.status(), await res.text()).toBe(202)
	const body = await res.json()
	expect(body.run?.outcome, JSON.stringify(body)).toBe('completed')
}

/** Create one request. */
async function createCase(
	admin: APIRequestContext,
	data: Record<string, unknown>,
): Promise<Record<string, unknown>> {
	const res = await admin.post(CASES, {
		data: {
			status: 'received',
			handler: ADMIN,
			receivedAt: inDays(-3),
			dueAt: inDays(27),
			...data,
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	return res.json()
}

/** Read one request. */
async function readCase(
	admin: APIRequestContext,
	id: string,
): Promise<Record<string, unknown>> {
	const res = await admin.get(`${CASES}/${id}`)
	expect(res.status(), await res.text()).toBe(200)
	return res.json()
}

test.describe.configure({ mode: 'serial' })

test.describe('dsar-escalation-and-dpia over HTTP', () => {
	let admin: APIRequestContext
	const created: string[] = []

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
		for (const id of created) {
			await admin.delete(`${CASES}/${id}`)
		}
		await admin.dispose()
	})

	test('eleven requests of one kind in the window are flagged for a DPIA, once', async () => {
		const ids: string[] = []
		for (let i = 0; i < 11; i++) {
			const one = await createCase(admin, {
				subjectId: `e2e-dpia-${RUN}-${i}`,
				type: 'objection',
				dpiaRequired: false,
			})
			ids.push(String(one.id))
		}
		created.push(...ids)

		await runJob(admin, 'DsarDpiaDetectionJob')

		const first = await Promise.all(ids.map((id) => readCase(admin, id)))
		expect(first.map((c) => c.dpiaRequired)).toEqual(Array(11).fill(true))
		const updated = first.map(
			(c) => (c['@self'] as Record<string, unknown>)?.updated,
		)

		await runJob(admin, 'DsarDpiaDetectionJob')

		const second = await Promise.all(ids.map((id) => readCase(admin, id)))
		expect(
			second.map((c) => (c['@self'] as Record<string, unknown>)?.updated),
			'a flagged request is not written again',
		).toEqual(updated)
	})

	test('under a pack without DPIA detection, the same eleven stay unflagged', async () => {
		const ids: string[] = []
		for (let i = 0; i < 11; i++) {
			const one = await createCase(admin, {
				subjectId: `e2e-dpia-nl-${RUN}-${i}`,
				type: 'objection',
				jurisdiction: 'nl-example',
				dpiaRequired: false,
			})
			ids.push(String(one.id))
		}
		created.push(...ids)

		await runJob(admin, 'DsarDpiaDetectionJob')

		const cases = await Promise.all(ids.map((id) => readCase(admin, id)))
		expect(cases.map((c) => c.dpiaRequired)).toEqual(Array(11).fill(false))
	})

	test('a request past its deadline is breached, and its breach stamp is written once', async () => {
		const breached = await createCase(admin, {
			subjectId: `e2e-breach-${RUN}`,
			type: 'access',
			receivedAt: inDays(-40),
			dueAt: inDays(-2),
		})
		created.push(String(breached.id))
		expect(breached.escalationTier).toBe('breached')
		expect(typeof breached.breachedAt).toBe('string')

		await runJob(admin, 'TemporalCalculationSweepJob')
		const patched = await admin.patch(`${CASES}/${breached.id}`, {
			data: { notes: 'Called the requester.' },
		})
		expect(patched.status(), await patched.text()).toBeLessThan(300)

		const after = await readCase(admin, String(breached.id))
		expect(after.escalationTier).toBe('breached')
		expect(after.breachedAt).toBe(breached.breachedAt)
	})

	test('a request well before its deadline stays on track through a sweep', async () => {
		const onTrack = await createCase(admin, {
			subjectId: `e2e-ontrack-${RUN}`,
			type: 'access',
		})
		created.push(String(onTrack.id))

		await runJob(admin, 'TemporalCalculationSweepJob')

		const after = await readCase(admin, String(onTrack.id))
		expect(after.escalationTier).toBe('on-track')
		expect(after.breachedAt ?? null).toBeNull()
	})
})
