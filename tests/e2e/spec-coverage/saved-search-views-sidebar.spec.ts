/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The saved-view surface of the /tables search sidebar
 * (openspec/specs/saved-search-views/spec.md, REQ-001 and REQ-002), driven in
 * the browser against the real /api/v1/views endpoints:
 *
 * 1. Saving the current search sends only query parameters and makes the new
 *    view the active one.
 * 2. Loading a view re-applies its registers, schemas and search terms and
 *    re-runs the search.
 * 3. Deleting the active view clears the active selection.
 * 4. The favorite star sends a PATCH carrying only `favoredBy`.
 * 5. The view list filters on name and description and lists favorites first.
 * 6. A default view is applied when the page opens.
 *
 * Hermetic: it seeds its own schema, register, three objects and views over the
 * API and removes them afterwards. It replaces spec-coverage/saved-search-views.spec.ts,
 * which waited on `/api/views` (the store calls `/api/v1/views`) and so skipped
 * every scenario that needed a saved view.
 */

import type { APIRequestContext, Page, Request } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const VIEWS = `${API}/v1/views`
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
let registerId = 0
let schemaId = 0
const views: number[] = []

/**
 * Create a view over the API.
 *
 * @param body The view fields.
 */
async function seedView(
	body: Record<string, unknown>,
): Promise<Record<string, unknown>> {
	const res = await api.post(VIEWS, {
		data: { isPublic: false, isDefault: false, ...body },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const json = await res.json()
	const view = json.view ?? json
	views.push(Number(view.id))
	return view
}

/**
 * A query block over the seeded register and schema.
 *
 * @param searchTerms The search terms.
 */
function scope(searchTerms: string[] = []) {
	return {
		registers: [registerId],
		schemas: [schemaId],
		searchTerms,
		facetFilters: {},
		enabledFacets: {},
	}
}

/**
 * Open /tables, optionally with a register/schema/q deep link.
 *
 * @param page The page.
 * @param query The query string, without '?'.
 */
async function openTables(page: Page, query = '') {
	await page.goto(
		`/index.php/apps/openregister/tables${query ? `?${query}` : ''}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(page.getByRole('tab', { name: 'Views' })).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Open the sidebar's Views tab.
 *
 * @param page The page.
 */
async function openViewsTab(page: Page) {
	await page.getByRole('tab', { name: 'Views' }).click()
	await expect(page.getByRole('heading', { name: 'Saved views' })).toBeVisible()
}

/**
 * The row of a view in the Views tab.
 *
 * @param page The page.
 * @param name The view name.
 */
function viewRow(page: Page, name: string) {
	return page.locator('.viewRow').filter({
		has: page.locator('.viewRowTitle strong', {
			hasText: new RegExp(`^${name}$`),
		}),
	})
}

/**
 * The titles of the object rows in the result table.
 *
 * @param page The page.
 */
function resultTitles(page: Page) {
	return page.locator('tbody tr').filter({ hasText: RUN })
}

/**
 * Whether a request is a write to the views API.
 *
 * @param method The HTTP method.
 */
function viewsWrite(method: string) {
	return (req: Request) =>
		req.method() === method && req.url().includes('/api/v1/views')
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('saved search views in the /tables sidebar', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Fietsen ${RUN}`,
				slug: `fietsen-${RUN}`,
				properties: { title: { type: 'string', order: 1 } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = Number((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Stalling ${RUN}`,
				slug: `stalling-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = Number((await register.json()).id)
		for (const title of ['Alpha', 'Beta', 'Gamma']) {
			const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
				data: { title: `${title} ${RUN}` },
			})
			expect(res.status(), await res.text()).toBe(201)
		}
	})

	test.afterAll(async () => {
		for (const id of views) await api.delete(`${VIEWS}/${id}`)
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=50`,
		)
		for (const o of (await res.json().catch(() => ({}))).results ?? []) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
			)
		}
		await api.delete(`${API}/registers/${registerId}`)
		await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	/**
	 * @e2e saved-search-views::saving-the-current-search-as-a-new-view-persists-only-query-parameters
	 */
	test('saving the current search sends only its query and makes the view active', async ({
		page,
	}) => {
		await openTables(page, `register=${registerId}&schema=${schemaId}&q=Alpha`)
		await expect(resultTitles(page)).toHaveCount(1, { timeout: 30_000 })

		await page
			.getByRole('button', { name: 'Save current search as view' })
			.click()
		const name = `Alleen Alpha ${RUN}`
		await page.getByRole('textbox', { name: 'View name' }).fill(name)
		const posted = page.waitForRequest(viewsWrite('POST'))
		await page
			.locator('.saveViewForm')
			.getByRole('button', { name: 'Save', exact: true })
			.click()
		const req = await posted
		const body = req.postDataJSON()
		const created = await (await req.response())!.json()
		views.push(Number((created.view ?? created).id))

		expect(body.name).toBe(name)
		expect(body.configuration.registers.map(Number)).toEqual([registerId])
		expect(body.configuration.schemas.map(Number)).toEqual([schemaId])
		expect(body.configuration.searchTerms).toEqual(['Alpha'])
		expect(Object.keys(body.configuration).sort()).toEqual([
			'enabledFacets',
			'facetFilters',
			'registers',
			'schemas',
			'searchTerms',
		])
		for (const uiState of [
			'page',
			'limit',
			'sort',
			'order',
			'columns',
			'visibleColumns',
		]) {
			expect(body).not.toHaveProperty(uiState)
			expect(body.configuration).not.toHaveProperty(uiState)
		}

		// The save is confirmed, the new view is the active one and the form is gone.
		await expect(
			page.getByText('View saved successfully!', { exact: true }),
		).toBeVisible()
		await expect(
			page
				.locator('.activeViewActions')
				.getByRole('textbox', { name: 'View name' }),
		).toHaveValue(name)
		await expect(page.locator('.saveViewForm')).toHaveCount(0)
		await openViewsTab(page)
		await expect(viewRow(page, name)).toHaveClass(/viewRow--active/)
	})

	/**
	 * @e2e saved-search-views::activating-a-view-re-applies-its-configuration-to-the-live-search
	 */
	test('loading a view re-applies its scope and search terms and re-runs the search', async ({
		page,
	}) => {
		const name = `Alleen Beta ${RUN}`
		await seedView({ name, query: scope(['Beta']) })

		await openTables(page)
		await openViewsTab(page)
		await viewRow(page, name).getByRole('button', { name: 'Load view' }).click()

		await expect(viewRow(page, name)).toHaveClass(/viewRow--active/)
		await expect(resultTitles(page)).toHaveCount(1, { timeout: 30_000 })
		await expect(resultTitles(page).first()).toContainText(`Beta ${RUN}`)
		await page.getByRole('tab', { name: 'Search' }).click()
		await expect(
			page
				.locator('.activeViewActions')
				.getByRole('textbox', { name: 'View name' }),
		).toHaveValue(name)
		// The register and schema pickers hold the view's scope again.
		const searchTab = page.getByRole('tabpanel', { name: 'Search' })
		await expect(
			searchTab.getByText(`Stalling ${RUN}`, { exact: true }),
		).toBeVisible()
		await expect(
			searchTab.getByText(`Fietsen ${RUN}`, { exact: true }),
		).toBeVisible()
	})

	/**
	 * @e2e saved-search-views::deleting-the-active-view-clears-the-active-selection
	 */
	test('deleting the active view clears the active selection', async ({
		page,
	}) => {
		const name = `Weg ermee ${RUN}`
		const view = await seedView({ name, query: scope() })

		await openTables(page)
		await openViewsTab(page)
		await viewRow(page, name).getByRole('button', { name: 'Load view' }).click()
		await expect(viewRow(page, name)).toHaveClass(/viewRow--active/)

		await page.getByRole('tab', { name: 'Search' }).click()
		await page
			.locator('.activeViewActions')
			.getByRole('button', { name: 'Delete' })
			.click()
		const dialog = page.getByRole('dialog', { name: 'Delete view' })
		await expect(dialog).toContainText(name)
		const deleted = page.waitForRequest(viewsWrite('DELETE'))
		await dialog.getByRole('button', { name: 'Delete view' }).click()
		expect((await deleted).url()).toContain(`/api/v1/views/${view.id}`)
		// The dialog reports success, then closes by itself.
		await expect(dialog).toContainText('View successfully deleted')
		await expect(dialog).toBeHidden({ timeout: 10_000 })

		await expect(page.locator('.activeViewActions')).toHaveCount(0)
		await expect(
			page.getByRole('button', { name: 'Save current search as view' }),
		).toBeVisible()
		await openViewsTab(page)
		await expect(viewRow(page, name)).toHaveCount(0)
		expect((await api.get(`${VIEWS}/${view.id}`)).status()).toBe(404)
	})

	/**
	 * @e2e saved-search-views::toggling-favorite-patches-only-the-favoredby-array
	 */
	test('the favorite star sends only favoredBy and flips to remove', async ({
		page,
	}) => {
		const name = `Ster ${RUN}`
		const view = await seedView({ name, query: scope() })

		await openTables(page)
		await openViewsTab(page)
		const patched = page.waitForRequest(viewsWrite('PATCH'))
		await viewRow(page, name)
			.getByRole('button', { name: 'Add to favorites' })
			.click()
		const req = await patched
		expect(req.url()).toContain(`/api/v1/views/${view.id}`)
		expect(req.postDataJSON()).toEqual({ favoredBy: [ADMIN] })

		await expect(
			page.getByText('Added to favorites', { exact: true }),
		).toBeVisible()
		await expect(
			viewRow(page, name).getByRole('button', {
				name: 'Remove from favorites',
			}),
		).toBeVisible()
		const stored = await (await api.get(`${VIEWS}/${view.id}`)).json()
		expect((stored.view ?? stored).favoredBy).toEqual([ADMIN])
	})

	/**
	 * @e2e saved-search-views::the-view-list-is-filtered-and-favorite-sorted
	 */
	test('the view list filters on name and description, favorites first', async ({
		page,
	}) => {
		const tag = `lijst${RUN}`
		await seedView({ name: `Mmm ${tag}`, query: scope() })
		await seedView({ name: `Aaa ${tag}`, query: scope() })
		await seedView({
			name: `Bbb zonder label ${RUN}`,
			description: `beschrijving met ${tag.toUpperCase()}`,
			query: scope(),
		})
		const zzz = await seedView({ name: `Zzz ${tag}`, query: scope() })
		await seedView({ name: `Niet in de lijst ${RUN}`, query: scope() })
		const fav = await api.patch(`${VIEWS}/${zzz.id}`, {
			data: { favoredBy: [ADMIN] },
		})
		expect(fav.status(), await fav.text()).toBeLessThan(300)

		await openTables(page)
		await openViewsTab(page)
		await page.getByRole('textbox', { name: 'Search views' }).fill(tag)
		await expect(page.locator('.viewRow .viewRowTitle strong')).toHaveText([
			`Zzz ${tag}`,
			`Aaa ${tag}`,
			`Bbb zonder label ${RUN}`,
			`Mmm ${tag}`,
		])

		await page
			.getByRole('textbox', { name: 'Search views' })
			.fill(`geen-treffer-${RUN}`)
		await expect(page.locator('.viewRow')).toHaveCount(0)
		await expect(page.getByText('No views match your search')).toBeVisible()
	})

	/**
	 * @e2e saved-search-views::the-default-view-is-applied-on-mount
	 */
	test('a default view is applied when the page opens', async ({ page }) => {
		const name = `Standaard ${RUN}`
		const view = await seedView({
			name,
			isDefault: true,
			query: scope(['Gamma']),
		})
		try {
			await openTables(page)
			await expect(resultTitles(page)).toHaveCount(1, { timeout: 30_000 })
			await expect(resultTitles(page).first()).toContainText(`Gamma ${RUN}`)
			await expect(
				page
					.locator('.activeViewActions')
					.getByRole('textbox', { name: 'View name' }),
			).toHaveValue(name)
		} finally {
			// A default view left behind would open every later /tables test on it.
			await api.delete(`${VIEWS}/${view.id}`)
		}
	})
})
