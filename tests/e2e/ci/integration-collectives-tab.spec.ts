/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LINKING AN EXISTING KNOWLEDGE PAGE TO A RECORD (integration-collectives,
 * Link Existing Pages).
 *
 * A record's Integrations widget has a Collectives tab (CnCollectivesTab). A
 * page written in NC Collectives beforehand is linked to the record through
 * the tab's "Link existing page" picker. The test proves the page is linked,
 * not made: Collectives holds exactly the pages it held before, the tab row
 * names the page and its collective and opens the page in Collectives, the
 * link survives a reload, and unlinking leaves the page in Collectives.
 *
 * Needs the Collectives app (tests/e2e/ci/seed.sh installs it).
 *
 * SELF-CLEANING: the object, register, schema and the collective are removed.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const COLLECTIVES = '/ocs/v2.php/apps/collectives/api/v1.0/collectives'
const RUN = Math.random().toString(36).slice(2, 10)

const COLLECTIVE = `Beheer kunstwerken ${RUN}`
const PAGE = `Werkinstructie schouw ${RUN}`

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
let schemaId = ''
let schemaSlug = ''
let uuid = ''
let collectiveId = 0
let pageId = 0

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

/** Open the record, its Integrations tab and the Collectives tab in it; return the panel. */
async function openKnowledge(page: Page): Promise<Locator> {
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
			.getByTestId('cn-integration-widget-tab-collectives')
			.click({ timeout: 5_000 })
		await expect(
			page.locator('.cn-integration-widget__panel .cn-collectives-tab'),
		).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
	const panel = page.locator('.cn-integration-widget__panel .cn-collectives-tab')
	await expect(panel.locator('.icon-loading, .loading-icon')).toHaveCount(0, {
		timeout: 15_000,
	})
	return panel
}

/** The page rows of the Collectives panel. */
function rows(panel: Locator): Locator {
	return panel.locator('.cn-collectives-tab__row')
}

/** The pages of the test collective, as NC Collectives lists them. */
async function pagesInCollectives(): Promise<Array<{ id: number; title: string }>> {
	const response = await api.get(
		`${COLLECTIVES}/${collectiveId}/pages?format=json`,
	)
	expect(response.ok(), `Collectives pages: ${response.status()}`).toBeTruthy()
	return ((await response.json()).ocs.data.pages ?? []).map(
		(p: { id: number; title: string }) => ({
			id: Number(p.id),
			title: String(p.title),
		}),
	)
}

/** The page ids the record has linked, read from OpenRegister. */
async function linkedPageIds(): Promise<number[]> {
	const response = await api.get(
		`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/collectives`,
	)
	expect(response.ok(), `collectives links: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	return (body.results ?? []).map(
		(row: { pageId?: unknown; data?: { pageId?: unknown } }) =>
			Number(row.pageId ?? row.data?.pageId),
	)
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('linking an existing Knowledge page to a record', () => {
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
		expect(enabled, 'the Collectives app must be enabled').toContain(
			'collectives',
		)

		// A collective with one page, written in NC Collectives the way the app does it.
		const collective = await api.post(`${COLLECTIVES}?format=json`, {
			data: { name: COLLECTIVE },
		})
		expect(
			collective.ok(),
			`collective create: ${collective.status()}`,
		).toBeTruthy()
		collectiveId = Number((await collective.json()).ocs.data.collective.id)
		const landing = (await pagesInCollectives())[0]
		const page = await api.post(
			`${COLLECTIVES}/${collectiveId}/pages/${landing.id}?format=json`,
			{ data: { title: PAGE } },
		)
		expect(page.ok(), `page create: ${page.status()}`).toBeTruthy()
		pageId = Number((await page.json()).ocs.data.page.id)

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Brug ${RUN}`,
				slug: `brug-collectives-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Collectives ${RUN}`,
				slug: `collectives-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const object = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}`,
			{ data: { titel: 'Brug Westervaart' } },
		)
		expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
		const body = await object.json()
		uuid = body.id ?? body['@self']?.id
	})

	test.afterAll(async () => {
		if (collectiveId) {
			await api.delete(`${COLLECTIVES}/${collectiveId}`).catch(() => {})
			await api
				.delete(`${COLLECTIVES}/trash/${collectiveId}?circle=1`)
				.catch(() => {})
		}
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
	 * @e2e integration-collectives::linking-existing-pages-is-supported
	 */
	test('a page from Collectives is linked through the picker without a page being made', async ({
		page,
	}) => {
		const before = await pagesInCollectives()
		expect(before.map((p) => p.title)).toContain(PAGE)

		let panel = await openKnowledge(page)
		await expect(panel).toContainText('No Knowledge pages linked yet')
		await expect(rows(panel)).toHaveCount(0)

		await panel.getByRole('button', { name: 'Link existing page' }).click()
		const dialog = page.getByRole('dialog', { name: 'Link an existing page' })
		await expect(dialog).toBeVisible()
		const choice = dialog
			.locator('.cn-collective-page-picker__row')
			.filter({ hasText: PAGE })
		await expect(choice).toBeVisible({ timeout: 15_000 })
		await expect(choice).toContainText(COLLECTIVE)
		await choice.locator('.cn-collective-page-picker__row-button').click()
		await dialog.getByRole('button', { name: 'Link page' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		// The tab lists the page under its collective and opens it in Collectives.
		const row = rows(panel).filter({ hasText: PAGE })
		await expect(row).toHaveCount(1, { timeout: 15_000 })
		await expect(panel.locator('.cn-collectives-tab__group-header')).toHaveText(
			COLLECTIVE,
		)
		await expect(row.locator('.cn-collectives-tab__subname')).toContainText(
			COLLECTIVE,
		)
		await expect(row.locator('a').first()).toHaveAttribute(
			'href',
			`/index.php/apps/collectives/?fileId=${pageId}`,
		)
		await expect(panel).not.toContainText('No Knowledge pages linked yet')

		// Linked, not made: Collectives holds exactly the pages it held before.
		expect(await linkedPageIds()).toEqual([pageId])
		const after = await pagesInCollectives()
		expect(after.map((p) => p.id).sort()).toEqual(before.map((p) => p.id).sort())

		// The link survives a reload.
		panel = await openKnowledge(page)
		await expect(rows(panel).filter({ hasText: PAGE })).toHaveCount(1, {
			timeout: 15_000,
		})

		// Unlinking removes the row; the page stays in Collectives.
		const linked = rows(panel).filter({ hasText: PAGE })
		await linked.getByRole('button', { name: /actions/i }).click()
		await page.getByRole('menuitem', { name: 'Unlink page' }).click()
		await expect(rows(panel)).toHaveCount(0, { timeout: 15_000 })
		await expect(panel).toContainText('No Knowledge pages linked yet')
		expect(await linkedPageIds()).toEqual([])
		expect((await pagesInCollectives()).map((p) => p.id)).toContain(pageId)
	})
})
