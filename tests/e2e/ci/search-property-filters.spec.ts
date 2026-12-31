/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PROPERTY FILTERS NARROW THE LIST TO EXACTLY THE ROWS THE FILTER NAMES.
 *
 * @e2e zoeken-filteren::greater-than-and-less-than-range-filters
 * @e2e zoeken-filteren::null-check-filter
 * @e2e zoeken-filteren::filter-on-non-existent-property-returns-empty-results
 * @e2e zoeken-filteren::filter-by-owner
 * @e2e zoeken-filteren::two-operators-bound-a-range
 *
 * The register, schema and every object are made through the API under a
 * per-run slug and removed in afterAll. Every assertion reads the objects the
 * list endpoint answers, so a filter that is ignored (all rows come back) and
 * a filter that over-matches (a wrong row comes back) both turn it red.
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

/** The titles of the rows one filtered list answers, sorted so the order of the answer never matters. */
async function titles(query: string): Promise<string[]> {
	const res = await api.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=100&${query}`,
	)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return (body.results as Array<{ title: string }>).map((row) => row.title).sort()
}

test.describe('property filters on the object list', () => {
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
				title: `Subsidies ${RUN}`,
				slug: `subsidies-${RUN}`,
				properties: {
					title: { type: 'string' },
					bedrag: { type: 'number' },
					afgehandeld: { type: 'string', format: 'date' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Filters ${RUN}`,
				slug: `filters-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (data: Record<string, unknown>): Promise<void> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push(String(body['@self']?.id ?? body.id))
		}
		await make({ title: 'laag', bedrag: 1000 })
		await make({ title: 'midden', bedrag: 7500, afgehandeld: '2026-03-01' })
		await make({ title: 'hoog', bedrag: 20000, afgehandeld: '2026-04-01' })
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

	test('bedrag_gte and bedrag_lte keep only the amounts inside the bounds', async () => {
		// @e2e zoeken-filteren::greater-than-and-less-than-range-filters
		expect(await titles('bedrag_gte=5000&bedrag_lte=10000')).toEqual(['midden'])
		expect(await titles('bedrag_gte=5000')).toEqual(['hoog', 'midden'])
		expect(await titles('bedrag_lte=5000')).toEqual(['laag'])
	})

	test('isnull=true returns the objects without a value and isnull=false the exact complement', async () => {
		// @e2e zoeken-filteren::null-check-filter
		expect(await titles('afgehandeld_isnull=true')).toEqual(['laag'])
		expect(await titles('afgehandeld_isnull=false')).toEqual(['hoog', 'midden'])
	})

	test('a filter on a property the schema does not have returns nothing', async () => {
		// @e2e zoeken-filteren::filter-on-non-existent-property-returns-empty-results
		expect(await titles('nonexistent=somevalue')).toEqual([])
	})

	test('owner filters the list on the user that made the objects', async () => {
		// @e2e zoeken-filteren::filter-by-owner
		expect(await titles(`owner=${ADMIN}`)).toEqual(['hoog', 'laag', 'midden'])
		expect(await titles(`owner=nobody-${RUN}`)).toEqual([])
	})

	test('two operators on the updated timestamp bound a range', async () => {
		// @e2e zoeken-filteren::two-operators-bound-a-range
		const today = new Date().toISOString().slice(0, 10)
		expect(await titles(`@self[updated][gte]=${today}`)).toEqual([
			'hoog',
			'laag',
			'midden',
		])
		expect(
			await titles(
				'@self[updated][gte]=2001-01-01&@self[updated][lte]=2001-02-01',
			),
		).toEqual([])
	})
})
