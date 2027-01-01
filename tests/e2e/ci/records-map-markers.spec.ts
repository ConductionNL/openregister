import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EVERY RECORD WITH A POINT IS A MARKER ON THE PDOK BASE MAP.
 *
 * geo-metadata-kaart, "Display objects as map markers" (REQ-GEO-003, in both
 * places the spec states it): the map view of a schema with a `geo:point`
 * property draws one marker per record at its location, on the PDOK BRT
 * Achtergrondkaart by default, fits the viewport to the markers, and a marker
 * names its record and opens it with its properties.
 *
 * "Map accessibility compliance" (REQ-GEO-014): the map carries an aria-label
 * that counts what it shows, its zoom control works from the keyboard, and the
 * text list beside it opens the same records with Enter.
 *
 * Positions are checked on screen, relative to each other: Biltstraat (Utrecht)
 * lies east and south of the two Amsterdam records, Gracht Noord north of
 * Gracht Zuid. The tiles are not fetched in a sandbox without internet; the
 * test reads the tile URL the layer asks for, not the image.
 *
 * HERMETIC: it creates its register, schema and records and removes them.
 *
 * @e2e geo-metadata-kaart::display-objects-as-map-markers
 * @e2e geo-metadata-kaart::display-objects-as-map-markers-on-pdok-base-map
 * @e2e geo-metadata-kaart::map-accessibility-compliance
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

/** Three records, as [name, longitude, latitude]. */
const RECORDS: Array<[string, number, number]> = [
	['Gracht Noord', 4.88, 52.375],
	['Gracht Zuid', 4.884, 52.33],
	['Biltstraat', 5.13, 52.095],
]

/** The centre of a marker on screen. */
async function centre(marker: Locator): Promise<{ x: number; y: number }> {
	const box = await marker.boundingBox()
	expect(box, 'a marker without a box').not.toBeNull()
	return { x: box!.x + box!.width / 2, y: box!.y + box!.height / 2 }
}

/**
 * The markers on the map by the record name their tooltip shows.
 *
 * @param page The page with the map open.
 */
async function markersByName(
	page: Page,
): Promise<Record<string, { x: number; y: number }>> {
	const markers = page.locator('.or-map-view__map path.leaflet-interactive')
	// The map animates its fit and its zoom: read the markers once they hold still.
	let last = ''
	await expect
		.poll(
			async () => {
				const now = JSON.stringify(
					await markers.evaluateAll((paths) =>
						paths.map((path) => {
							const box = path.getBoundingClientRect()
							return [Math.round(box.x), Math.round(box.y)]
						}),
					),
				)
				const settled = now === last
				last = now
				return settled
			},
			{ intervals: [400], timeout: 15_000 },
		)
		.toBe(true)
	const byName: Record<string, { x: number; y: number }> = {}
	for (let i = 0; i < (await markers.count()); i++) {
		const point = await centre(markers.nth(i))
		await page.mouse.move(point.x, point.y)
		const tooltip = page.locator('.leaflet-tooltip')
		await expect(tooltip).toHaveCount(1)
		byName[((await tooltip.textContent()) ?? '').trim()] = point
		// Off the map, so the tooltip closes before the next marker is read.
		await page.mouse.move(1, 1)
		await expect(tooltip).toHaveCount(0)
	}
	return byName
}

test.describe('records on the map', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1440, height: 1100 },
	})

	let admin: APIRequestContext
	let registerId: string
	let schemaId: string
	const uuids: string[] = []

	test.beforeAll(async () => {
		admin = await adminContext()

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Map markers ${RUN}`,
				slug: `mapmarkers${RUN}`,
				properties: {
					naam: { type: 'string', title: 'Naam' },
					omschrijving: { type: 'string', title: 'Omschrijving' },
					locatie: {
						type: 'object',
						format: 'geo:point',
						title: 'Locatie',
					},
				},
				configuration: { objectNameField: 'naam' },
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Map markers ${RUN}`,
				slug: `mapmarkersregister${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		for (const [naam, lon, lat] of RECORDS) {
			const record = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{
					data: {
						naam,
						omschrijving: `Melding bij ${naam}`,
						locatie: { type: 'Point', coordinates: [lon, lat] },
					},
				},
			)
			expect(record.status(), await record.text()).toBe(201)
			uuids.push((await record.json())['@self'].id)
		}
	})

	test.afterAll(async () => {
		for (const uuid of uuids) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		if (registerId !== undefined) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== undefined) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	/** Open the map view of the test schema. */
	async function openMap(page: Page): Promise<void> {
		await page.goto(
			`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
		)
		await expect(page.getByText('Biltstraat').first()).toBeVisible({
			timeout: 30_000,
		})
		await page.getByTestId('search-open-map').click()
		await expect(page.getByTestId('search-map')).toBeVisible()
		await expect(
			page.locator('.or-map-view__map path.leaflet-interactive'),
		).toHaveCount(RECORDS.length, { timeout: 30_000 })
	}

	test('one marker per record, in place, on PDOK BRT, fitted, opening its record', async ({
		page,
	}) => {
		await openMap(page)

		// PDOK BRT Achtergrondkaart is the default base layer: chosen in the
		// layer picker, and the tiles the map asks for come from its WMTS.
		await expect(page.locator('.or-map-view__layer-select')).toContainText(
			'BRT Achtergrondkaart',
		)
		await expect
			.poll(async () =>
				page
					.locator('.or-map-view__map img.leaflet-tile')
					.first()
					.getAttribute('src'),
			)
			.toContain(
				'https://service.pdok.nl/brt/achtergrondkaart/wmts/v2_0/standaard/EPSG:3857/',
			)

		// Every record is a marker, named by its objectNameField.
		const at = await markersByName(page)
		expect(Object.keys(at).sort()).toEqual(RECORDS.map(([naam]) => naam).sort())

		// At the right place relative to each other: Utrecht east and south of
		// Amsterdam, Gracht Noord north of Gracht Zuid.
		for (const amsterdam of ['Gracht Noord', 'Gracht Zuid']) {
			expect(at.Biltstraat.x).toBeGreaterThan(at[amsterdam].x)
			expect(at.Biltstraat.y).toBeGreaterThan(at[amsterdam].y)
		}
		expect(at['Gracht Noord'].y).toBeLessThan(at['Gracht Zuid'].y)

		// The viewport is fitted to the markers: all inside the map, and spread
		// over it (at the opening country view the two cities lie ~25px apart).
		const map = await page.locator('.or-map-view__map').boundingBox()
		expect(map).not.toBeNull()
		for (const point of Object.values(at)) {
			expect(point.x).toBeGreaterThan(map!.x)
			expect(point.x).toBeLessThan(map!.x + map!.width)
			expect(point.y).toBeGreaterThan(map!.y)
			expect(point.y).toBeLessThan(map!.y + map!.height)
		}
		const spreadY = at.Biltstraat.y - at['Gracht Noord'].y
		const spreadX = at.Biltstraat.x - at['Gracht Noord'].x
		expect(Math.max(spreadX, spreadY)).toBeGreaterThan(
			Math.min(map!.width, map!.height) / 3,
		)

		// Clicking a marker opens that record with its properties.
		await page.mouse.click(at.Biltstraat.x, at.Biltstraat.y)
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(dialog).toContainText('Biltstraat')
		await expect(dialog).toContainText('Melding bij Biltstraat')
	})

	test('the map is labelled, zooms from the keyboard, and its list opens records with Enter', async ({
		page,
	}) => {
		await openMap(page)

		await expect(
			page.getByRole('application', {
				name: `Map with ${RECORDS.length} object locations`,
			}),
		).toBeVisible()

		// The zoom control is reachable and works with the keyboard: one step
		// out halves the distance between two markers (out, so all stay in view).
		const before = await markersByName(page)
		const zoomOut = page.locator('.leaflet-control-zoom-out')
		await zoomOut.focus()
		await expect(zoomOut).toBeFocused()
		await page.keyboard.press('Enter')
		const after = await markersByName(page)
		const ratio =
			(after.Biltstraat.y - after['Gracht Noord'].y)
			/ (before.Biltstraat.y - before['Gracht Noord'].y)
		expect(ratio).toBeCloseTo(0.5, 1)

		// The text alternative lists the same records and opens one with Enter.
		const listed = page.getByTestId('map-location')
		await expect(listed).toHaveCount(RECORDS.length)
		const open = listed.getByRole('button', { name: 'Gracht Zuid', exact: true })
		await open.focus()
		await page.keyboard.press('Enter')
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(dialog).toContainText('Melding bij Gracht Zuid')
	})
})
