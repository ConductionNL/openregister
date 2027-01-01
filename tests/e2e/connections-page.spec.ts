/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Connections page: every outside connection OpenRegister has, on one
 * page, with a status integriq can back (adopt-connection-registry).
 *
 * WHERE THE ROWS COME FROM. The rows are integriq's `app_connection` objects,
 * synced from lib/Settings/connections.json with `app` equal to `openregister`.
 * OpenRegister writes no row: a test or a save sends integriq a report or a
 * refresh, and integriq decides the status (hydra connection-registry D4). So
 * this spec needs integriq installed; tests/e2e/ci/seed.sh installs it.
 *
 * Every scenario is read off the page: row titles and their order, the status
 * and message cells, the Open settings links, the Add integration action, and
 * the GitHub token saved through the API tokens section of the admin settings.
 * The API is used only to seed a row of another app and to restore what a test
 * changed.
 *
 * HERMETIC: the other app's row is created and removed by the test that needs
 * it; the GitHub token is put back to what it was before the test.
 *
 * @e2e app-connections::the-declaration-lists-the-sixteen-connections
 * @e2e app-connections::a-settings-link-lands-on-a-section-that-exists
 * @e2e app-connections::a-seam-nothing-calls-reads-not-available
 * @e2e app-connections::the-page-opens-on-openregisters-own-rows
 * @e2e app-connections::add-integration-goes-to-integriq
 * @e2e app-connections::saving-a-github-token-asks-integriq-to-look-again
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from './base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const APP_BASE = '/index.php/apps/openregister'
const CONNECTIONS_API = `${APP_BASE}/api/objects/integriq/app_connection`
const TOKENS_API = `${APP_BASE}/api/settings/api-tokens`
/** The raw app setting behind the GitHub token, for the snapshot and its restore (the tokens API masks it). */
const GITHUB_KEY =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/github_api_token'
const RUN = Math.random().toString(36).slice(2, 8)

/** The titles lib/Settings/connections.json declares, in declared order. */
const DECLARED_TITLES = [
	'LLM provider',
	'OpenAnonymiser',
	'Translation provider',
	'DSAR identity check',
	'DSAR regulator escalation',
	'e-Depot',
	'GitHub',
	'GitLab',
	'BRP',
	'KvK',
	'OpenCorporates',
	'OpenProject',
	'XWiki',
	'Text and WhatsApp messages',
	'PDOK',
	'Office converter',
]

/** The statuses a row may render (app-connections: the page opens on OpenRegister's own rows). */
const STATUS_LABELS = [
	'Configured',
	'Limited',
	'Not configured',
	'Simulated',
	'Not available',
	'Error',
]

/** Rows that link into the admin settings, and the element id each link names. */
const LINKED: Record<string, string> = {
	'LLM provider': 'section-llm',
	OpenAnonymiser: 'section-text-extraction',
	GitHub: 'api-tokens',
	GitLab: 'api-tokens',
}

let api: APIRequestContext

/** The body rows of the Connections table. */
function bodyRows(page: Page): Locator {
	return page.locator('.cn-index-page tbody tr')
}

/** The table row with a cell that reads exactly this title. */
function row(page: Page, title: string): Locator {
	return bodyRows(page).filter({
		has: page.getByRole('cell', { name: title, exact: true }),
	})
}

/** The 1-based position of the column with this header. */
async function column(page: Page, header: string): Promise<number> {
	const headers = (
		await page.locator('.cn-index-page thead th').allInnerTexts()
	).map((text) => text.trim())
	const index = headers.indexOf(header)
	expect(
		index,
		`column ${header} in ${headers.join(', ')}`,
	).toBeGreaterThanOrEqual(0)
	return index + 1
}

/** The cell of a row in the column with this header. */
async function cell(page: Page, title: string, header: string): Promise<Locator> {
	return row(page, title).locator(`td:nth-child(${await column(page, header)})`)
}

/** Every body cell of one column, top to bottom. */
async function columnTexts(page: Page, header: string): Promise<string[]> {
	return (
		await bodyRows(page)
			.locator(`td:nth-child(${await column(page, header)})`)
			.allInnerTexts()
	).map((text) => text.trim())
}

/** The row titles in the order the page draws them. */
async function titles(page: Page): Promise<string[]> {
	return columnTexts(page, 'Title')
}

/** Open the Connections page by URL, with the menu entry's preset. */
async function openConnections(page: Page): Promise<void> {
	await page.goto(`${APP_BASE}/settings/connections?app=openregister`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(row(page, 'Office converter')).toBeVisible({ timeout: 30_000 })
}

/** The GitHub token saved on the instance, unmasked ('' when none). */
async function githubToken(): Promise<string> {
	const res = await api.get(GITHUB_KEY, {
		headers: { Accept: 'application/json' },
	})
	expect(res.ok(), await res.text()).toBe(true)
	return String((await res.json()).ocs?.data?.data ?? '')
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('Connections', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		api = await playwrightRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		await api.dispose()
	})

	/**
	 * @e2e app-connections::the-declaration-lists-the-sixteen-connections
	 */
	test("lists the sixteen declared connections in declared order, all of them OpenRegister's", async ({
		page,
	}) => {
		await openConnections(page)
		expect(await titles(page)).toEqual(DECLARED_TITLES)

		// Every row the page drew is an openregister row in integriq's registry.
		const res = await api.get(`${CONNECTIONS_API}?app=openregister&_limit=200`)
		expect(res.ok(), await res.text()).toBe(true)
		const rows = (await res.json()).results as Array<{
			app: string
			title: string
		}>
		expect(rows.map((r) => r.title).sort()).toEqual([...DECLARED_TITLES].sort())
		expect(new Set(rows.map((r) => r.app))).toEqual(new Set(['openregister']))
	})

	/**
	 * @e2e app-connections::the-page-opens-on-openregisters-own-rows
	 */
	test('opened from the settings foldout, it lists only OpenRegister rows, each with a known status', async ({
		page,
	}) => {
		const other = `Other app connection ${RUN}`
		const seeded = await api.post(CONNECTIONS_API, {
			data: {
				app: `e2eother${RUN}`,
				key: `probe-${RUN}`,
				title: other,
				status: 'configured',
				order: 1,
			},
		})
		expect(seeded.status(), await seeded.text()).toBe(201)
		const otherId = (await seeded.json())['@self'].id
		try {
			await page.goto(`${APP_BASE}/`, { waitUntil: 'domcontentloaded' })
			// The Integration group of the app navigation starts folded.
			const navigation = page.locator('.app-navigation')
			const entry = navigation.getByRole('link', {
				name: 'Connections',
				exact: true,
			})
			await expect(entry).toHaveCount(0)
			await navigation.getByText('Integration', { exact: true }).click()
			await entry.click()
			await expect(page).toHaveURL(/\/settings\/connections\?app=openregister/)
			await expect(row(page, 'Office converter')).toBeVisible({
				timeout: 30_000,
			})

			expect(await titles(page)).toEqual(DECLARED_TITLES)
			await expect(row(page, other)).toHaveCount(0)
			const statuses = await columnTexts(page, 'Status')
			expect(statuses).toHaveLength(16)
			for (const status of statuses) {
				expect(STATUS_LABELS).toContain(status)
			}
		} finally {
			await api.delete(`${CONNECTIONS_API}/${otherId}`)
		}
	})

	/**
	 * @e2e app-connections::a-settings-link-lands-on-a-section-that-exists
	 */
	test('every Open settings link lands on an element that exists', async ({
		page,
	}) => {
		await openConnections(page)
		const titleColumn = await column(page, 'Title')
		const linked = (
			await bodyRows(page)
				.filter({ has: page.getByRole('link', { name: 'Open settings' }) })
				.locator(`td:nth-child(${titleColumn})`)
				.allInnerTexts()
		).map((text) => text.trim())
		expect(linked.sort()).toEqual(Object.keys(LINKED).sort())

		for (const [title, anchor] of Object.entries(LINKED)) {
			await openConnections(page)
			const link = row(page, title).getByRole('link', {
				name: 'Open settings',
			})
			await expect(link).toHaveAttribute(
				'href',
				new RegExp(`/settings/admin/openregister#${anchor}$`),
			)
			// The link opens the admin settings in a new tab.
			const [settings] = await Promise.all([
				page.context().waitForEvent('page'),
				link.click(),
			])
			await settings.waitForLoadState('domcontentloaded')
			// The admin page has tabs (admin-settings-tabs): it opens the tab that
			// holds the section and puts that tab in the fragment.
			await expect(settings).toHaveURL(/\/settings\/admin\/openregister(#|$)/)
			await expect(settings.locator(`#${anchor}`)).toHaveCount(1, {
				timeout: 30_000,
			})
			await expect(settings.locator(`#${anchor}`)).toBeVisible()
			await settings.close()
		}
	})

	/**
	 * @e2e app-connections::a-seam-nothing-calls-reads-not-available
	 */
	test('the office converter row reads Not available and says nothing calls it', async ({
		page,
	}) => {
		await openConnections(page)
		await expect(await cell(page, 'Office converter', 'Status')).toHaveText(
			'Not available',
		)
		await expect(await cell(page, 'Office converter', 'Message')).toContainText(
			/nothing calls the converter/i,
		)
	})

	/**
	 * @e2e app-connections::add-integration-goes-to-integriq
	 */
	test('sends Add integration to integriq instead of offering a form', async ({
		page,
	}) => {
		await openConnections(page)

		await expect(page.locator('[data-testid="cn-cta-primary"]')).toHaveCount(0)
		await expect(
			page.getByRole('button', { name: 'Add', exact: true }),
		).toHaveCount(0)

		await page.locator('[data-testid="cn-actions"] button').first().click()
		await Promise.all([
			page.waitForURL(
				/\/apps\/integriq\/connections\?app=openregister&link=1$/,
				{ timeout: 30_000 },
			),
			page.getByRole('menuitem', { name: 'Add integration' }).click(),
		])
	})

	/**
	 * @e2e app-connections::saving-a-github-token-asks-integriq-to-look-again
	 */
	test('a GitHub token saved in the API tokens section turns the GitHub row Configured', async ({
		page,
	}) => {
		const before = await githubToken()
		const headers = { 'Content-Type': 'application/json' }
		try {
			// Start from no token: the row reads Not configured.
			const cleared = await api.post(TOKENS_API, {
				headers,
				data: { github_token: '' },
			})
			expect(cleared.ok(), await cleared.text()).toBe(true)
			expect(await githubToken()).toBe('')
			await openConnections(page)
			await expect(await cell(page, 'GitHub', 'Status')).toHaveText(
				'Not configured',
			)

			// Save a token the way an admin does: Open settings on the GitHub row (a new tab).
			const [settings] = await Promise.all([
				page.context().waitForEvent('page'),
				row(page, 'GitHub')
					.getByRole('link', { name: 'Open settings' })
					.click(),
			])
			const field = settings.locator('#github-token')
			await expect(field).toBeVisible({ timeout: 30_000 })
			await field.fill(`e2e-connections-${RUN}`)
			const section = settings.locator('#api-tokens')
			await section.getByRole('button', { name: 'Save token' }).first().click()
			await expect(section.getByText('Token saved').first()).toBeVisible({
				timeout: 30_000,
			})
			expect(await githubToken()).toBe(`e2e-connections-${RUN}`)
			await settings.close()

			// The next load of the Connections page reads Configured.
			await expect
				.poll(
					async () => {
						await openConnections(page)
						return (
							await (await cell(page, 'GitHub', 'Status')).innerText()
						).trim()
					},
					{ timeout: 30_000 },
				)
				.toBe('Configured')
		} finally {
			// Back to what the instance had, unmasked.
			if (before === '') {
				await api.delete(GITHUB_KEY)
			} else {
				await api.post(GITHUB_KEY, { form: { value: before } })
			}
		}
	})
})
