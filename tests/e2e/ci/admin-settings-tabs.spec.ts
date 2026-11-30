/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page is one tabbed shell (admin-settings-tabs), in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The jest specs check the tab list, the slots and the fragment helper against
 * stubs. This spec opens the real page in Nextcloud and proves:
 * - `#access` opens the Access tab, and a section of another tab is not mounted;
 * - picking a tab writes its id to the fragment;
 * - an older section link (`#section-llm`, as `lib/Settings/connections.json`
 *   writes it) lands on the Search and text tab with that section in view;
 * - the integration registry is drawn in the Integrations tab and no second
 *   OpenRegister form is drawn below the page.
 *
 * Read-only: it changes no setting.
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister'

test.describe('admin-settings-tabs', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
	test.setTimeout(90_000)

	// @e2e admin-settings::an-administrator-opens-a-tab-by-its-address
	test('an address naming a tab opens that tab and mounts only it', async ({ page }) => {
		await page.goto(`${PAGE}#access`, { waitUntil: 'domcontentloaded' })
		await expect(page.getByRole('tab', { name: 'Access' })).toHaveAttribute('aria-selected', 'true', { timeout: 30_000 })
		await expect(page.locator('#api-tokens')).toHaveCount(1, { timeout: 30_000 })
		await expect(page.locator('#section-llm'), 'a section of another tab is not mounted').toHaveCount(0)
	})

	// @e2e admin-settings::picking-a-tab-changes-the-address
	test('picking a tab writes its id to the fragment', async ({ page }) => {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const tab = page.getByRole('tab', { name: 'Retention and logs' })
		await expect(tab).toBeVisible({ timeout: 30_000 })
		await tab.click()
		await expect(page).toHaveURL(/#retention$/)
		await expect(page.locator('#log-integrity')).toHaveCount(1, { timeout: 30_000 })
	})

	// @e2e admin-settings::a-connections-settings-link-still-lands-on-its-section
	test('an older section link opens the tab that holds the section', async ({ page }) => {
		await page.goto(`${PAGE}#section-llm`, { waitUntil: 'domcontentloaded' })
		await expect(page).toHaveURL(/#search$/, { timeout: 30_000 })
		await expect(page.getByRole('tab', { name: 'Search and text' })).toHaveAttribute('aria-selected', 'true')
		await expect(page.locator('#section-llm')).toBeInViewport({ timeout: 30_000 })
	})

	// @e2e admin-settings::an-administrator-looks-for-an-integrations-status
	test('the integration registry is a tab of the page, not a second form', async ({ page }) => {
		await page.goto(`${PAGE}#integrations`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator('#integration-registry')).toHaveCount(1, { timeout: 30_000 })
		await expect(page.locator('#openregister-integrations-admin'), 'the old PHP form is gone').toHaveCount(0)
	})
})
