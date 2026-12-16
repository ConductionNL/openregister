import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE MAP IS A VIEW BESIDE THE TABLE, OFFERED ONLY FOR A SCHEMA WITH A GEOMETRY.
 *
 * geo-metadata-kaart, "Map view as toggle alongside table/card views": a
 * schema with a `geo:point` property offers "Show on map" on `/tables`; a
 * schema without one does not. A search typed in the list is kept when the
 * map opens: the locations list beside the map shows only the matching
 * records, and "Table" goes back to the list with the search still applied.
 *
 * HERMETIC: it creates its register, two schemas and records and removes them.
 *
 * @e2e geo-metadata-kaart::map-view-as-toggle-alongside-tablecard-views
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')

const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

/**
 * An API context signed in as the administrator, with no session cookie.
 */
async function adminContext(): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** Three records, as [name, longitude, latitude]; two share the word Gracht. */
const RECORDS: Array<[string, number, number]> = [
	['Gracht Noord', 4.88, 52.375],
	['Gracht Zuid', 4.884, 52.37],
	['Biltstraat', 5.13, 52.095],
]

test.describe('the map is a view beside the table', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1440, height: 1100 },
	})

	let admin: APIRequestContext
	let registerId: string
	let geoSchemaId: string
	let plainSchemaId: string
	const uuids: string[] = []

	test.beforeAll(async () => {
		admin = await adminContext()

		const geo = await admin.post(`${API}/schemas`, {
			data: {
				title: `Map toggle ${RUN}`,
				slug: `maptoggle${RUN}`,
				properties: {
					naam: { type: 'string', title: 'Naam' },
					locatie: {
						type: 'object',
						format: 'geo:point',
						title: 'Locatie',
					},
				},
				configuration: { objectNameField: 'naam' },
			},
		})
		expect(geo.ok(), await geo.text()).toBe(true)
		geoSchemaId = String((await geo.json()).id)

		const plain = await admin.post(`${API}/schemas`, {
			data: {
				title: `Map toggle plain ${RUN}`,
				slug: `maptoggleplain${RUN}`,
				properties: { naam: { type: 'string', title: 'Naam' } },
				configuration: { objectNameField: 'naam' },
			},
		})
		expect(plain.ok(), await plain.text()).toBe(true)
		plainSchemaId = String((await plain.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Map toggle ${RUN}`,
				slug: `maptoggleregister${RUN}`,
				schemas: [Number(geoSchemaId), Number(plainSchemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		for (const [naam, lon, lat] of RECORDS) {
			const record = await admin.post(
				`${API}/objects/${registerId}/${geoSchemaId}`,
				{
					data: {
						naam,
						locatie: { type: 'Point', coordinates: [lon, lat] },
					},
				},
			)
			expect(record.status(), await record.text()).toBe(201)
			uuids.push((await record.json())['@self'].id)
		}
		const record = await admin.post(
			`${API}/objects/${registerId}/${plainSchemaId}`,
			{
				data: { naam: 'Zonder locatie' },
			},
		)
		expect(record.status(), await record.text()).toBe(201)
		uuids.push(`${plainSchemaId}:${(await record.json())['@self'].id}`)
	})

	test.afterAll(async () => {
		for (const entry of uuids) {
			const [schema, uuid] = entry.includes(':')
				? entry.split(':')
				: [geoSchemaId, entry]
			await admin.delete(`${API}/objects/${registerId}/${schema}/${uuid}`)
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		if (registerId !== undefined) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const id of [geoSchemaId, plainSchemaId]) {
			if (id !== undefined) {
				await admin.delete(`${API}/schemas/${id}`)
			}
		}
		await admin.dispose()
	})

	test('a schema without a geometry offers no map', async ({ page }) => {
		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${plainSchemaId}`,
		)
		await expect(page.getByText('Zonder locatie').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByTestId('search-open-map')).toHaveCount(0)
	})

	test('the map keeps the search and lists the records it shows', async ({
		page,
	}) => {
		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${geoSchemaId}`,
		)
		await expect(page.getByText('Biltstraat').first()).toBeVisible({
			timeout: 30_000,
		})

		await page
			.getByRole('textbox', { name: 'Search', exact: true })
			.fill('Gracht')
		await expect(page.getByText('Biltstraat')).toHaveCount(0, {
			timeout: 30_000,
		})

		await page.getByTestId('search-open-map').click()
		await expect(page.getByTestId('search-map')).toBeVisible()
		const listed = page.getByTestId('map-location')
		await expect(listed).toHaveCount(2, { timeout: 30_000 })
		// Each record is named by its schema's objectNameField, not its uuid.
		expect(
			(await listed.locator('.or-map-view__open').allTextContents())
				.map((text) => text.trim())
				.sort(),
		).toEqual(
			RECORDS.filter(([naam]) => naam.startsWith('Gracht'))
				.map(([naam]) => naam)
				.sort(),
		)
		// The list reads each record's point as "lat, lon" with six decimals.
		expect(
			(await listed.locator('.or-map-view__coords').allTextContents())
				.map((text) => text.trim())
				.sort(),
		).toEqual(
			RECORDS.filter(([naam]) => naam.startsWith('Gracht'))
				.map(([, lon, lat]) => `${lat.toFixed(6)}, ${lon.toFixed(6)}`)
				.sort(),
		)
		await expect(
			page.locator('.or-map-view__map path.leaflet-interactive'),
		).toHaveCount(2)

		await page.getByTestId('search-close-map').click()
		await expect(page.getByTestId('search-map')).toHaveCount(0)
		await expect(page.getByText('Gracht Noord').first()).toBeVisible()
		await expect(page.getByText('Biltstraat')).toHaveCount(0)
	})
})
