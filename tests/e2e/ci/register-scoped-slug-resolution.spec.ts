import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SCHEMA SLUG RESOLVES INSIDE ITS REGISTER, NEVER IN ANOTHER ONE.
 *
 * register-scoped-slug-resolution task 4: two registers each carry a schema
 * with the same slug. Reading by register slug and schema slug must answer the
 * rows of THAT register's schema. Before the fix the slug fell back to the
 * first schema of that slug anywhere, so one register's rows were unreachable
 * by slug: the same shape as the development instance's `document` register
 * and its `anonymizationLink` rows. A register that does not carry a schema of
 * the slug is refused, not answered from another register.
 *
 * HERMETIC: it creates its own registers, schemas and objects and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const SLUG = `anonymizationlink${RUN}`

test.describe('a schema slug resolves inside its register', () => {
	let admin: APIRequestContext
	const registers: Record<
		'first' | 'second' | 'empty',
		{ id: string; slug: string }
	> = {
		first: { id: '', slug: `slugscope-a-${RUN}` },
		second: { id: '', slug: `slugscope-b-${RUN}` },
		empty: { id: '', slug: `slugscope-c-${RUN}` },
	}
	const schemas: Record<'first' | 'second', string> = { first: '', second: '' }
	const objects: Array<{ register: string; schema: string; id: string }> = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		for (const key of ['first', 'second'] as const) {
			const schema = await admin.post(`${API}/schemas`, {
				data: {
					title: `Link ${key} ${RUN}`,
					slug: SLUG,
					properties: { label: { type: 'string' } },
				},
			})
			expect(schema.ok(), await schema.text()).toBe(true)
			schemas[key] = String((await schema.json()).id)

			const register = await admin.post(`${API}/registers`, {
				data: {
					title: `Slug scope ${key} ${RUN}`,
					slug: registers[key].slug,
					schemas: [Number(schemas[key])],
				},
			})
			expect(register.ok(), await register.text()).toBe(true)
			registers[key].id = String((await register.json()).id)
		}

		const empty = await admin.post(`${API}/registers`, {
			data: {
				title: `Slug scope empty ${RUN}`,
				slug: registers.empty.slug,
				schemas: [],
			},
		})
		expect(empty.ok(), await empty.text()).toBe(true)
		registers.empty.id = String((await empty.json()).id)

		// One row in the first register, four in the second: the second is the one a global fallback hid.
		const rows: Array<['first' | 'second', string]> = [
			['first', 'eerste'],
			['second', 'een'],
			['second', 'twee'],
			['second', 'drie'],
			['second', 'vier'],
		]
		for (const [key, label] of rows) {
			const created = await admin.post(
				`${API}/objects/${registers[key].id}/${schemas[key]}`,
				{ data: { label } },
			)
			expect(created.status(), await created.text()).toBe(201)
			objects.push({
				register: registers[key].id,
				schema: schemas[key],
				id: (await created.json())['@self'].id,
			})
		}
	})

	test.afterAll(async () => {
		for (const object of objects) {
			await admin.delete(
				`${API}/objects/${object.register}/${object.schema}/${object.id}`,
			)
			await admin.delete(`${API}/deleted/${object.id}?force=true`)
		}
		for (const key of ['first', 'second', 'empty'] as const) {
			if (registers[key].id !== '') {
				await admin.delete(`${API}/registers/${registers[key].id}`)
			}
		}
		for (const key of ['first', 'second'] as const) {
			if (schemas[key] !== '') {
				await admin.delete(`${API}/schemas/${schemas[key]}`)
			}
		}
		await admin.dispose()
	})

	/** The labels a slug read answers. */
	async function labelsBySlug(registerSlug: string): Promise<string[]> {
		const response = await admin.get(`${API}/objects/${registerSlug}/${SLUG}`, {
			params: { _limit: 50 },
		})
		expect(response.status(), await response.text()).toBe(200)
		return ((await response.json()).results as Array<Record<string, unknown>>)
			.map((row) => String(row.label))
			.sort()
	}

	test('each register answers its own rows for the same schema slug', async () => {
		expect(
			await labelsBySlug(registers.second.slug),
			"the second register's four rows are reachable by slug",
		).toEqual(['drie', 'een', 'twee', 'vier'])
		expect(
			await labelsBySlug(registers.first.slug),
			'the first register answers only its own row',
		).toEqual(['eerste'])
	})

	test('a register without a schema of that slug is refused, not answered from another register', async () => {
		const response = await admin.get(
			`${API}/objects/${registers.empty.slug}/${SLUG}`,
		)
		expect(
			response.status(),
			'no rows of another register leak through',
		).toBeGreaterThanOrEqual(400)
		expect(await response.text()).not.toContain('eerste')
	})
})
