import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE CSV EXPORT over HTTP (`GET /api/objects/{register}/{schema}/export`):
 * a filter narrows the rows, the file is named after register and schema and
 * opens in Excel, and `_excludePersonal` drops personal columns.
 *
 * @e2e data-import-export::export-filtered-list-to-csv
 * @e2e data-import-export::export-without-personal-data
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

test.describe.configure({ mode: 'serial' })

test.describe('the CSV export filters rows and can leave personal data out', () => {
	let admin: APIRequestContext
	let registerId: number | null = null
	let schemaId: number | null = null
	let exportPath = ''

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
				title: 'Zaken',
				slug: `csv-export-${RUN}`,
				properties: {
					titel: { type: 'string' },
					status: { type: 'string' },
					bsn: { type: 'string', 'x-openregister-personal': true },
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `CSV export ${RUN}`,
				slug: `csv-export-reg-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = (await register.json()).id
		exportPath = `${API}/objects/${registerId}/${schemaId}/export`
		for (const [titel, status, bsn] of [
			['Een', 'afgehandeld', '111111111'],
			['Twee', 'afgehandeld', '222222222'],
			['Drie', 'open', '333333333'],
		]) {
			const made = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { titel, status, bsn } },
			)
			expect(made.ok(), await made.text()).toBeTruthy()
		}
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

	test('a status filter exports only the matching rows, in a file named register_schema_datetime.csv', async () => {
		const answer = await admin.get(`${exportPath}?format=csv&status=afgehandeld`)
		expect(answer.status()).toBe(200)
		expect(answer.headers()['content-type']).toContain('text/csv')
		expect(answer.headers()['content-disposition']).toMatch(
			new RegExp(
				`filename=csv-export-reg-${RUN}_csv-export-${RUN}_\\d{4}-\\d{2}-\\d{2}_\\d{6}\\.csv`,
			),
		)
		const text = await answer.text()
		const dataRows = text
			.split('\n')
			.filter((line) => /^"[0-9a-f-]{36}"/.test(line.replace(/^\uFEFF/, '')))
		expect(dataRows, 'exactly the two afgehandeld rows').toHaveLength(2)
		expect(text).toContain('"Een"')
		expect(text).toContain('"Twee"')
		expect(text).not.toContain('"Drie"')
	})

	test('_excludePersonal drops the personal column, and without it the column stays', async () => {
		const without = await (
			await admin.get(`${exportPath}?format=csv&_excludePersonal=true`)
		).text()
		const header = without.split('\n')[0]
		expect(header).not.toContain('"bsn"')
		expect(without).not.toContain('111111111')
		expect(header).toContain('"titel"')

		const withAll = await (await admin.get(`${exportPath}?format=csv`)).text()
		expect(withAll.split('\n')[0]).toContain('"bsn"')
		expect(withAll).toContain('111111111')
	})
})
