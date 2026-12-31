/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A LIKE FILTER TAKES % AND _ LITERALLY, AND A
 * NOT-EQUAL FILTER KEEPS OR DROPS THE ROW THAT NEVER HELD A VALUE.
 *
 * @e2e zoeken-filteren::a-percent-sign-is-not-a-wildcard
 * @e2e zoeken-filteren::an-underscore-is-not-a-wildcard
 * @e2e zoeken-filteren::ne-with-ornull-returns-the-unwritten-row
 * @e2e zoeken-filteren::ne-without-ornull-keeps-its-meaning
 * @e2e zoeken-filteren::an-unset-value-is-not-false
 *
 * The register, the schema and every object are made through the API under a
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
let schemaId = ''
const uuids: string[] = []

test.describe('like filters and the unwritten row', () => {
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
				title: `filters ${RUN}`,
				slug: `filters-${RUN}`,
				properties: {
					title: { type: 'string' },
					isFinalStatus: { type: 'boolean' },
				},
				configuration: { objectNameField: 'title' },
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

		const rows: Array<Record<string, unknown>> = [
			{ title: `100% zeker ${RUN}`, isFinalStatus: true },
			{ title: `1000 zeker ${RUN}`, isFinalStatus: false },
			{ title: `a_b ${RUN}` },
			{ title: `axb ${RUN}`, isFinalStatus: true },
		]
		for (const data of rows) {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}
	})

	test.afterAll(async () => {
		for (const uuid of uuids) {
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

	/** The titles of one filtered list, minus the run id, sorted so the order never matters. */
	async function titles(query: string): Promise<string[]> {
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=100&${query}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		return (body.results as Array<{ title: string }>)
			.map((row) => row.title.replace(` ${RUN}`, ''))
			.sort()
	}

	test('a percent sign in a like filter matches a percent sign and nothing else', async () => {
		// @e2e zoeken-filteren::a-percent-sign-is-not-a-wildcard
		expect(
			await titles(`title[like]=${encodeURIComponent(`0% zeker ${RUN}`)}`),
		).toEqual(['100% zeker'])
	})

	test('an underscore in a like filter matches an underscore and nothing else', async () => {
		// @e2e zoeken-filteren::an-underscore-is-not-a-wildcard
		expect(
			await titles(`title[like]=${encodeURIComponent(`a_b ${RUN}`)}`),
		).toEqual(['a_b'])
	})

	test('not-equal with orNull returns the row that never held a value', async () => {
		// @e2e zoeken-filteren::ne-with-ornull-returns-the-unwritten-row
		expect(
			await titles('isFinalStatus[ne]=true&isFinalStatus[orNull]=true'),
		).toEqual(['1000 zeker', 'a_b'])
	})

	test('not-equal without orNull returns only the row that holds the other value', async () => {
		// @e2e zoeken-filteren::ne-without-ornull-keeps-its-meaning
		expect(await titles('isFinalStatus[ne]=true')).toEqual(['1000 zeker'])
	})

	test('a filter for false never returns the row without a value', async () => {
		// @e2e zoeken-filteren::an-unset-value-is-not-false
		expect(await titles('isFinalStatus=false')).toEqual(['1000 zeker'])
		expect(await titles('isFinalStatus=0')).toEqual(['1000 zeker'])
	})
})
