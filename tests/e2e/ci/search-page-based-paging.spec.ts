/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A PAGE REQUEST BECOMES AN OFFSET AND THE ANSWER SAYS WHICH PAGE IT IS.
 *
 * @e2e zoeken-filteren::page-based-pagination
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
const TOTAL = 7

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: string[] = []

test.describe('page-based paging', () => {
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
				title: `meldingen ${RUN}`,
				slug: `meldingen-${RUN}`,
				properties: {
					title: { type: 'string' },
				},
				configuration: { objectNameField: 'title' },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Paging ${RUN}`,
				slug: `paging-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const rows: Array<Record<string, unknown>> = [
			{
				title: `Parkeeroverlast Kerkstraat ${RUN}`,
				samenvatting: `Melding over foutparkeren ${RUN}`,
			},
			{ title: `Fietsenstalling ${RUN}` },
			{ title: `Straatverlichting ${RUN}` },
		]
		for (let i = 4; i <= TOTAL; i++) {
			rows.push({ title: `Melding ${i} ${RUN}` })
		}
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

	/** One list call over the run's own schema; `query` is appended as given. */
	async function list(query: string): Promise<Record<string, any>> {
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?${query}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		return await res.json()
	}

	test('a page request is turned into an offset and reports pages, limit and total', async () => {
		// @e2e zoeken-filteren::page-based-pagination
		const second = await list('_page=2&_limit=3&_order[title]=asc')
		expect(second.total).toBe(TOTAL)
		expect(second.page).toBe(2)
		expect(second.pages).toBe(3)
		expect(second.limit).toBe(3)
		expect(second.offset).toBe(3)
		const first = await list('_page=1&_limit=3&_order[title]=asc')
		const firstTitles = (first.results as Array<{ title: string }>).map(
			(row) => row.title,
		)
		const secondTitles = (second.results as Array<{ title: string }>).map(
			(row) => row.title,
		)
		expect(secondTitles).toHaveLength(3)
		expect(secondTitles.some((title) => firstTitles.includes(title))).toBe(false)
	})

	test('an offset request skips that many rows', async () => {
		const all = (await list('_limit=100&_order[title]=asc')).results as Array<{
			title: string
		}>
		const body = await list('_offset=2&_limit=2&_order[title]=asc')
		expect(
			(body.results as Array<{ title: string }>).map((row) => row.title),
		).toEqual([all[2].title, all[3].title])
	})
})
