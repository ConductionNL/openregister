/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SCHEMA IMPORTED FROM SCHEMA.ORG OR THE GGM KEEPS WHAT WAS ASKED FOR, SAYS
 * WHERE IT CAME FROM, AND A TYPE THAT DOES NOT EXIST IS REFUSED BY NAME.
 *
 * @e2e schema-import::import-schema-person-with-a-property-subset
 * @e2e schema-import::ancestor-properties-are-opt-in
 * @e2e schema-import::unknown-type-fails-clearly
 * @e2e schema-import::provenance-recorded-on-import
 * @e2e schema-import::search-schema-org-types
 * @e2e schema-import::search-ggm-objecttypes
 * @e2e schema-import::import-a-ggm-objecttype-with-dutch-metadata
 *
 * Every schema an import creates is removed in afterAll.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

let api: APIRequestContext
const imported: string[] = []

test.describe('schema import from Schema.org and the GGM', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const id of imported) {
			await api.delete(`${API}/schemas/${id}`)
		}
		await api.dispose()
	})

	/** Import one reference and remember the schema it made, so afterAll can remove it. */
	async function importFrom(
		dialect: string,
		payload: Record<string, unknown>,
	): Promise<Record<string, any>> {
		const res = await api.post(`${API}/schema-import/${dialect}`, {
			data: payload,
		})
		expect(res.status(), await res.text()).toBe(201)
		const body = await res.json()
		imported.push(String(body.schema.id))
		return body.schema
	}

	test('a property subset imports exactly those properties with their formats', async () => {
		// @e2e schema-import::import-schema-person-with-a-property-subset
		const schema = await importFrom('schema.org', {
			reference: 'Person',
			propertySubset: ['givenName', 'familyName', 'email', 'birthDate'],
		})
		expect(Object.keys(schema.properties).sort()).toEqual([
			'birthDate',
			'email',
			'familyName',
			'givenName',
		])
		expect(schema.properties.birthDate).toMatchObject({
			type: 'string',
			format: 'date',
		})
	})

	test('properties of the parent type come with the import only when asked for', async () => {
		// @e2e schema-import::ancestor-properties-are-opt-in
		const own = await importFrom('schema.org', { reference: 'Person' })
		expect(Object.keys(own.properties)).not.toContain('name')
		expect(Object.keys(own.properties)).not.toContain('description')
		const withAncestors = await importFrom('schema.org', {
			reference: 'Person',
			includeAncestors: true,
		})
		expect(Object.keys(withAncestors.properties)).toEqual(
			expect.arrayContaining(['name', 'description', 'givenName']),
		)
	})

	test('a type the vocabulary does not hold is refused with 404 and its name', async () => {
		// @e2e schema-import::unknown-type-fails-clearly
		const res = await api.post(`${API}/schema-import/schema.org`, {
			data: { reference: 'Persoon' },
		})
		expect(res.status()).toBe(404)
		expect(JSON.stringify(await res.json())).toContain('Persoon')
	})

	test('an imported schema records its dialect, source, snapshot and time', async () => {
		// @e2e schema-import::provenance-recorded-on-import
		const schema = await importFrom('schema.org', {
			reference: 'Person',
			propertySubset: ['givenName'],
		})
		const source = schema.configuration.importSource
		expect(source.dialect).toBe('schema.org')
		expect(source.reference).toBe('https://schema.org/Person')
		expect(source.snapshotVersion).toMatch(/^schemaorg-/)
		expect(Number.isNaN(Date.parse(source.importedAt))).toBe(false)
		// The same schema read back through the API still says so.
		const read = await api.get(`${API}/schemas/${schema.id}`)
		expect(read.status()).toBe(200)
		expect((await read.json()).configuration.importSource.reference).toBe(
			'https://schema.org/Person',
		)
	})

	test('the Schema.org search names the type, its parent and the snapshot', async () => {
		// @e2e schema-import::search-schema-org-types
		const res = await api.get(`${API}/schema-import/schema.org/types?q=person`)
		expect(res.status()).toBe(200)
		const body = await res.json()
		expect(body.snapshotVersion).toMatch(/^schemaorg-/)
		const person = (body.results as Array<Record<string, string>>).find(
			(row) => row.label === 'Person',
		)
		expect(person).toMatchObject({
			id: 'https://schema.org/Person',
			parent: 'Thing',
		})
		expect(person?.description).toContain('person')
	})

	test('the GGM search answers a Dutch term with Dutch definitions and the release', async () => {
		// @e2e schema-import::search-ggm-objecttypes
		const res = await api.get(`${API}/schema-import/ggm/types?q=zaak`)
		expect(res.status()).toBe(200)
		const body = await res.json()
		expect(body.snapshotVersion).toMatch(/^ggm-/)
		const zaak = (body.results as Array<Record<string, string>>).find(
			(row) => row.label === 'Zaak',
		)
		expect(zaak?.description).toContain('Een samenhangende hoeveelheid werk')
	})

	test('a GGM objecttype becomes a schema with its Dutch name and definition', async () => {
		// @e2e schema-import::import-a-ggm-objecttype-with-dutch-metadata
		const schema = await importFrom('ggm', { reference: 'ZAAK' })
		expect(schema.title).toBe('Zaak')
		expect(schema.description).toContain('Een samenhangende hoeveelheid werk')
		expect(schema.properties.identificatie).toMatchObject({ type: 'string' })
		expect(schema.configuration.importSource.dialect).toBe('ggm')
	})
})
