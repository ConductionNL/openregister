import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A GEOMETRY PROPERTY ACCEPTS ITS SHAPE AND REFUSES A BROKEN ONE, IN THE RECORD FORM.
 *
 * geo-metadata-kaart, REQ-GEO-001 "Schema properties MUST support geospatial
 * data types": a schema declares `locatie` as a point, `grenzen` as a polygon,
 * `traject` as a line and `grondgebied` as a multipolygon. In the record form
 * ("Add" on /tables) each of them is a geometry editor whose JSON text is what
 * is saved:
 *
 * - a valid GeoJSON Point in WGS84 is stored as is; a point at [999, 999] is
 *   refused, and the form names the longitude/latitude range;
 * - a polygon whose ring is closed is stored; an unclosed ring is refused and
 *   the form says which ring is unclosed;
 * - a multipolygon is stored as one MultiPolygon; one constituent polygon that
 *   does not close is refused, named by its index;
 * - a line of two positions is stored; a line of one is refused.
 *
 * Every refusal is checked on screen and in the store (no record was written).
 *
 * Two form gaps this test found are fixed with it: a geometry row did not open
 * its editor (the row refused every `object` property with "use the Data
 * tab"), and an untouched geometry was sent as `{}`, which the server refuses,
 * so no record with an empty geometry could be created from the form.
 *
 * HERMETIC: it creates its register, schema and records and removes them.
 *
 * @e2e geo-metadata-kaart::define-a-point-coordinate-property
 * @e2e geo-metadata-kaart::req-geo-001-define-a-point-coordinate-property
 * @e2e geo-metadata-kaart::define-a-polygon-property
 * @e2e geo-metadata-kaart::define-a-polygon-property-with-closure-validation
 * @e2e geo-metadata-kaart::define-a-multipolygon-property-for-complex-boundaries
 * @e2e geo-metadata-kaart::define-a-linestring-property-for-routes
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
const TITLE = `Geovormen ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''

/**
 * Close the dialogs a fresh instance can open on load or after the first search.
 *
 * @param page The page.
 */
async function clearDialogs(page: Page): Promise<void> {
	for (const selector of [
		'[data-testid-modal="cn-support-dialog"]',
		'[data-testid-modal="cn-wizard-dialog"]',
	]) {
		const dialog = page.locator(selector)
		if (await dialog.isVisible().catch(() => false)) {
			await dialog
				.getByRole('button', { name: /Close|Cancel|Skip/ })
				.first()
				.click()
				.catch(() => page.keyboard.press('Escape'))
		}
	}
}

/**
 * Pick a register or schema in the tables page's search tab.
 *
 * @param page  The page.
 * @param index 0 for the register, 1 for the schema.
 * @param label The option to pick.
 */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	const option = page.getByRole('option', { name: label }).first()
	await expect(async () => {
		await clearDialogs(page)
		await select.click()
		await page.keyboard.press('Control+A')
		await page.keyboard.type(label)
		await expect(option).toBeVisible({ timeout: 3000 })
	}).toPass({ timeout: 20_000 })
	await option.click()
}

/**
 * Open the record form for a new record of the test schema.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openAddForm(page: Page): Promise<Locator> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, TITLE)
	await clearDialogs(page)
	await pick(page, 1, TITLE)
	await clearDialogs(page)
	await page.getByRole('button', { name: /^Add / }).first().click()
	return page.getByRole('dialog').last()
}

/**
 * The records stored under the test schema.
 *
 * @return The records.
 */
async function storedRecords(): Promise<Array<Record<string, unknown>>> {
	const list = await api.get(`${API}/objects/${registerId}/${schemaId}`)
	return (await list.json()).results ?? []
}

/**
 * Fill the record form with one geometry, as JSON in its editor.
 *
 * @param page     The page.
 * @param property The geometry property.
 * @param value    The GeoJSON to type.
 * @return The dialog.
 */
async function fillForm(
	page: Page,
	property: string,
	value: unknown,
): Promise<Locator> {
	const dialog = await openAddForm(page)
	await dialog.getByText(property, { exact: true }).click()
	const json = dialog.locator('.or-geometry-editor textarea')
	await expect(
		json,
		'the geometry property opens the geometry editor',
	).toBeVisible()
	// The editor's map loads after it mounts; type once it is there, and type
	// again if the form was still settling and cleared the text.
	await expect(
		dialog.locator('.or-geometry-editor .leaflet-container'),
	).toBeVisible()
	const text = JSON.stringify(value)
	await expect(async () => {
		if ((await json.inputValue()) !== text) {
			await json.fill(text)
		}
		await page.waitForTimeout(500)
		await expect(json).toHaveValue(text, { timeout: 100 })
	}).toPass({ timeout: 10_000 })
	return dialog
}

/**
 * Save a geometry the server must refuse: the message shows, no record is stored.
 *
 * @param page     The page.
 * @param property The geometry property.
 * @param value    The broken GeoJSON.
 * @param message  What the refusal must say.
 */
async function expectRefused(
	page: Page,
	property: string,
	value: unknown,
	message: RegExp,
): Promise<void> {
	const before = (await storedRecords()).length
	const dialog = await fillForm(page, property, value)
	await dialog.getByRole('button', { name: 'Create' }).click()
	await expect(dialog.getByText(message).first()).toBeVisible()
	await expect(
		dialog.getByRole('button', { name: 'Create' }),
		'the form stays open on the new record',
	).toBeVisible()
	expect(
		(await storedRecords()).length,
		'a refused geometry stores no record',
	).toBe(before)
}

/**
 * Save a valid geometry and return the record as stored.
 *
 * @param page     The page.
 * @param property The geometry property.
 * @param value    The GeoJSON.
 * @return The stored record.
 */
async function saveValid(
	page: Page,
	property: string,
	value: unknown,
): Promise<Record<string, unknown>> {
	const dialog = await fillForm(page, property, value)
	await dialog.getByRole('button', { name: 'Create' }).click()
	let stored: Record<string, unknown> | undefined
	await expect(async () => {
		stored = (await storedRecords()).find(
			(o) => JSON.stringify(o[property]) === JSON.stringify(value),
		)
		expect(stored, `a record with this ${property} is stored`).toBeTruthy()
	}).toPass({ timeout: 15_000 })
	const id = String(
		(stored as Record<string, Record<string, unknown>>)['@self']?.id
			?? stored?.id,
	)
	// The form turns into the saved record: its heading names the new id.
	await expect(page.getByRole('dialog').last()).toContainText(id)
	return stored as Record<string, unknown>
}

test.describe.configure({ mode: 'serial' })

test.describe('a geometry property accepts its shape and refuses a broken one', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1100 },
	})
	test.setTimeout(90_000)

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: TITLE,
				slug: `geovormen-${RUN}`,
				properties: {
					title: { type: 'string', title: 'title' },
					locatie: {
						type: 'object',
						format: 'geo:point',
						title: 'locatie',
					},
					grenzen: {
						type: 'object',
						format: 'geo:polygon',
						title: 'grenzen',
					},
					traject: {
						type: 'object',
						format: 'geo:linestring',
						title: 'traject',
					},
					grondgebied: {
						type: 'object',
						format: 'geo:multipolygon',
						title: 'grondgebied',
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: TITLE,
				slug: `geovormen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		for (const o of await storedRecords()) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
			)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('a point in WGS84 is stored; a point at [999, 999] is refused with the coordinate range', async ({
		page,
	}) => {
		await expectRefused(
			page,
			'locatie',
			{ type: 'Point', coordinates: [999, 999] },
			/longitude MUST be between -180 and 180/,
		)
		const stored = await saveValid(page, 'locatie', {
			type: 'Point',
			coordinates: [5.1214, 52.0907],
		})
		expect(stored.locatie).toEqual({
			type: 'Point',
			coordinates: [5.1214, 52.0907],
		})
	})

	test('a closed polygon is stored; an unclosed ring is refused, naming the ring', async ({
		page,
	}) => {
		await expectRefused(
			page,
			'grenzen',
			{
				type: 'Polygon',
				coordinates: [
					[
						[5.0, 52.0],
						[5.1, 52.0],
						[5.1, 52.1],
						[5.0, 52.1],
					],
				],
			},
			/Polygon ring #0 is unclosed/,
		)
		const ring = [
			[5.0, 52.0],
			[5.1, 52.0],
			[5.1, 52.1],
			[5.0, 52.1],
			[5.0, 52.0],
		]
		const stored = await saveValid(page, 'grenzen', {
			type: 'Polygon',
			coordinates: [ring],
		})
		expect(stored.grenzen).toEqual({ type: 'Polygon', coordinates: [ring] })
	})

	test('a multipolygon is stored as one MultiPolygon; an unclosed member polygon is refused by its index', async ({
		page,
	}) => {
		const island = [
			[4.7, 53.0],
			[4.8, 53.0],
			[4.8, 53.1],
			[4.7, 53.1],
			[4.7, 53.0],
		]
		const open = [
			[5.0, 52.0],
			[5.1, 52.0],
			[5.1, 52.1],
			[5.0, 52.1],
		]
		await expectRefused(
			page,
			'grondgebied',
			{ type: 'MultiPolygon', coordinates: [[island], [open]] },
			/MultiPolygon polygon #1 ring #0 is unclosed/,
		)
		const mainland = [...open, [5.0, 52.0]]
		const stored = await saveValid(page, 'grondgebied', {
			type: 'MultiPolygon',
			coordinates: [[island], [mainland]],
		})
		expect(stored.grondgebied).toEqual({
			type: 'MultiPolygon',
			coordinates: [[island], [mainland]],
		})
	})

	test('a line of two positions is stored; a line of one position is refused', async ({
		page,
	}) => {
		await expectRefused(
			page,
			'traject',
			{ type: 'LineString', coordinates: [[5.1, 52.0]] },
			/LineString MUST contain at least 2 coordinate positions/,
		)
		const line = [
			[5.1, 52.0],
			[5.2, 52.1],
		]
		const stored = await saveValid(page, 'traject', {
			type: 'LineString',
			coordinates: line,
		})
		expect(stored.traject).toEqual({ type: 'LineString', coordinates: line })
	})
})
