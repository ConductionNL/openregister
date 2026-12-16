import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHICH PROPERTIES THE CSV IMPORT TEMPLATE LISTS
 * (`GET /api/registers/{id}/schemas/{schema}/import-template?format=csv`):
 * a property declared `visible: false` is left out of the header row, a
 * visible one stays.
 *
 * Not anchored to data-import-export::template-respects-property-visibility:
 * that scenario also says a `hideOnCollection: true` property MUST stay in the
 * template, but the template shares ExportService::isVisibleProperty with the
 * export, which drops hideOnCollection columns too. This file pins the half
 * that holds and the current hideOnCollection behaviour, so a change to either
 * shows up as a red here; the spec and the code disagree and need a decision.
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

test.describe('the CSV import template and property visibility', () => {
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
				slug: `vis-${RUN}`,
				properties: {
					titel: { type: 'string' },
					interne_notitie: { type: 'string', hideOnCollection: true },
					geheim: { type: 'string', visible: false },
					status: { type: 'string' },
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = (await schema.json()).id
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Visibility ${RUN}`,
				slug: `vis-reg-${RUN}`,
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

	test('a property with visible: false is not a template column, the visible ones are', async () => {
		const answer = await admin.get(
			`${API}/registers/${registerId}/schemas/${schemaId}/import-template?format=csv`,
		)
		expect(answer.status(), await answer.text()).toBe(200)

		const header = (await answer.text()).replace(/^\uFEFF/, '').split('\n')[0]
		const columns = header.split(',').map((cell) => cell.replace(/^"|"$/g, ''))
		expect(columns, 'the visible properties are listed').toEqual(
			expect.arrayContaining(['id', 'titel', 'status']),
		)
		expect(columns, 'the visible: false property is not').not.toContain('geheim')
		// Current behaviour, at odds with the spec (see the header): the hideOnCollection column is dropped as well.
		expect(columns).not.toContain('interne_notitie')
	})
})
