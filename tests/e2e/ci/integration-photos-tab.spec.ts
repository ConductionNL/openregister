/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE PHOTOS TAB ON A RECORD (integration-photos, Widget Surfaces).
 *
 * A record's Integrations widget has a Photos tab (CnPhotosTab) that draws the
 * NC Photos albums linked to the record as a grid of tiles: cover, name and a
 * photo-count badge, each tile deep-linking into the Photos app. Both ways to
 * fill it are driven through the browser:
 *   - "Create new album": the album is made in NC Photos and linked in one go;
 *   - "Link existing album": an album made in NC Photos beforehand (with one
 *     photo in it) is picked from the picker.
 * Each tile survives a reload and goes away again with its unlink button,
 * leaving the empty state.
 *
 * Needs the Photos app (shipped with Nextcloud, enabled by default).
 *
 * SELF-CLEANING: the object, register, schema, the albums and the photo file
 * are removed.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const DAV = `/remote.php/dav`
const RUN = Math.random().toString(36).slice(2, 10)

// An 8x8 JPEG, so the existing album has a real photo (and a photo count of 1).
const JPEG = Buffer.from(
	'/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gODAK/9sAQwAGBAUGBQQGBgUGBwcGCAoQCgoJCQoUDg8MEBcUGBgXFBYWGh0lHxobIxwWFiAsICMmJykqKRkfLTAtKDAlKCko/9sAQwEHBwcKCAoTCgoTKBoWGigoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgo/8AAEQgACAAIAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8AwKKKK+9PiT//2Q==',
	'base64',
)

const CREATED_ALBUM = `Schouw kade ${RUN}`
const EXISTING_ALBUM = `Inspectie brug ${RUN}`
const PHOTO = `or-e2e-photo-${RUN}.jpg`

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
let schemaId = ''
let schemaSlug = ''
let uuid = ''

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** Open the record, its Integrations tab and the Photos tab in it; return the Photos panel. */
async function openPhotos(page: Page): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${uuid}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
	await expect(
		integrations,
		'no Integrations tab on the object detail page',
	).toBeVisible({ timeout: 30_000 })
	await expect(async () => {
		await clearDialogs(page)
		await integrations.click()
		await expect(integrations).toHaveAttribute('aria-selected', 'true', {
			timeout: 2_000,
		})
		await page
			.getByTestId('cn-integration-widget-tab-photos')
			.click({ timeout: 5_000 })
		await expect(
			page.locator('.cn-integration-widget__panel .cn-photos-tab'),
		).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
	const panel = page.locator('.cn-integration-widget__panel .cn-photos-tab')
	await expect(panel.locator('.icon-loading, .loading-icon')).toHaveCount(0, {
		timeout: 15_000,
	})
	return panel
}

/** The album tile with this name in the Photos panel. */
function tile(panel: Locator, name: string): Locator {
	return panel
		.locator('.cn-photos-tab__tile')
		.filter({ has: panel.page().locator(`a[title="${name}"]`) })
}

/** The NC Photos albums the record has linked, read from OpenRegister. */
async function linkedAlbums(): Promise<
	Array<{ id: string; title: string; url: string }>
> {
	const response = await api.get(
		`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/photos`,
	)
	expect(response.ok(), `photo links: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	return (body.results ?? []).map(
		(row: { albumId: unknown; albumName: unknown; url: unknown }) => ({
			id: String(row.albumId),
			title: String(row.albumName),
			url: String(row.url),
		}),
	)
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('the Photos tab on a record', () => {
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

		const apps = await api.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		const enabled: string[] = apps.ok()
			? ((await apps.json()).ocs?.data?.apps ?? [])
			: []
		expect(enabled, 'the Photos app must be enabled').toContain('photos')

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Kademuur ${RUN}`,
				slug: `kademuur-photos-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Photos ${RUN}`,
				slug: `photos-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const object = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}`,
			{ data: { titel: 'Kademuur Oude Haven' } },
		)
		expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
		const body = await object.json()
		uuid = body.id ?? body['@self']?.id

		// An album in NC Photos with one photo, made the way the Photos app does it (WebDAV).
		const upload = await api.put(`${DAV}/files/${ADMIN}/${PHOTO}`, {
			data: JPEG,
			headers: { 'Content-Type': 'image/jpeg' },
		})
		expect(upload.ok(), `photo upload: ${upload.status()}`).toBeTruthy()
		const album = await api.fetch(
			`${DAV}/photos/${ADMIN}/albums/${encodeURIComponent(EXISTING_ALBUM)}`,
			{ method: 'MKCOL' },
		)
		expect(album.ok(), `album create: ${album.status()}`).toBeTruthy()
		const copy = await api.fetch(`${DAV}/files/${ADMIN}/${PHOTO}`, {
			method: 'COPY',
			headers: {
				Destination: `${BASE}${DAV}/photos/${ADMIN}/albums/${encodeURIComponent(EXISTING_ALBUM)}/${PHOTO}`,
			},
		})
		expect(copy.ok(), `photo into album: ${copy.status()}`).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const name of [CREATED_ALBUM, EXISTING_ALBUM]) {
			await api
				.delete(`${DAV}/photos/${ADMIN}/albums/${encodeURIComponent(name)}`)
				.catch(() => {})
		}
		await api.delete(`${DAV}/files/${ADMIN}/${PHOTO}`).catch(() => {})
		if (uuid) {
			await api
				.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`)
				.catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	/**
	 * @e2e integration-photos::surfaces-rendered
	 */
	test('Create new album makes the album in Photos, links it and draws it as a tile that survives a reload', async ({
		page,
	}) => {
		let panel = await openPhotos(page)
		await expect(panel.getByText('No albums linked yet')).toBeVisible()

		await panel.getByRole('button', { name: 'Create new album' }).click()
		const dialog = page.getByRole('dialog', { name: 'Create a new album' })
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('Album name').fill(CREATED_ALBUM)
		await dialog.getByRole('button', { name: 'Create album' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		const created = tile(panel, CREATED_ALBUM)
		await expect(created).toBeVisible({ timeout: 15_000 })
		await expect(created.locator('.cn-photos-tab__name')).toHaveText(
			CREATED_ALBUM,
		)
		await expect(panel.getByText('No albums linked yet')).toHaveCount(0)

		// The tile deep-links into NC Photos, at the album OpenRegister linked
		// (the Photos app addresses an album by its name).
		const links = await linkedAlbums()
		const link = links.find((row) => row.title === CREATED_ALBUM)
		expect(link, 'the created album is linked to the record').toBeTruthy()
		expect(Number(link!.id), 'a real NC Photos album id').toBeGreaterThan(0)
		await expect(created.locator('a.cn-photos-tab__tile-link')).toHaveAttribute(
			'href',
			new RegExp(`/apps/photos/albums/${encodeURIComponent(CREATED_ALBUM)}$`),
		)
		// And the album really exists in NC Photos.
		const inPhotos = await api.fetch(
			`${DAV}/photos/${ADMIN}/albums/${encodeURIComponent(CREATED_ALBUM)}`,
			{ method: 'PROPFIND', headers: { Depth: '0' } },
		)
		expect(inPhotos.status(), 'album present in NC Photos').toBe(207)

		panel = await openPhotos(page)
		await expect(tile(panel, CREATED_ALBUM)).toBeVisible({ timeout: 15_000 })

		// Unlink: the tile goes, the empty state is back, the album itself stays in Photos.
		await tile(panel, CREATED_ALBUM)
			.getByRole('button', { name: 'Unlink album' })
			.click()
		await expect(tile(panel, CREATED_ALBUM)).toHaveCount(0, { timeout: 15_000 })
		await expect(panel.getByText('No albums linked yet')).toBeVisible()
		expect((await linkedAlbums()).map((row) => row.title)).not.toContain(
			CREATED_ALBUM,
		)
		panel = await openPhotos(page)
		await expect(tile(panel, CREATED_ALBUM)).toHaveCount(0)
	})

	/**
	 * @e2e integration-photos::surfaces-rendered
	 */
	test('Link existing album picks a Photos album and draws its tile with its photo count', async ({
		page,
	}) => {
		let panel = await openPhotos(page)
		await panel.getByRole('button', { name: 'Link existing album' }).click()
		const dialog = page.getByRole('dialog', { name: 'Link an existing album' })
		await expect(dialog).toBeVisible()
		const choice = dialog
			.locator('.cn-photo-album-picker__tile')
			.filter({ hasText: EXISTING_ALBUM })
		await expect(choice).toBeVisible({ timeout: 15_000 })
		await choice.getByRole('button').click()
		await dialog.getByRole('button', { name: 'Link album' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		const linked = tile(panel, EXISTING_ALBUM)
		await expect(linked).toBeVisible({ timeout: 15_000 })
		await expect(linked.locator('.cn-photos-tab__badge-count')).toHaveText(
			'1 photo',
		)
		await expect(linked.locator('.cn-photos-tab__name')).toHaveText(
			EXISTING_ALBUM,
		)

		panel = await openPhotos(page)
		await expect(
			tile(panel, EXISTING_ALBUM).locator('.cn-photos-tab__badge-count'),
		).toHaveText('1 photo', { timeout: 15_000 })

		await tile(panel, EXISTING_ALBUM)
			.getByRole('button', { name: 'Unlink album' })
			.click()
		await expect(tile(panel, EXISTING_ALBUM)).toHaveCount(0, { timeout: 15_000 })
		await expect(panel.getByText('No albums linked yet')).toBeVisible()
	})
})
