/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SEARCH WITHOUT A REGISTER OR SCHEMA LOOKS IN EVERY TABLE, AND PAGES THE ANSWER.
 *
 * @e2e zoeken-filteren::global-text-search-without-registerschema
 * @e2e zoeken-filteren::global-id-search-across-all-tables
 *
 * Two registers, each with its own schema, hold one object whose title carries
 * a word found nowhere else (the run id keeps parallel runs apart). The spec
 * searches the object list without naming a register or schema, so the hits
 * come from different tables, and asks for the same hits one page at a time.
 * Everything is made through the API under a per-run slug and removed in afterAll.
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
const WORD = `wereldzoek${RUN}`

interface Row {
	title: string
	'@self': { id: string; register: string; schema: string }
}
interface Place {
	registerId: string
	schemaId: string
	uuid: string
}

let api: APIRequestContext
const places: Place[] = []

/** One register with one schema and one object titled `title`. */
async function place(name: string, title: string): Promise<void> {
	const schema = await api.post(`${API}/schemas`, {
		data: {
			title: `${name} ${RUN}`,
			slug: `${name}-${RUN}`,
			properties: { title: { type: 'string' } },
		},
	})
	expect(schema.status(), await schema.text()).toBe(201)
	const schemaId = String((await schema.json()).id)
	const register = await api.post(`${API}/registers`, {
		data: {
			title: `${name} ${RUN}`,
			slug: `${name}-${RUN}`,
			schemas: [Number(schemaId)],
		},
	})
	expect(register.status(), await register.text()).toBe(201)
	const registerId = String((await register.json()).id)
	const object = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: { title },
	})
	expect(object.status(), await object.text()).toBe(201)
	const body = await object.json()
	places.push({ registerId, schemaId, uuid: String(body['@self']?.id ?? body.id) })
}

async function list(query: string): Promise<{ total: number; rows: Row[] }> {
	const res = await api.get(`${API}/objects?${query}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return { total: body.total, rows: body.results as Row[] }
}

test.describe('search without a register or schema', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		await place('wereld-een', `${WORD} eerste`)
		await place('wereld-twee', `${WORD} tweede`)
	})

	test.afterAll(async () => {
		for (const { registerId, schemaId, uuid } of places) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
			await api.delete(`${API}/registers/${registerId}`)
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('a text search with no register or schema finds the hits of every table, each with its source', async () => {
		// @e2e zoeken-filteren::global-text-search-without-registerschema
		const { total, rows } = await list(`_search=${WORD}&_limit=100`)
		expect(total).toBe(2)
		expect(rows.map((row) => row.title).sort()).toEqual([
			`${WORD} eerste`,
			`${WORD} tweede`,
		])
		// Each hit says which register and schema it came from, and they differ.
		const sources = rows
			.map((row) => `${row['@self'].register}/${row['@self'].schema}`)
			.sort()
		expect(sources).toEqual(
			places.map((one) => `${one.registerId}/${one.schemaId}`).sort(),
		)
		// A word nobody wrote finds nothing, so the two hits above were not just "everything".
		expect((await list(`_search=niemand${RUN}&_limit=100`)).total).toBe(0)
	})

	test('an id search with no register or schema returns the one object that has the id', async () => {
		// @e2e zoeken-filteren::global-id-search-across-all-tables
		const wanted = places[1]
		const { total, rows } = await list(`_ids=${wanted.uuid}`)
		expect(total).toBe(1)
		expect(rows[0].title).toBe(`${WORD} tweede`)
		expect(String(rows[0]['@self'].register)).toBe(wanted.registerId)
		expect((await list('_ids=00000000-0000-4000-8000-000000000000')).total).toBe(
			0,
		)
	})

	test('pages of the global search hold one hit each and share one total', async () => {
		// @e2e zoeken-filteren::global-text-search-without-registerschema
		const first = await list(`_search=${WORD}&_limit=1&_page=1`)
		const second = await list(`_search=${WORD}&_limit=1&_page=2`)
		const third = await list(`_search=${WORD}&_limit=1&_page=3`)
		expect([first.total, second.total]).toEqual([2, 2])
		expect(first.rows).toHaveLength(1)
		expect(second.rows).toHaveLength(1)
		expect(first.rows[0].title).not.toBe(second.rows[0].title)
		expect(third.rows).toHaveLength(0)
	})
})
