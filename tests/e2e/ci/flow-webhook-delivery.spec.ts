/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A WEBHOOK THAT ANSWERS ITS CALLER, OVER REAL HTTP.
 *
 * Change `flow-parity-mapping-and-webhooks`, tasks 4.5 and 5.4. The spec creates
 * a synchronous flow whose webhook trigger declares a response, publishes it and
 * calls its public address the way another system would: once signed (the answer
 * carries the declared status, header and the item as body), once unsigned (refused,
 * and no run is created), and once against a trigger that declared nothing, which
 * must refuse an unsigned call: the default is the signature, never `none`.
 *
 * It also calls a trigger that declares the shared secret (`secret`): without
 * the secret the answer is 401 and no run exists; with it the flow reads the id
 * from the path it was called on (`context.request.segments`) and answers it.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own flows and deletes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { createHmac } from 'node:crypto'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const BODY = JSON.stringify({ order: `A-${RUN}`, amount: 125 })

interface Issued {
	address: string
	secret: string
}

/** Create, publish and return a webhook flow with the given trigger config. */
async function hookFlow(
	admin: APIRequestContext,
	name: string,
	mode: string,
	config: Record<string, unknown>,
): Promise<{ id: string; hook: Issued }> {
	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			enabled: true,
			executionMode: mode,
			nodes: [
				{
					id: 'hook',
					type: 'openregister.trigger-webhook',
					config: { runAs: ADMIN, ...config },
				},
				{ id: 'end', type: 'openregister.end', config: {} },
			],
			edges: [{ id: 'e1', from: 'hook', to: 'end' }],
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const flow = await created.json()
	const published = await admin.post(`${API}/flows/${flow.uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)

	return { id: flow.uuid, hook: flow.webhookSecrets.hook }
}

/** Count the runs of one flow. */
async function runCount(admin: APIRequestContext, flowId: string): Promise<number> {
	const res = await admin.get(`${API}/flow-runs?flowId=${flowId}`)
	expect(res.status(), await res.text()).toBe(200)
	const data = await res.json()
	const list = Array.isArray(data) ? data : (data.results ?? data.runs ?? [])
	return list.length
}

test.describe.configure({ mode: 'serial' })

test.describe('flow-parity-mapping-and-webhooks: a webhook answers its caller', () => {
	let admin: APIRequestContext
	let anonymous: APIRequestContext
	const flows: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		anonymous = await pwRequest.newContext({ baseURL: BASE })
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`)
		}
		await admin.dispose()
		await anonymous.dispose()
	})

	test('an asynchronous flow that declares a response is refused at save', async () => {
		const res = await admin.post(`${API}/flows`, {
			data: {
				name: `e2e-hook-async-${RUN}`,
				executionMode: 'async',
				nodes: [
					{
						id: 'hook',
						type: 'openregister.trigger-webhook',
						config: { runAs: ADMIN, response: { status: 200 } },
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [{ id: 'e1', from: 'hook', to: 'end' }],
			},
		})
		expect(res.status()).toBe(400)
		expect(await res.text()).toContain('runs asynchronously')
	})

	test('a signed call receives the declared status, header and the item', async () => {
		const flow = await hookFlow(admin, `e2e-hook-answer-${RUN}`, 'sync', {
			response: {
				status: 201,
				headers: { 'X-Order': `A-${RUN}` },
				body: { var: 'json' },
			},
		})
		flows.push(flow.id)
		const signature =
			'sha256='
			+ createHmac('sha256', flow.hook.secret).update(BODY).digest('hex')

		const res = await anonymous.post(`${flow.hook.address}/orders/A-${RUN}`, {
			headers: {
				'Content-Type': 'application/json',
				'X-OpenRegister-Signature': signature,
			},
			data: BODY,
		})

		expect(res.status()).toBe(201)
		expect(res.headers()['x-order']).toBe(`A-${RUN}`)
		expect(await res.json()).toEqual({ order: `A-${RUN}`, amount: 125 })

		const unsigned = await anonymous.post(flow.hook.address, {
			headers: { 'Content-Type': 'application/json' },
			data: BODY,
		})
		expect(unsigned.status()).toBe(404)
		expect(await runCount(admin, flow.id)).toBe(1)
	})

	test('a shared-secret trigger refuses a call without the secret with 401, and binds the path for a call with it', async () => {
		const flow = await hookFlow(admin, `e2e-hook-secret-${RUN}`, 'sync', {
			authentication: 'secret',
			response: { status: 200, body: { var: 'context.request.segments.1' } },
		})
		flows.push(flow.id)

		const refused = await anonymous.post(
			`${flow.hook.address}/orders/A-${RUN}`,
			{ headers: { 'Content-Type': 'application/json' }, data: BODY },
		)
		expect(refused.status()).toBe(401)
		expect(await runCount(admin, flow.id)).toBe(0)

		const answered = await anonymous.post(
			`${flow.hook.address}/orders/A-${RUN}`,
			{
				headers: {
					'Content-Type': 'application/json',
					'X-OpenRegister-Secret': flow.hook.secret,
				},
				data: BODY,
			},
		)
		expect(answered.status()).toBe(200)
		expect(await answered.json()).toBe(`A-${RUN}`)
		expect(await runCount(admin, flow.id)).toBe(1)
	})

	test('a trigger that declares no method refuses an unsigned call', async () => {
		const flow = await hookFlow(admin, `e2e-hook-default-${RUN}`, 'async', {})
		flows.push(flow.id)

		const res = await anonymous.post(flow.hook.address, {
			headers: { 'Content-Type': 'application/json' },
			data: BODY,
		})

		expect(res.status()).toBe(404)
		expect(await runCount(admin, flow.id)).toBe(0)
	})
})
