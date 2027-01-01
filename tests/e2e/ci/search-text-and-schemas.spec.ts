/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A TEXT SEARCH SPANS SCHEMAS AND NEVER GUESSES AT A TYPO.
 *
 * @e2e zoeken-filteren::search-across-multiple-schemas-union-query
 * @e2e zoeken-filteren::fuzzy-search-disabled-by-default
 *
 * The register, both schemas and every object are made through the API under a
 * per-run slug and removed in afterAll.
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
let meldingSchemaId = ''
let vergunningSchemaId = ''
const created: Array<{ schema: string; uuid: string }> = []

/** A schema whose `title` is the object name and `samenvatting` the object summary. */
async function makeSchema(slug: string): Promise<string> {
	const res = await api.post(`${API}/schemas`, {
		data: {
			title: `${slug} ${RUN}`,
			slug: `${slug}-${RUN}`,
			properties: {
				title: { type: 'string' },
				samenvatting: { type: 'string' },
			},
			configuration: {
				objectNameField: 'title',
				objectSummaryField: 'samenvatting',
			},
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	return String((await res.json()).id)
}

test.describe('text search over names, summaries and schemas', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		meldingSchemaId = await makeSchema('meldingen')
		vergunningSchemaId = await makeSchema('vergunningen')
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Zoeken ${RUN}`,
				slug: `zoeken-${RUN}`,
				schemas: [Number(meldingSchemaId), Number(vergunningSchemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (
			schemaId: string,
			data: Record<string, unknown>,
		): Promise<void> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			created.push({
				schema: schemaId,
				uuid: String(body['@self']?.id ?? body.id),
			})
		}
		await make(meldingSchemaId, {
			title: `Parkeeroverlast Kerkstraat ${RUN}`,
			samenvatting: `Melding over foutparkeren ${RUN}`,
		})
		await make(meldingSchemaId, {
			title: `Centrumoverlast ${RUN}`,
			samenvatting: 'geluid',
		})
		await make(vergunningSchemaId, {
			title: `Centrum kapvergunning ${RUN}`,
			samenvatting: 'bomen',
		})
	})

	test.afterAll(async () => {
		for (const { schema, uuid } of created) {
			await api.delete(`${API}/objects/${registerId}/${schema}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		for (const id of [meldingSchemaId, vergunningSchemaId]) {
			if (id) {
				await api.delete(`${API}/schemas/${id}`)
			}
		}
		await api.dispose()
	})

	/** The titles one search answers, sorted so the order never matters. */
	async function search(path: string, query: string): Promise<string[]> {
		const res = await api.get(`${API}/objects${path}?_limit=100&${query}`)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		return (body.results as Array<{ title: string }>)
			.map((row) => row.title)
			.sort()
	}

	test('a search over two schemas answers one list that holds the hits of both', async () => {
		// @e2e zoeken-filteren::search-across-multiple-schemas-union-query
		const query = `_search=centrum&register=${registerId}&_schemas[]=${meldingSchemaId}&_schemas[]=${vergunningSchemaId}`
		const res = await api.get(`${API}/objects?_limit=100&${query}`)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		expect(body.total).toBe(2)
		const rows = body.results as Array<{
			title: string
			'@self': { schema: string; register: string }
		}>
		expect(rows.map((row) => row.title).sort()).toEqual([
			`Centrum kapvergunning ${RUN}`,
			`Centrumoverlast ${RUN}`,
		])
		// Every hit says which table it came from.
		expect(new Set(rows.map((row) => String(row['@self'].schema)))).toEqual(
			new Set([meldingSchemaId, vergunningSchemaId]),
		)
		expect(
			rows.every((row) => String(row['@self'].register) === registerId),
		).toBe(true)
		// One schema alone holds only its own hit.
		expect(
			await search(
				'',
				`_search=centrum&register=${registerId}&_schemas[]=${vergunningSchemaId}`,
			),
		).toEqual([`Centrum kapvergunning ${RUN}`])
	})

	test('a misspelt word finds nothing unless fuzzy search is asked for', async () => {
		// @e2e zoeken-filteren::fuzzy-search-disabled-by-default
		const own = `/${registerId}/${meldingSchemaId}`
		expect(await search(own, `_search=Kerkstrat ${RUN}`)).toEqual([])
		expect(await search(own, `_search=Kerkstraat ${RUN}`)).toHaveLength(1)
	})
})
