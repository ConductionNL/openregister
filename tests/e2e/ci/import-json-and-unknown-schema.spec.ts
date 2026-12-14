import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE REGISTER IMPORT, over HTTP (`POST /api/registers/{id}/import`):
 * a JSON array becomes one object per element, and an unknown schema is
 * refused with nothing written.
 *
 * @e2e data-import-export::import-a-json-array-of-objects
 * @e2e data-import-export::schema-not-found-during-import
 *
 * HERMETIC BY CONSTRUCTION. Register and schema carry a run suffix and are
 * removed afterwards.
 */
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

/**
 * Titles of the objects in a schema, sorted.
 *
 * @param admin The administrator's context.
 * @param path The objects path.
 * @return The titles.
 */
async function titlesIn(admin: APIRequestContext, path: string): Promise<string[]> {
	const answer = await admin.get(`${path}?_limit=100`)
	expect(answer.ok(), await answer.text()).toBeTruthy()
	const body = await answer.json()
	return (body.results ?? [])
		.map((row: { titel?: string }) => String(row.titel ?? ''))
		.sort()
}

test.describe.configure({ mode: 'serial' })

test.describe('the register import takes JSON and refuses an unknown schema', () => {
	let admin: APIRequestContext
	let registerId: number | null = null
	let schemaId: number | null = null

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: 'Meldingen',
				slug: `json-import-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `JSON import ${RUN}`,
				slug: `json-import-reg-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = (await register.json()).id
	})

	test.afterAll(async () => {
		if (registerId !== null)
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		if (schemaId !== null)
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		await admin.dispose()
	})

	test('an unknown schema is refused with 400 and nothing is written', async () => {
		const objects = `${API}/objects/${registerId}/${schemaId}`
		const before = await titlesIn(admin, objects)
		const answer = await admin.post(
			`${API}/registers/${registerId}/import?schema=99999999&type=json`,
			{
				multipart: {
					file: {
						name: 'm.json',
						mimeType: 'application/json',
						buffer: Buffer.from(`[{"titel":"Niet ${RUN}"}]`),
					},
				},
			},
		)
		expect(answer.status(), await answer.text()).toBe(400)
		expect(
			String((await answer.json()).error ?? ''),
			'the refusal names the schema',
		).toContain('Schema not found')
		expect(
			await titlesIn(admin, objects),
			'the schema holds what it held',
		).toEqual(before)
	})

	test('a JSON array of two objects creates two objects', async () => {
		const objects = `${API}/objects/${registerId}/${schemaId}`
		expect(await titlesIn(admin, objects)).toEqual([])
		const answer = await admin.post(
			`${API}/registers/${registerId}/import?schema=${schemaId}&type=json`,
			{
				multipart: {
					file: {
						name: 'm.json',
						mimeType: 'application/json',
						buffer: Buffer.from(
							`[{"titel":"Een ${RUN}"},{"titel":"Twee ${RUN}"}]`,
						),
					},
				},
			},
		)
		expect(answer.status(), await answer.text()).toBe(200)
		const summary = (await answer.json()).summary?.JSON
		expect(summary.found).toBe(2)
		expect(summary.created).toHaveLength(2)
		expect(summary.errors).toHaveLength(0)
		expect(await titlesIn(admin, objects)).toEqual([`Een ${RUN}`, `Twee ${RUN}`])
	})
})
