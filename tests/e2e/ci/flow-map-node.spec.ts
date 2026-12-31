/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FLOW RESHAPES ITS ITEMS WITH A STORED MAPPING, OVER HTTP.
 *
 * Change `flow-parity-mapping-and-webhooks`, tasks 2.1-2.4 through the API
 * (7.1): a manual flow `trigger -> openregister.map -> end` run inline turns
 * `{order, amount}` into the mapping's `{reference, total}`; the same flow
 * naming a mapping that does not exist ends `failed`, names the identifier and
 * never reaches its end with the items unchanged.
 *
 * The write-file step (6.4) is here too: it saves a file from the item on a
 * real object. Like every upload it needs files_antivirus with a working
 * scanner: with one the file is on the object, without one the run fails
 * naming files_antivirus and nothing is written. A finished run without the
 * file is the one outcome that fails the spec.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own mapping, register, schema,
 * object and flows and deletes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SLUG = `e2e-map-${RUN}`

/** Create a manual flow whose one step maps with `mapping`, and return its uuid. */
async function mapFlow(admin: APIRequestContext, mapping: string): Promise<string> {
	const res = await admin.post(`${API}/flows`, {
		data: {
			name: `e2e map ${mapping}`,
			enabled: true,
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				{ id: 'map', type: 'openregister.map', config: { mapping } },
				{ id: 'end', type: 'openregister.end', config: {} },
			],
			edges: [
				{ id: 'e1', from: 'start', to: 'map' },
				{ id: 'e2', from: 'map', to: 'end' },
			],
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	return (await res.json()).uuid
}

test.describe.configure({ mode: 'serial' })

test.describe('flow-parity-mapping-and-webhooks: the map step over HTTP', () => {
	let admin: APIRequestContext
	let mappingId = ''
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
		const res = await admin.post(`${API}/mappings`, {
			data: {
				name: `e2e map ${RUN}`,
				slug: SLUG,
				mapping: { reference: '{{ order }}', total: '{{ amount }}' },
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		mappingId = String((await res.json()).id)
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`)
		}
		if (mappingId !== '') {
			await admin.delete(`${API}/mappings/${mappingId}`)
		}
		await admin.dispose()
	})

	test('a run maps each item through the stored mapping', async () => {
		const flow = await mapFlow(admin, SLUG)
		flows.push(flow)

		const res = await admin.post(`${API}/flows/${flow}/run`, {
			data: {
				sync: true,
				context: { payload: { order: `A-${RUN}`, amount: 12 } },
			},
		})
		expect(res.status(), await res.text()).toBe(201)
		const run = await res.json()

		expect(['completed', 'stopped']).toContain(run.status)
		expect(run.items.map((item: { json: object }) => item.json)).toEqual([
			{ reference: `A-${RUN}`, total: '12' },
		])
	})

	test('a mapping that does not exist fails the run, naming it, and the items do not pass through', async () => {
		const missing = `e2e-no-such-mapping-${RUN}`
		const flow = await mapFlow(admin, missing)
		flows.push(flow)

		const res = await admin.post(`${API}/flows/${flow}/run`, {
			data: { sync: true, context: { payload: { order: `A-${RUN}` } } },
		})
		const run = await res.json()

		expect(run.status).toBe('failed')
		expect(String(run.error)).toContain(missing)
		expect(run.marking?.end).toBeUndefined()
	})

	test('a write-file step saves the item as a file on the object, or fails without a malware scanner', async () => {
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e wf ${RUN}`,
				slug: `e2e-wf-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		const schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e wf ${RUN}`,
				slug: `e2e-wf-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		const registerId = (await register.json()).id
		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Order A-${RUN}` },
		})
		expect(object.status(), await object.text()).toBeLessThan(300)
		const objectId = (await object.json()).id

		try {
			const created = await admin.post(`${API}/flows`, {
				data: {
					name: `e2e write-file ${RUN}`,
					enabled: true,
					nodes: [
						{
							id: 'start',
							type: 'openregister.trigger-manual',
							config: {},
						},
						{
							id: 'write',
							type: 'openregister.write-file',
							config: {
								fileName: 'receipt-{{ order }}.txt',
								content: 'Paid {{ amount }}',
								uuid: objectId,
							},
						},
						{ id: 'end', type: 'openregister.end', config: {} },
					],
					edges: [
						{ id: 'e1', from: 'start', to: 'write' },
						{ id: 'e2', from: 'write', to: 'end' },
					],
				},
			})
			expect(created.status(), await created.text()).toBeLessThan(300)
			const flow = (await created.json()).uuid
			flows.push(flow)

			const res = await admin.post(`${API}/flows/${flow}/run`, {
				data: {
					sync: true,
					context: { payload: { order: `A-${RUN}`, amount: 125 } },
				},
			})
			const run = await res.json()
			const files = JSON.stringify(
				await (
					await admin.get(
						`${API}/objects/${registerId}/${schemaId}/${objectId}/files`,
					)
				).json(),
			)

			// With a working scanner the file is written; without one the step
			// fails naming files_antivirus. Never a finished run without the file.
			if (run.status === 'failed') {
				expect(String(run.error)).toContain('files_antivirus')
				expect(files).not.toContain(`receipt-A-${RUN}.txt`)
			} else {
				expect(['completed', 'stopped']).toContain(run.status)
				expect(run.items[0].json.writtenFile.name).toBe(
					`receipt-A-${RUN}.txt`,
				)
				expect(files).toContain(`receipt-A-${RUN}.txt`)
			}
		} finally {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
			await admin.delete(`${API}/schemas/${schemaId}`)
			await admin.delete(`${API}/registers/${registerId}`)
		}
	})
})
