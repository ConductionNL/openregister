/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The filter-sidebar toggle of an admin list view
 * (openspec/specs/admin-list-views/spec.md, "toggleSidebar"), driven on the
 * Webhooks page: the header button flips the filter sidebar from hidden to
 * shown and back, its label follows the state, and the sidebar's own close
 * affordance routes back through the same state so the header button reads
 * "Show filters" again.
 *
 * Read-only: it seeds and changes nothing.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const APP = '/index.php/apps/openregister'

test.use({ storageState: STORAGE_STATE })

test.describe('admin-list-views sidebar toggle', () => {
	/**
	 * @e2e admin-list-views::click-on-the-sidebar-toggle-button-flips-visibility
	 */
	test('the header button shows and hides the filter sidebar', async ({
		page,
	}) => {
		await page.goto(`${APP}/webhooks`, { waitUntil: 'domcontentloaded' })
		const toggle = page.getByRole('button', { name: 'Toggle search sidebar' })
		const sidebar = page.locator('.webhooks-filter-sidebar')

		await expect(toggle).toContainText('Show filters', { timeout: 30_000 })
		await expect(sidebar).toHaveCount(0)

		await toggle.click()
		await expect(sidebar).toBeVisible()
		await expect(toggle).toContainText('Hide filters')

		await toggle.click()
		await expect(sidebar).toHaveCount(0)
		await expect(toggle).toContainText('Show filters')
	})

	/*
	 * Not tagged for admin-list-views::ncappcontents-internal-close-event-...:
	 * the Webhooks sidebar closes through its own `@update:open` handler, not
	 * through NcAppContent's update:showDetails and toggleSidebar, so breaking
	 * toggleSidebar leaves this test green. It still guards the close button.
	 */
	test('closing the sidebar from its own close button flips the header button back', async ({
		page,
	}) => {
		await page.goto(`${APP}/webhooks`, { waitUntil: 'domcontentloaded' })
		const toggle = page.getByRole('button', { name: 'Toggle search sidebar' })
		const sidebar = page.locator('.webhooks-filter-sidebar')

		await expect(toggle).toContainText('Show filters', { timeout: 30_000 })
		await toggle.click()
		await expect(sidebar).toBeVisible()
		await expect(toggle).toContainText('Hide filters')

		await sidebar.getByRole('button', { name: /close/i }).first().click()
		await expect(sidebar).toHaveCount(0)
		await expect(toggle).toContainText('Show filters')
	})
})
