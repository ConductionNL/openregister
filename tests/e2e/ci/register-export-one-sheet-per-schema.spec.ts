import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A WHOLE REGISTER AS ONE WORKBOOK, over the HTTP register export
 * (`GET /api/registers/{id}/export`).
 *
 * @e2e data-import-export::export-entire-register-to-excel-multi-sheet
 *
 * WHAT THIS FILE PROVES. A register with the schemas `personen` and
 * `adressen`, exported without naming a schema, comes back as one XLSX with
 * one sheet per schema, each titled with the schema slug and holding that
 * schema's objects under an `id` column. Asked for CSV, which cannot hold
 * two schemas, the same export is refused with a 400 that names CSV.
 *
 * HERMETIC BY CONSTRUCTION. Register and schema slugs carry a run suffix,
 * and everything the spec made is removed afterwards.
 */
import { readXlsx } from '../_xlsx.ts'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'

test.describe.configure({ mode: 'serial' })

test.describe('a register exports as one sheet per schema', () => {
	let admin: APIRequestContext
	let registerId: number | null = null
	const schemaIds: number[] = []
	const personen = `personen-${RUN}`
	const adressen = `adressen-${RUN}`

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		for (const [slug, property] of [
			[personen, 'naam'],
			[adressen, 'straat'],
		]) {
			const schema = await admin.post(`${API}/schemas`, {
				data: {
					title: slug,
					slug,
					properties: { [property]: { type: 'string' } },
				},
			})
			expect(schema.ok(), await schema.text()).toBeTruthy()
			schemaIds.push((await schema.json()).id)
		}
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Gemeente ${RUN}`,
				slug: `gemeente-${RUN}`,
				schemas: schemaIds,
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = (await register.json()).id

		for (const naam of ['Fatima El Amrani', 'Joost de Vries']) {
			const made = await admin.post(
				`${API}/objects/${registerId}/${schemaIds[0]}`,
				{ data: { naam } },
			)
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		const made = await admin.post(
			`${API}/objects/${registerId}/${schemaIds[1]}`,
			{ data: { straat: 'Lindelaan 12' } },
		)
		expect(made.ok(), await made.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		if (registerId !== null) {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		for (const id of schemaIds) {
			await admin.delete(`${API}/schemas/${id}`).catch(() => undefined)
		}
		await admin.dispose()
	})

	test('the workbook holds one sheet per schema, titled with its slug', async () => {
		const answer = await admin.get(
			`${API}/registers/${registerId}/export?format=excel`,
		)
		expect(answer.status(), await answer.text()).toBe(200)
		expect(answer.headers()['content-type']).toContain('spreadsheetml.sheet')
		expect(answer.headers()['content-disposition'] ?? '').toMatch(
			new RegExp(`gemeente-${RUN}_.*\\.xlsx`),
		)

		const sheets = new Map(readXlsx(await answer.body()))
		expect([...sheets.keys()].sort(), 'one sheet per schema').toEqual(
			[adressen, personen].sort(),
		)

		const people = sheets.get(personen) ?? []
		expect(people[0]?.[0], 'the first column is the id').toBe('id')
		const nameColumn = people[0]?.indexOf('naam') ?? -1
		expect(
			nameColumn,
			'the personen sheet has its own property as a column',
		).toBeGreaterThan(0)
		expect(
			people
				.slice(1)
				.map((row) => row[nameColumn])
				.sort(),
		).toEqual(['Fatima El Amrani', 'Joost de Vries'])

		const addresses = sheets.get(adressen) ?? []
		const streetColumn = addresses[0]?.indexOf('straat') ?? -1
		expect(
			streetColumn,
			'the adressen sheet has its own property as a column',
		).toBeGreaterThan(0)
		expect(addresses.slice(1).map((row) => row[streetColumn])).toEqual([
			'Lindelaan 12',
		])
	})

	test('CSV cannot hold two schemas and is refused', async () => {
		const answer = await admin.get(
			`${API}/registers/${registerId}/export?format=csv`,
		)
		expect(answer.status()).toBe(400)
		const body = await answer.json()
		expect(
			String(body.detail ?? body.error ?? ''),
			'the refusal names CSV',
		).toMatch(/CSV/)
		expect(
			answer.headers()['content-disposition'] ?? '',
			'no file is offered',
		).not.toContain('attachment')
	})
})
