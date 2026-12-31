/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A @self METADATA FILTER CUTS THE LIST AT THE MOMENT IT NAMES, AND A MISSPELT FIELD IS REFUSED BY NAME.
 *
 * @e2e zoeken-filteren::date-cutoff-selects-objects-created-before-a-moment
 * @e2e zoeken-filteren::a-cutoff-in-the-future-selects-every-object
 * @e2e zoeken-filteren::a-null-check-does-not-also-compare-against-the-sentinel
 * @e2e zoeken-filteren::an-unknown-metadata-field-is-refused-by-name
 *
 * The register, schema and every object are made through the API under a
 * per-run slug and removed in afterAll. The cutoffs sit years either side of
 * today, so the answer is the same on every database engine: a sub-day cutoff
 * compares text on SQLite and is left to the engines CI runs.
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

test.describe('@self metadata filters on the object list', () => {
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
				title: `Cutoff ${RUN}`,
				slug: `cutoff-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Cutoff ${RUN}`,
				slug: `cutoff-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (title: string): Promise<void> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: { title },
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push(String(body['@self']?.id ?? body.id))
		}
		await make('vroeg')
		await make('laat')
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

	test('a created cutoff drops every object made after the moment and keeps the ones before it', async () => {
		// @e2e zoeken-filteren::date-cutoff-selects-objects-created-before-a-moment
		expect(await titles('@self[created][lte]=2001-01-01T00:00:00Z')).toEqual([])
		expect(await titles('@self[created][gte]=2001-01-01T00:00:00Z')).toEqual([
			'laat',
			'vroeg',
		])
	})

	test('a cutoff in the future selects every object, never an empty list', async () => {
		// @e2e zoeken-filteren::a-cutoff-in-the-future-selects-every-object
		expect(await titles('@self[created][lte]=2030-01-01T00:00:00Z')).toEqual([
			'laat',
			'vroeg',
		])
	})

	test('IS NOT NULL on a metadata field is a null check, not a comparison with the words', async () => {
		// @e2e zoeken-filteren::a-null-check-does-not-also-compare-against-the-sentinel
		expect(await titles('@self[owner]=IS NOT NULL')).toEqual(['laat', 'vroeg'])
		expect(await titles('@self[owner]=IS NULL')).toEqual([])
	})

	test('a misspelt metadata field answers 400 and names the field and the ones that can be filtered', async () => {
		// @e2e zoeken-filteren::an-unknown-metadata-field-is-refused-by-name
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?@self[creatd]=2026-01-01`,
		)
		expect(res.status()).toBe(400)
		const detail = String((await res.json()).detail)
		expect(detail).toContain('creatd')
		expect(detail).toContain('created')
	})
})
