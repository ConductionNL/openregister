/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE FREE-TEXT SEARCH READS THE NAME AND SUMMARY, AND AN ARRAY FILTER MATCHES
 * ON ITS ELEMENTS.
 *
 * @e2e zoeken-filteren::filter-on-array-property-with-single-value
 * @e2e zoeken-filteren::filter-on-array-property-with-multiple-values-or-logic
 * @e2e zoeken-filteren::a-cleared-filter-shows-everything
 * @e2e zoeken-filteren::fetch-a-missing-trail-entry-yields-404
 *
 * The register, schema and every object are made through the API under a
 * per-run slug and removed in afterAll. Each assertion reads the titles the
 * list endpoint answers, so a search or filter that is ignored (all rows come
 * back) and one that over-matches (a wrong row comes back) both turn it red.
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

/** The titles one list query answers, sorted so the order of the answer never matters. */
async function titles(query: URLSearchParams): Promise<string[]> {
	query.set('_limit', '100')
	const res = await api.get(
		`${API}/objects/${registerId}/${schemaId}?${query.toString()}`,
	)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return (body.results as Array<{ title: string }>).map((row) => row.title).sort()
}

function asQuery(pairs: Array<[string, string]>): URLSearchParams {
	const query = new URLSearchParams()
	for (const [key, value] of pairs) {
		query.append(key, value)
	}
	return query
}

test.describe('free-text search and array filters on the object list', () => {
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
				title: `Meldingen ${RUN}`,
				slug: `meldingen-${RUN}`,
				// The name and the summary of an object come from these two properties.
				configuration: {
					objectNameField: 'title',
					objectSummaryField: 'samenvatting',
				},
				properties: {
					title: { type: 'string' },
					samenvatting: { type: 'string' },
					tags: { type: 'array', items: { type: 'string' } },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Zoeken ${RUN}`,
				slug: `zoeken-${RUN}`,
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
		await make({
			title: 'Parkeeroverlast Kerkstraat',
			samenvatting: 'Melding over foutparkeren',
			tags: ['overlast', 'geluid'],
		})
		await make({
			title: 'Hond zonder riem',
			samenvatting: 'Los in het park',
			tags: ['parkeren'],
		})
		await make({ title: 'Kapotte lantaarn', tags: [] })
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

	// Not tagged @e2e: the name and summary here are also property columns, so no break of the
	// metadata-column search turns this red. It checks the search end to end, nothing more.
	test('_search finds an object by a word in its title or its summary', async () => {
		// "Kerkstraat" sits only in the title of the first object.
		expect(await titles(asQuery([['_search', 'Kerkstraat']]))).toEqual([
			'Parkeeroverlast Kerkstraat',
		])
		// "foutparkeren" sits only in its summary.
		expect(await titles(asQuery([['_search', 'foutparkeren']]))).toEqual([
			'Parkeeroverlast Kerkstraat',
		])
		// A word in neither the name nor the summary of any object matches nothing.
		expect(await titles(asQuery([['_search', 'zeppelin']]))).toEqual([])
	})

	test('an array filter with one value returns only the objects that hold it', async () => {
		expect(await titles(asQuery([['tags', 'overlast']]))).toEqual([
			'Parkeeroverlast Kerkstraat',
		])
		expect(await titles(asQuery([['tags', 'parkeren']]))).toEqual([
			'Hond zonder riem',
		])
		// A value no object holds returns nothing, not everything.
		expect(await titles(asQuery([['tags', 'brandweer']]))).toEqual([])
	})

	test('an array filter with several values returns the objects that hold any of them', async () => {
		expect(
			await titles(
				asQuery([
					['tags[]', 'overlast'],
					['tags[]', 'parkeren'],
				]),
			),
		).toEqual(['Hond zonder riem', 'Parkeeroverlast Kerkstraat'])
		// One matching value is enough; the second value matches nothing and adds nothing.
		expect(
			await titles(
				asQuery([
					['tags[]', 'geluid'],
					['tags[]', 'brandweer'],
				]),
			),
		).toEqual(['Parkeeroverlast Kerkstraat'])
	})

	test('an empty like filter adds no condition, while a filled one narrows the list', async () => {
		// The third object has no summary. A like filter that kept its empty term
		// (`LIKE '%%'`) would drop it, because a missing value never matches a pattern.
		expect(await titles(asQuery([['samenvatting[like]', '']]))).toEqual([
			'Hond zonder riem',
			'Kapotte lantaarn',
			'Parkeeroverlast Kerkstraat',
		])
		expect(
			await titles(asQuery([['samenvatting[like]', 'foutparkeren']])),
		).toEqual(['Parkeeroverlast Kerkstraat'])
	})

	test('a search-trail id that does not exist answers 404 with the trail error', async () => {
		const res = await api.get(`${API}/search-trails/2147483646`)
		expect(res.status()).toBe(404)
		const body = await res.json()
		expect(body.error).toBe('Search trail not found')
	})
})
