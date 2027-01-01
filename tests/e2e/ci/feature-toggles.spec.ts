/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A feature toggle, flipped on the admin page, hides a page (feature-toggle-surface 3.1).
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The PHP tests cover the merge, the refusal and the cache; the library's
 * tests cover `visibleIf.feature` against a stub. This spec drives the whole
 * chain in a browser, on the reference app petstore (coordinator decision
 * 6 Dec 2026: petstore declares `features: [{key: "orders"}]` and gates its
 * Orders menu entry and pages with `visibleIf: {feature: "orders"}`):
 * - the app's Nextcloud admin page draws a Features section from the
 *   declaration, served by OpenRegister's settings plane;
 * - switching Orders off there and saving stores the override, which the
 *   plane's `index` answers;
 * - the app then opens without the Orders menu entry and without the page;
 * - switching it back on brings both back.
 *
 * Without petstore on the instance there is no declaring app: the spec skips.
 * It leaves the toggle on, its declared default, whatever happens.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const APP = 'petstore'
const ADMIN_PAGE = `/index.php/settings/admin/${APP}`
const APP_PAGE = `/index.php/apps/${APP}/`
const SETTINGS = `/index.php/apps/${APP}/api/settings`
const KEY = 'orders'

/**
 * Put the toggle back through the plane, as the admin page does.
 *
 * @param request The API context (admin, basic auth).
 * @param on Whether the toggle is on.
 */
async function setToggle(request: APIRequestContext, on: boolean): Promise<void> {
	const response = await request.put(SETTINGS, {
		data: { features: { [KEY]: on } },
	})
	expect(response.status(), `PUT ${SETTINGS}`).toBe(200)
}

/**
 * Switch the Orders toggle on the admin page and save.
 *
 * @param page The page.
 * @param on Whether to switch it on.
 */
async function flipOnAdminPage(page: Page, on: boolean): Promise<void> {
	await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
	const toggle = page
		.getByRole('checkbox', { name: /Orders/ })
		.or(page.getByRole('switch', { name: /Orders/ }))
	await expect(toggle.first()).toBeVisible({ timeout: 30_000 })
	if ((await toggle.first().isChecked()) !== on) {
		await toggle.first().click({ force: true })
	}
	const save = page.getByRole('button', { name: /^Save/ })
	await save.click()
	await expect(save).toBeDisabled({ timeout: 15_000 })
}

test.describe('feature-toggles', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	// Whether petstore declares the toggle. A skipped test still runs its
	// afterEach, so the reset below must not ask a plane that is not there.
	let declared = false

	test.beforeEach(async ({ request }) => {
		const response = await request.get(SETTINGS)
		const body = response.ok() ? await response.json() : null
		declared = (body?.featureDeclarations ?? []).some(
			(feature: { key?: string }) => feature?.key === KEY,
		)
		test.skip(
			!declared,
			`${APP} is not on this instance or declares no '${KEY}' toggle`,
		)
	})

	test.afterEach(async ({ request }) => {
		if (declared) {
			await setToggle(request, true)
		}
	})

	// @e2e apphost-settings-plane::an-administrator-switches-a-feature-off
	// @e2e apphost-settings-plane::a-page-disappears-when-its-feature-is-off
	test('switching a feature off on the admin page hides its page, on brings it back', async ({
		page,
		request,
	}) => {
		await setToggle(request, true)

		await page.goto(APP_PAGE, { waitUntil: 'domcontentloaded' })
		const ordersEntry = page
			.locator('#app-navigation-vue, nav')
			.getByRole('link', { name: 'Orders', exact: true })
		await expect(
			ordersEntry,
			'on by default: the Orders entry is in the navigation',
		).toBeVisible({ timeout: 30_000 })

		await flipOnAdminPage(page, false)
		const stored = await (await request.get(SETTINGS)).json()
		expect(stored.features?.[KEY], 'the plane answers the override').toBe(false)

		await page.goto(APP_PAGE, { waitUntil: 'domcontentloaded' })
		await expect(
			page
				.locator('#app-navigation-vue, nav')
				.getByRole('link', { name: 'Dashboard', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await expect(ordersEntry, 'off: the Orders entry is gone').toHaveCount(0)

		await page.goto(`${APP_PAGE}orders`, { waitUntil: 'domcontentloaded' })
		await expect(
			page
				.locator('#app-navigation-vue, nav')
				.getByRole('link', { name: 'Dashboard', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			page,
			'off: the Orders route does not open the Orders page',
		).not.toHaveURL(/\/orders$/)

		await flipOnAdminPage(page, true)
		await page.goto(APP_PAGE, { waitUntil: 'domcontentloaded' })
		await expect(ordersEntry, 'on again: the Orders entry is back').toBeVisible({
			timeout: 30_000,
		})
	})

	// @e2e exclude {validator, covered by unit tests}
	test('the plane refuses an undeclared toggle', async ({ request }) => {
		const response = await request.put(SETTINGS, {
			data: { features: { 'no-such-feature': true } },
		})
		expect(response.status()).toBe(422)
		expect(await response.text()).toContain('no-such-feature')
	})
})
