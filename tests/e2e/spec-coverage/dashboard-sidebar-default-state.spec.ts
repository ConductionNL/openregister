/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard's right-hand sidebar starts closed and opens with Nextcloud's
 * own toggle (openspec/specs/dashboard-sidebar-default-state/spec.md).
 *
 * Every test opens the app with a full page load, because that is where the
 * toggle used to be missing: the sidebar mounted before NcContent's
 * #content-vue was in the document, so NcAppSidebar's teleported "Open
 * sidebar" button found no target and the closed sidebar could not be opened
 * until the user navigated away and back.
 *
 * SELF-CLEANING. One schema and two registers are created under a per-run slug
 * and removed in `afterAll`; nothing else is written.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const RUN_ID = `dsb${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
}

/**
 * Create one entity over the API and return its id.
 *
 * @param request The API context (admin session).
 * @param url The collection URL.
 * @param data The body.
 */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(resp.status(), `POST ${url} is accepted`).toBeLessThan(300)
	return String((await resp.json()).id)
}

/**
 * Load a route of the app from scratch and wait until the shell has drawn.
 *
 * @param page The page.
 * @param route The app route, '' for the dashboard.
 */
async function load(page: Page, route: string): Promise<void> {
	await page.goto(`${APP}/${route}`, { waitUntil: 'domcontentloaded' })
	await page
		.locator('#content-vue .app-navigation')
		.waitFor({ state: 'visible', timeout: 30_000 })
}

/**
 * The value of one row of a sidebar statistics table, as a number.
 *
 * @param section The sidebar section holding the table.
 * @param label The row label.
 */
async function rowCount(section: Locator, label: string): Promise<number> {
	const row = section.locator('tbody tr').filter({
		has: section
			.page()
			.locator('th', { hasText: new RegExp(`^\\s*${label}\\s*$`) }),
	})
	return Number(
		(await row.locator('td').first().innerText()).replace(/[^\d]/g, ''),
	)
}

test.describe.configure({ mode: 'serial' })

test.describe('dashboard sidebar — closed by default, opened with the toggle', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1440, height: 900 } })
	test.setTimeout(120_000)

	let schemaId = ''
	const registers: Array<{ id: string; title: string }> = []

	test.beforeAll(async ({ request }) => {
		schemaId = await create(request, `${API}/schemas`, {
			title: `Zijbalk ${RUN_ID}`,
			slug: `${RUN_ID}-zijbalk`,
			properties: { naam: { type: 'string' } },
		})
		for (const suffix of ['oost', 'west']) {
			const title = `Zijbalk ${suffix} ${RUN_ID}`
			registers.push({
				id: await create(request, `${API}/registers`, {
					title,
					slug: `${RUN_ID}-${suffix}`,
					schemas: [Number(schemaId)],
				}),
				title,
			})
		}
	})

	test.afterAll(async ({ request }) => {
		for (const register of registers) {
			await request.delete(`${API}/registers/${register.id}`)
		}
		if (schemaId) {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
	})

	/**
	 * On the dashboard the sidebar is in the page but hidden, and the
	 * dashboard content takes the room: the main content reaches the right
	 * edge of the app frame, where an open sidebar would sit.
	 *
	 * @e2e dashboard-sidebar-default-state::landing-on-the-dashboard
	 */
	test('the dashboard loads with its sidebar closed and the content unobstructed', async ({
		page,
	}) => {
		await load(page, '')
		const sidebar = page.locator('aside.dashboard-sidebar')
		await expect(sidebar).toBeAttached()
		await expect(sidebar).toBeHidden()

		const content = page.locator('#content-vue > main.app-content')
		await expect(content).toBeVisible()
		const box = await content.boundingBox()
		const frame = await page.locator('#content-vue').boundingBox()
		expect(box, 'the dashboard content has a box').not.toBeNull()
		expect(frame, 'the app frame has a box').not.toBeNull()
		const right = (b: { x: number; width: number } | null): number =>
			Math.round((b?.x ?? 0) + (b?.width ?? 0))
		expect(
			right(box),
			"the content runs to the app frame's right edge",
		).toBeGreaterThanOrEqual(right(frame) - 1)
	})

	/**
	 * The registers overview keeps its sidebar open on load, so the closed
	 * default is the dashboard's alone. Coming back to the dashboard in the
	 * same page closes it again.
	 *
	 * @e2e dashboard-sidebar-default-state::other-views-are-unaffected
	 */
	test('the registers overview still opens with its sidebar open', async ({
		page,
	}) => {
		await load(page, 'registers')
		const sidebar = page.locator('#content-vue aside.app-sidebar')
		await expect(sidebar).toBeVisible({ timeout: 30_000 })
		await expect(sidebar).not.toHaveClass(/dashboard-sidebar/)
		await expect(page.locator('#content-vue .app-sidebar__toggle')).toHaveCount(
			0,
		)

		await load(page, '')
		await expect(page.locator('aside.dashboard-sidebar')).toBeHidden()
	})

	/**
	 * Nextcloud's "Open sidebar" toggle is there on a fresh load and opens
	 * the sidebar on its Overview tab with the filters and statistics; the
	 * sidebar's close button closes it and brings the toggle back.
	 *
	 * @e2e dashboard-sidebar-default-state::opening-the-sidebar-via-the-toggle
	 */
	test('the toggle opens the sidebar on its overview tab and closing brings it back', async ({
		page,
	}) => {
		await load(page, '')
		const sidebar = page.locator('aside.dashboard-sidebar')
		const toggle = page.getByRole('button', { name: 'Open sidebar' })
		await expect(toggle).toBeVisible({ timeout: 30_000 })

		await toggle.click()
		await expect(sidebar).toBeVisible()
		await expect(toggle).toHaveCount(0)
		await expect(sidebar.locator('.app-sidebar-header__mainname')).toHaveText(
			'Dashboard',
		)
		// One tab: no tab bar, the Overview panel is the active section.
		await expect(sidebar.locator('#tab-overview-tab')).toHaveClass(
			/app-sidebar__tab--active/,
		)
		await expect(sidebar.locator('#tab-overview-tab')).toHaveAttribute(
			'aria-label',
			'Overview',
		)
		await expect(
			sidebar.getByRole('heading', { name: 'Filter statistics' }),
		).toBeVisible()
		await expect(sidebar.getByRole('heading', { name: 'Totals' })).toBeVisible()

		await sidebar.getByRole('button', { name: 'Close sidebar' }).click()
		await expect(sidebar).toBeHidden()
		await expect(toggle).toBeVisible()
	})

	/**
	 * Once open, the sidebar shows the register and schema filters, the
	 * system totals (registers counted from the server) and the orphaned
	 * items, and the register filter still works: picking one of the seeded
	 * registers makes the totals count that one register.
	 *
	 * @e2e dashboard-sidebar-default-state::sidebar-content-unchanged-once-open
	 */
	test('filters, totals and orphaned items render and the register filter scopes the totals', async ({
		page,
		request,
	}) => {
		const listed = await request.get(`${API}/registers?_limit=1000`, {
			headers: { Accept: 'application/json' },
		})
		expect(listed.status()).toBe(200)
		const registerTotal = (await listed.json()).results.length
		expect(
			registerTotal,
			'both seeded registers are listed',
		).toBeGreaterThanOrEqual(2)

		await load(page, '')
		await page.getByRole('button', { name: 'Open sidebar' }).click()
		const sidebar = page.locator('aside.dashboard-sidebar')
		await expect(sidebar).toBeVisible()

		await expect(sidebar.locator('label[for="registerSelect"]')).toHaveText(
			'Register',
		)
		await expect(sidebar.locator('label[for="schemaSelect"]')).toHaveText(
			'Schema',
		)

		const totals = sidebar
			.locator('.section')
			.filter({ has: page.getByRole('heading', { name: 'Totals' }) })
		const orphaned = sidebar
			.locator('.section')
			.filter({ has: page.getByRole('heading', { name: 'Orphaned items' }) })
		await expect(totals.locator('table')).toBeVisible({ timeout: 30_000 })
		await expect(orphaned.locator('table')).toBeVisible({ timeout: 30_000 })
		await expect
			.poll(() => rowCount(totals, 'Registers'), {
				message: 'Registers counts every register',
				timeout: 30_000,
			})
			.toBe(registerTotal)

		const picked = registers[0].title
		await sidebar.locator('#registerSelect').click()
		await page.keyboard.type(picked)
		await expect(page.locator('.vs__dropdown-option')).toHaveText([picked])
		await page.keyboard.press('Enter')
		await expect(
			sidebar.locator('#registerSelect').locator('..').locator('..'),
		).toContainText(picked)
		await expect
			.poll(() => rowCount(totals, 'Registers'), {
				message: 'Registers counts the picked register only',
				timeout: 30_000,
			})
			.toBe(1)
		await expect
			.poll(() => rowCount(totals, 'Schemas'), {
				message: "Schemas counts the picked register's one schema",
				timeout: 30_000,
			})
			.toBe(1)
	})
})
