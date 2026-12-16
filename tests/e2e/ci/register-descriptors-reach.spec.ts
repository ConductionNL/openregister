import type { APIRequestContext, Browser, BrowserContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO THE REGISTER DESCRIPTORS PANEL LISTS, AND WHO MAY READ IT.
 *
 * @e2e register-descriptor-admin::an-app-that-declares-no-descriptor
 * @e2e register-descriptor-admin::a-non-administrator-requests-the-inventory
 *
 * - The panel lists only apps that declare a register descriptor. Enabled
 *   apps that ship none (files, dashboard) get no row at all, not a row in
 *   the "missing" state, and the "N declared in total" count is the number
 *   of rows drawn.
 * - A signed-in colleague who is not an administrator but can open the
 *   OpenRegister admin page (its settings are delegated to their group) is
 *   refused the inventory: the panel says so and draws no table.
 *
 * HERMETIC. `e2e-other` and its `e2e-grantees` group come from
 * tests/e2e/ci/seed.sh; the delegation is added here and taken back after.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OTHER = process.env.E2E_OTHER_USER || 'e2e-other'
const PASS = process.env.E2E_SEED_PASSWORD || 'E2e-Share-Pass-123'
const GROUP = 'e2e-grantees'
const SETTINGS_CLASS = 'OCA\\OpenRegister\\Settings\\OpenRegisterAdmin'
const DELEGATION = '/index.php/apps/settings/settings/authorizedgroups/saveSettings'
const INVENTORY = '/index.php/apps/openregister/api/v1/register-descriptors'
const PANEL = '/index.php/settings/admin/openregister#register-descriptors'

let admin: APIRequestContext

/** Set the groups the OpenRegister admin settings are delegated to. */
async function delegateTo(groups: string[]): Promise<void> {
	const res = await admin.post(DELEGATION, {
		data: { newGroups: groups.map((gid) => ({ gid })), class: SETTINGS_CLASS },
	})
	expect(
		res.status(),
		`delegating the OpenRegister settings failed: ${await res.text()}`,
	).toBe(200)
}

/** A browser context signed in through the login form. */
async function signedIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<BrowserContext> {
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {},
		viewport: { width: 1600, height: 1000 },
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.locator('#password').press('Enter')
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30_000,
		waitUntil: 'commit',
	})
	await page.close()
	return context
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
})

test.afterAll(async () => {
	await delegateTo([])
	await admin.dispose()
})

test('an enabled app that declares no descriptor gets no row, and the total is the rows drawn', async ({
	browser,
}) => {
	const apps = await (
		await admin.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json')
	).json()
	const enabled: string[] = apps.ocs?.data?.apps ?? []
	expect(enabled, 'files and dashboard are enabled on this instance').toEqual(
		expect.arrayContaining(['files', 'dashboard']),
	)

	const context = await signedIn(browser, ADMIN, ADMIN_PASS)
	const page = await context.newPage()
	await page.goto(PANEL, { waitUntil: 'domcontentloaded' })
	const panel = page.locator('#register-descriptors')
	await expect(panel.locator('table.descriptors__table')).toBeVisible({
		timeout: 30_000,
	})

	const rows = panel.locator('table.descriptors__table tbody tr')
	const count = await rows.count()
	expect(count, 'openregister declares its own registers').toBeGreaterThan(0)
	const appCells = (await rows.locator('td:first-child').allInnerTexts()).map(
		(text) => text.trim(),
	)

	// The apps without a descriptor are omitted entirely, not listed as absent.
	for (const app of ['files', 'dashboard']) {
		expect(appCells, `${app} declares no descriptor`).not.toContain(app)
	}
	await expect(panel.locator('tbody tr', { hasText: /^files\b/ })).toHaveCount(0)

	// Every row drawn is a declared descriptor, and the total says how many.
	await expect(panel.locator('.descriptors__count--muted')).toHaveText(
		`${count} declared in total`,
	)
	await context.close()
})

test('a signed-in non-administrator who can open the admin page is refused the inventory', async ({
	browser,
}) => {
	await delegateTo([GROUP])

	const context = await signedIn(browser, OTHER, PASS)
	const page = await context.newPage()
	const inventory = page.waitForResponse(
		(response) => new URL(response.url()).pathname === INVENTORY,
		{ timeout: 30_000 },
	)
	await page.goto(PANEL, { waitUntil: 'domcontentloaded' })
	const panel = page.locator('#register-descriptors')
	await expect(
		panel,
		'the delegated colleague reaches the OpenRegister admin page',
	).toBeVisible({ timeout: 30_000 })

	// WHEN the colleague's panel requests the inventory THEN the request is refused.
	expect((await inventory).status()).toBe(403)
	await expect(panel.locator('.descriptors__hint--bad')).toContainText(
		'Could not read the descriptor inventory',
	)
	await expect(panel.locator('.descriptors__hint--bad')).toContainText(
		'must be an admin',
	)
	await expect(panel.locator('table.descriptors__table')).toHaveCount(0)
	await context.close()
})
