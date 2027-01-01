import type { APIRequestContext, Page } from '@playwright/test'

/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE OBJECTS AND ORGANISATIONS PAGES ARE DECLARED INDEX PAGES
 * (openspec/changes/declarative-pages-own-gap-1, story #21665).
 *
 * Seeds one register with two schemas and an object in each, then checks
 * what a user sees: the objects page lists the schema named in the address,
 * another schema in the address lists that one, a row offers Lock or Unlock
 * by its lock state and opens the object's detail page, the organisations
 * page shows its Status and Quota columns with the active-organisation
 * banner, and an id that does not exist shows the shared not-found state.
 *
 * HERMETIC. It creates its own register, schemas and objects and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = `pag${Date.now().toString(36)}`
const MISSING = '00000000-0000-4000-8000-000000000000'

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial' })

/**
 * Open an app route by its path and wait for the content area.
 *
 * @param page The page
 * @param route The app route, starting with a slash
 */
async function open(page: Page, route: string): Promise<void> {
	await page.goto(`/index.php/apps/openregister${route}`, { waitUntil: 'domcontentloaded' })
	await page.waitForSelector('#app-content-vue, .app-content, main', { timeout: 25_000 })
}

/**
 * The table row that shows a title.
 *
 * @param page The page
 * @param title The row's title
 * @return The row locator
 */
function rowOf(page: Page, title: string) {
	return page.locator('table tbody tr', { hasText: title })
}

/**
 * Open a row's actions menu and return the labels it offers.
 *
 * @param page The page
 * @param title The row's title
 * @return The menu item labels
 */
async function rowActionLabels(page: Page, title: string): Promise<string[]> {
	await rowOf(page, title).getByRole('button', { name: /actions/i }).first().click()
	const menu = page.getByRole('menu').last()
	await expect(menu).toBeVisible()
	const labels = (await menu.getByRole('menuitem').allInnerTexts()).map((text) => text.trim())
	await page.keyboard.press('Escape')
	return labels
}

test.describe('the objects and organisations pages', () => {
	let admin: APIRequestContext
	let registerId: string
	const schemaIds: string[] = []
	const objectIds: string[] = []
	const titles = [`first ${RUN}`, `second ${RUN}`]

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const register = await admin.post(`${API}/registers`, {
			data: { title: `e2e pages ${RUN}`, slug: `e2e-pages-${RUN}` },
		})
		expect(register.ok(), `register create failed: ${await register.text()}`).toBeTruthy()
		registerId = String((await register.json()).id)

		for (const [index, name] of ['alpha', 'beta'].entries()) {
			const schema = await admin.post(`${API}/schemas`, {
				data: {
					title: `e2e ${name} ${RUN}`,
					slug: `e2e-${name}-${RUN}`,
					properties: { title: { type: 'string' } },
				},
			})
			expect(schema.ok(), `schema create failed: ${await schema.text()}`).toBeTruthy()
			schemaIds[index] = String((await schema.json()).id)
		}
		const attach = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				title: `e2e pages ${RUN}`,
				slug: `e2e-pages-${RUN}`,
				schemas: schemaIds.map(Number),
			},
		})
		expect(attach.ok(), `attaching the schemas failed: ${await attach.text()}`).toBeTruthy()

		for (const [index, title] of titles.entries()) {
			const created = await admin.post(`${API}/objects/${registerId}/${schemaIds[index]}`, {
				data: { title },
			})
			expect(created.status(), `object create failed: ${await created.text()}`).toBe(201)
			objectIds[index] = String((await created.json()).id)
		}
	})

	test.afterAll(async () => {
		for (const [index, id] of objectIds.entries()) {
			await admin.delete(`${API}/objects/${registerId}/${schemaIds[index]}/${id}/lock`)
			await admin.delete(`${API}/objects/${registerId}/${schemaIds[index]}/${id}`)
		}
		for (const id of schemaIds) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		await admin.dispose()
	})

	// @e2e openregister-app-manifest::the-objects-page-takes-its-register-and-schema-from-the-address
	test('the objects page lists the register and schema in the address', async ({ page }) => {
		await open(page, `/objects/${registerId}/${schemaIds[0]}`)
		await expect(rowOf(page, titles[0])).toBeVisible({ timeout: 20_000 })
		await expect(page.getByTestId('cn-page-source-picker')).toHaveCount(0)
	})

	// @e2e openregister-app-manifest::another-schema-in-the-address-lists-that-schema
	test('another schema in the address lists that schema', async ({ page }) => {
		await open(page, `/objects/${registerId}/${schemaIds[0]}`)
		await expect(rowOf(page, titles[0])).toBeVisible({ timeout: 20_000 })
		await open(page, `/objects/${registerId}/${schemaIds[1]}`)
		await expect(rowOf(page, titles[1])).toBeVisible({ timeout: 20_000 })
		await expect(rowOf(page, titles[0])).toHaveCount(0)
	})

	// @e2e openregister-app-manifest::an-object-row-can-be-locked-and-unlocked-from-the-list
	test('a row offers Lock when unlocked and Unlock when locked', async ({ page }) => {
		await open(page, `/objects/${registerId}/${schemaIds[0]}`)
		await expect(rowOf(page, titles[0])).toBeVisible({ timeout: 20_000 })
		const unlocked = await rowActionLabels(page, titles[0])
		expect(unlocked).toContain('Lock')
		expect(unlocked).not.toContain('Unlock')

		const locked = await admin.post(`${API}/objects/${registerId}/${schemaIds[0]}/${objectIds[0]}/lock`, {
			data: { process: 'e2e', duration: 600 },
		})
		expect(locked.ok(), `lock failed: ${await locked.text()}`).toBeTruthy()
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(rowOf(page, titles[0])).toBeVisible({ timeout: 20_000 })
		const afterLock = await rowActionLabels(page, titles[0])
		expect(afterLock).toContain('Unlock')
		expect(afterLock).not.toContain('Lock')
	})

	// @e2e openregister-app-manifest::a-row-opens-the-objects-detail-page
	test('a row opens the object detail page', async ({ page }) => {
		await open(page, `/objects/${registerId}/${schemaIds[1]}`)
		await rowOf(page, titles[1]).getByTestId('cn-row-link').click()
		await expect(page).toHaveURL(new RegExp(`/objects/${registerId}/${schemaIds[1]}/${objectIds[1]}(\\?|$)`))
		await expect(page.getByTestId('cn-detail-page-not-found')).toHaveCount(0)
	})

	// @e2e openregister-app-manifest::the-organisations-page-is-an-index-with-quota-and-status-columns
	test('the organisations page shows status, quota and the active organisation', async ({ page }) => {
		await open(page, '/organisation')
		await expect(page.getByRole('columnheader', { name: /Status/ })).toBeVisible({ timeout: 20_000 })
		await expect(page.getByRole('columnheader', { name: /Quota/ })).toBeVisible()
		await expect(page.getByTestId('active-organisation-banner')).toBeVisible()
	})

	// @e2e openregister-app-manifest::a-record-the-reader-may-not-see-shows-the-shared-not-found-state
	test('an object id that does not exist shows the not-found state', async ({ page }) => {
		await open(page, `/objects/${registerId}/${schemaIds[0]}/${MISSING}`)
		await expect(page.getByTestId('cn-detail-page-not-found')).toBeVisible({ timeout: 20_000 })
	})

	// @e2e openregister-app-manifest::a-record-the-reader-may-not-see-shows-the-shared-not-found-state
	test('an organisation id that does not exist shows the not-found state', async ({ page }) => {
		await open(page, `/organisation/${MISSING}`)
		await expect(page.getByTestId('cn-detail-page-not-found')).toBeVisible({ timeout: 20_000 })
	})
})
