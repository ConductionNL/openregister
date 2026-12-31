/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A LIST FILTERS AND ORDERS THROUGH THE OBJECT IT LINKS, GROUPS ITS CONDITIONS,
 * AND REFUSES WHAT IT CANNOT FOLLOW BY NAMING IT.
 *
 * @e2e zoeken-filteren::requests-by-the-applicants-place
 * @e2e zoeken-filteren::a-misspelt-field-is-refused
 * @e2e zoeken-filteren::documents-ordered-by-the-title-of-the-document-they-link
 * @e2e zoeken-filteren::an-order-the-query-cannot-follow-is-refused
 * @e2e zoeken-filteren::a-path-into-an-access-column-is-refused
 * @e2e zoeken-filteren::one-property-or-one-of-two-others
 * @e2e zoeken-filteren::an-unknown-property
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
let personSchemaId = ''
let requestSchemaId = ''
const created: Array<{ schema: string; uuid: string }> = []

test.describe('linked filters, linked order and condition groups', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const person = await api.post(`${API}/schemas`, {
			data: {
				title: `personen ${RUN}`,
				slug: `personen-${RUN}`,
				properties: {
					naam: { type: 'string' },
					woonplaats: { type: 'string' },
				},
				configuration: { objectNameField: 'naam' },
			},
		})
		expect(person.status(), await person.text()).toBe(201)
		personSchemaId = String((await person.json()).id)
		const request = await api.post(`${API}/schemas`, {
			data: {
				title: `verzoeken ${RUN}`,
				slug: `verzoeken-${RUN}`,
				properties: {
					titel: { type: 'string' },
					aanvrager: {
						type: 'string',
						format: 'uuid',
						$ref: personSchemaId,
					},
					plaats: { type: 'string' },
					branche: { type: 'string' },
				},
				configuration: { objectNameField: 'titel' },
			},
		})
		expect(request.status(), await request.text()).toBe(201)
		requestSchemaId = String((await request.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Linked ${RUN}`,
				slug: `linked-${RUN}`,
				schemas: [Number(personSchemaId), Number(requestSchemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const make = async (
			schemaId: string,
			data: Record<string, unknown>,
		): Promise<string> => {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data,
			})
			expect(res.status(), await res.text()).toBe(201)
			const body = await res.json()
			const uuid = String(body['@self']?.id ?? body.id)
			created.push({ schema: schemaId, uuid })
			return uuid
		}
		const jan = await make(personSchemaId, {
			naam: 'Jan',
			woonplaats: 'Zuiddrecht',
		})
		const piet = await make(personSchemaId, {
			naam: 'Piet',
			woonplaats: 'Noordwijk',
		})
		const kees = await make(personSchemaId, {
			naam: 'Kees',
			woonplaats: 'Zuiddrecht',
		})
		const anna = await make(personSchemaId, {
			naam: 'Anna',
			woonplaats: 'Zuiddrecht',
		})
		await make(requestSchemaId, {
			titel: 'v1',
			aanvrager: jan,
			plaats: 'Zuiddrecht',
			branche: 'horeca',
		})
		await make(requestSchemaId, {
			titel: 'v2',
			aanvrager: piet,
			plaats: 'Zuiddrecht',
			branche: 'bouw',
		})
		await make(requestSchemaId, {
			titel: 'v3',
			aanvrager: kees,
			plaats: 'Noordwijk',
			branche: 'horeca',
		})
		await make(requestSchemaId, {
			titel: 'v4',
			aanvrager: anna,
			plaats: 'Zuiddrecht',
			branche: 'detailhandel',
		})
	})

	test.afterAll(async () => {
		for (const { schema, uuid } of created) {
			await api.delete(`${API}/objects/${registerId}/${schema}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		for (const id of [requestSchemaId, personSchemaId]) {
			if (id) {
				await api.delete(`${API}/schemas/${id}`)
			}
		}
		await api.dispose()
	})

	/** One GET over the run's request schema; `query` is appended as given. */
	async function get(
		query: string,
	): Promise<{ status: number; body: Record<string, any> }> {
		const res = await api.get(
			`${API}/objects/${registerId}/${requestSchemaId}?_limit=100&${query}`,
		)
		return { status: res.status(), body: await res.json() }
	}

	/** The titles of an answer, in the order the answer gave them. */
	const titles = (body: Record<string, any>): string[] =>
		(body.results as Array<{ titel: string }>).map((row) => row.titel)

	/** `_where` as a URL parameter. */
	const where = (group: unknown): string =>
		`_where=${encodeURIComponent(JSON.stringify(group))}`

	test('requests are listed by the place their applicant lives in', async () => {
		// @e2e zoeken-filteren::requests-by-the-applicants-place
		const { status, body } = await get('_ref[aanvrager][woonplaats]=Zuiddrecht')
		expect(status).toBe(200)
		expect(titles(body).sort()).toEqual(['v1', 'v3', 'v4'])
		expect(body.total).toBe(3)
	})

	test('a misspelt field of the linked schema is refused with its name', async () => {
		// @e2e zoeken-filteren::a-misspelt-field-is-refused
		const { status, body } = await get('_ref[aanvrager][woonplaatz]=Zuiddrecht')
		expect(status).toBe(400)
		expect(JSON.stringify(body)).toContain('woonplaatz')
	})

	test('ordering by a field of the linked object reverses when the direction does', async () => {
		// @e2e zoeken-filteren::documents-ordered-by-the-title-of-the-document-they-link
		const asc = titles((await get('_order[aanvrager.naam]=asc')).body)
		const desc = titles((await get('_order[aanvrager.naam]=desc')).body)
		// Anna, Jan, Kees, Piet.
		expect(asc).toEqual(['v4', 'v1', 'v3', 'v2'])
		expect(desc).toEqual([...asc].reverse())
	})

	test('an order through a property that links nothing is refused with its name', async () => {
		// @e2e zoeken-filteren::an-order-the-query-cannot-follow-is-refused
		const { status, body } = await get('_order[titel.foo]=asc')
		expect(status).toBe(400)
		expect(JSON.stringify(body)).toContain('_order[titel.foo]')
	})

	test('a filter on a path into an access column is refused as an unknown metadata field', async () => {
		// @e2e zoeken-filteren::a-path-into-an-access-column-is-refused
		const { status, body } = await get('@self[authorization.read]=x')
		expect(status).toBe(400)
		expect(body.error).toBe('unknown-metadata-field')
		expect(body.field).toBe('authorization.read')
	})

	test('a group of one property and one of two others returns the rows that satisfy it', async () => {
		// @e2e zoeken-filteren::one-property-or-one-of-two-others
		const { status, body } = await get(
			where({
				type: 'AND',
				children: [
					{ field: 'plaats', operator: 'eq', value: 'Zuiddrecht' },
					{
						type: 'OR',
						children: [
							{ field: 'branche', operator: 'in', value: ['horeca'] },
							{
								field: 'branche',
								operator: 'in',
								value: ['detailhandel'],
							},
						],
					},
				],
			}),
		)
		expect(status).toBe(200)
		expect(titles(body).sort()).toEqual(['v1', 'v4'])
		expect(body.total).toBe(2)
	})

	test('a group that names a property the schema lacks is refused with the path to it', async () => {
		// @e2e zoeken-filteren::an-unknown-property
		const { status, body } = await get(
			where({
				type: 'AND',
				children: [
					{ field: 'plaats', operator: 'eq', value: 'Zuiddrecht' },
					{
						type: 'OR',
						children: [
							{ field: 'brancheX', operator: 'eq', value: 'horeca' },
						],
					},
				],
			}),
		)
		expect(status).toBe(400)
		expect(body.path).toBe('$.children[1].children[0]')
	})
})
