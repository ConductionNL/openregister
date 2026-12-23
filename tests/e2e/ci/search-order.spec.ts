/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE LIST COMES BACK IN THE ORDER `_order` NAMES, IN EVERY FORM IT CAN BE WRITTEN.
 *
 * @e2e zoeken-filteren::multi-field-sort
 * @e2e zoeken-filteren::sort-by-metadata-field-using-self-prefix
 * @e2e zoeken-filteren::sort-direction-is-expressed-with-order
 * @e2e zoeken-filteren::every-form-of-order-orders-the-same
 *
 * The register, schema and every object are made through the API under a
 * per-run slug and removed in afterAll. The objects are created a little over a
 * second apart so their creation order is a real order, and their `status` and
 * `aanmaak` values are chosen so no two orderings coincide: an ignored `_order`
 * (which answers the creation order) and a wrongly applied direction both turn
 * a test red.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
// Letters only, so the run id never reads as a number or a date.
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const created: string[] = []

/** The titles of one ordered list, in the order the answer gives them. */
async function ordered(query: string): Promise<string> {
	const res = await api.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=100&${query}`,
	)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return (body.results as Array<{ title: string }>)
		.map((row) => row.title)
		.join('')
}

test.describe('ordering the object list', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Order ${RUN}`,
				slug: `order-${RUN}`,
				properties: {
					title: { type: 'string' },
					status: { type: 'string' },
					aanmaak: { type: 'string' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Order ${RUN}`,
				slug: `order-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		// Created in the order a, b, c, d, a second apart so `created` tells them apart.
		const rows = [
			{ title: 'a', status: 'open', aanmaak: '2026-01-01' },
			{ title: 'b', status: 'closed', aanmaak: '2026-02-01' },
			{ title: 'c', status: 'open', aanmaak: '2026-03-01' },
			{ title: 'd', status: 'closed', aanmaak: '2026-01-15' },
		]
		for (const data of rows) {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push(String(body['@self']?.id ?? body.id))
			await new Promise((resolve) => setTimeout(resolve, 1_100))
		}
	})

	test.afterAll(async () => {
		for (const uuid of created) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('two fields order by the first and break its ties with the second', async () => {
		// @e2e zoeken-filteren::multi-field-sort
		// closed before open; inside closed the later date first (b, d), inside open too (c, a).
		expect(
			await ordered(
				`_order=${encodeURIComponent(JSON.stringify({ status: 'ASC', aanmaak: 'DESC' }))}`,
			),
		).toBe('bdca')
		expect(
			await ordered(
				`_order=${encodeURIComponent(JSON.stringify({ status: 'DESC', aanmaak: 'ASC' }))}`,
			),
		).toBe('acdb')
	})

	test('@self.created orders by the moment an object was made, either way', async () => {
		// @e2e zoeken-filteren::sort-by-metadata-field-using-self-prefix
		expect(await ordered('_order[@self.created]=DESC')).toBe('dcba')
		expect(await ordered('_order[@self.created]=ASC')).toBe('abcd')
	})

	test('the direction of one field is the value of its _order entry', async () => {
		// @e2e zoeken-filteren::sort-direction-is-expressed-with-order
		expect(await ordered('_order[aanmaak]=DESC')).toBe('cbda')
		expect(await ordered('_order[aanmaak]=ASC')).toBe('adbc')
	})

	test('a map, a JSON map, a list of objects, a list of names and one name all order the same', async () => {
		// @e2e zoeken-filteren::every-form-of-order-orders-the-same
		const descending = 'cbda'
		const forms = [
			'_order[aanmaak]=desc',
			`_order=${encodeURIComponent(JSON.stringify({ aanmaak: 'desc' }))}`,
			'_order[0][field]=aanmaak&_order[0][direction]=desc',
			'_order[]=aanmaak:desc',
			'_order=aanmaak:desc',
			'_order=aanmaak:DESC',
		]
		for (const form of forms) {
			expect(await ordered(form), form).toBe(descending)
		}
		// A bare name sorts ascending.
		expect(await ordered('_order=aanmaak')).toBe('adbc')
		// An entry that names no field is left out, not an error.
		expect(await ordered('_order[nonsuchfield]=DESC')).toBe('abcd')
	})
})
