import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE CSV IMPORT TEMPLATE over HTTP
 * (`GET /api/registers/{id}/schemas/{schema}/import-template?format=csv`):
 * a CSV named after the schema slug whose header row carries the schema's
 * properties in declaration order.
 *
 * @e2e data-import-export::download-csv-import-template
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

test.describe('the CSV import template', () => {
	let admin: APIRequestContext
	let registerId: number | null = null
	let schemaId: number | null = null
	const slug = `template-${RUN}`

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
				slug,
				required: ['titel'],
				properties: {
					titel: { type: 'string' },
					omschrijving: { type: 'string' },
					status: {
						type: 'string',
						enum: ['nieuw', 'in_behandeling', 'afgehandeld'],
					},
					locatie: { type: 'string' },
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Template ${RUN}`,
				slug: `template-reg-${RUN}`,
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

	test('the template is a CSV named after the schema, with the properties as header columns in order', async () => {
		const answer = await admin.get(
			`${API}/registers/${registerId}/schemas/${schemaId}/import-template?format=csv`,
		)
		expect(answer.status(), await answer.text()).toBe(200)
		expect(answer.headers()['content-type']).toContain('text/csv')
		expect(answer.headers()['content-disposition']).toContain(
			`filename=${slug}_template.csv`,
		)

		const header = (await answer.text()).replace(/^\uFEFF/, '').split('\n')[0]
		const columns = header.split(',').map((cell) => cell.replace(/^"|"$/g, ''))
		const wanted = ['titel', 'omschrijving', 'status', 'locatie']
		expect(
			columns.filter((c) => wanted.includes(c)),
			'the properties, in declaration order',
		).toEqual(wanted)
	})

	test('a format the template does not support is refused', async () => {
		const answer = await admin.get(
			`${API}/registers/${registerId}/schemas/${schemaId}/import-template?format=pdf`,
		)
		expect(answer.status()).toBe(400)
	})
})
