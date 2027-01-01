/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The OpenRegister admin page in the Nextcloud admin panel and its Push
 * notifications section (admin-settings), in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The jest golden specs mount the section against stubs. This spec opens the
 * real page in Nextcloud and proves:
 * - the admin panel lists OpenRegister and its link renders the page;
 * - without notify_push (a clean instance never has it) the page renders to
 *   completion with the "not installed" guidance and an App Store link, in an
 *   information tone, not an error;
 * - the "installed, not yet active" and "active" states render their text,
 *   link (or no link) and tone. The server decides the state from the app
 *   manager and app config; a clean instance cannot install notify_push
 *   without occ, so these two tests rewrite the one initial-state value the
 *   server put in the page (`push_status`) and let everything else run;
 * - the active state's green comes from Nextcloud's `--color-success`.
 *
 * Read-only: it changes no setting.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister'

/**
 * Serve the admin page with the server's `push_status` initial state replaced
 * by `status`; the rest of the page is the server's own response.
 *
 * @param page The page
 * @param status not_installed, unreachable or active
 */
async function withPushStatus(page: Page, status: string): Promise<void> {
	await page.route(`**${PAGE}`, async (route) => {
		if (route.request().resourceType() !== 'document') {
			return route.continue()
		}
		const response = await route.fetch()
		const html = await response.text()
		const value = Buffer.from(JSON.stringify(status)).toString('base64')
		const replaced = html.replace(
			/(id="initial-state-openregister-push_status"\s+value=")[^"]*(")/,
			`$1${value}$2`,
		)
		expect(replaced, 'the server put push_status in the page').not.toBe(html)
		await route.fulfill({ response, body: replaced })
	})
}

test.describe('admin-settings push notifications', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(90_000)

	// @e2e admin-settings::admin-settings-page-appears-in-nextcloud-admin-panel
	test('the admin panel lists OpenRegister and its link renders the page', async ({
		page,
	}) => {
		await page.goto('/index.php/settings/admin', {
			waitUntil: 'domcontentloaded',
		})
		const entry = page
			.getByRole('link', { name: /Open ?Register/ })
			.and(page.locator('a[href$="/settings/admin/openregister"]'))
		await expect(entry).toBeVisible({ timeout: 30_000 })
		await expect(entry).toContainText(/Open ?Register/)
		await entry.click()
		await expect(page).toHaveURL(/\/settings\/admin\/openregister/)
		await expect(page.getByRole('tab', { name: 'General' })).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByRole('tab', { name: 'Notifications' })).toBeVisible()
	})

	// @e2e admin-settings::notifypush-not-installed-shows-installation-guidance
	// @e2e admin-settings::status-detection-does-not-throw-when-notifypush-is-missing
	test('without notify_push the section explains how to install it, as information', async ({
		page,
	}) => {
		const response = await page.goto(`${PAGE}#notifications`, {
			waitUntil: 'domcontentloaded',
		})
		expect(response?.status(), 'the page rendered without a server error').toBe(
			200,
		)
		const section = page.locator('#push-notifications')
		await expect(section).toBeVisible({ timeout: 30_000 })
		const status = section.locator('.push-status').first()
		await expect(status).toContainText(
			'Realtime push not available: the notify_push app is not installed',
		)
		await expect(
			section.getByRole('link', { name: 'Open Nextcloud App Store' }),
		).toHaveAttribute('href', 'https://apps.nextcloud.com/apps/notify_push')
		await expect(
			status,
			'not installed is a valid configuration, not an error',
		).toHaveClass(/push-status--info/)
		await expect(section.locator('.push-status--error')).toHaveCount(0)
		await expect(section).not.toContainText('Realtime push active')
	})

	// @e2e admin-settings::notifypush-installed-but-not-yet-confirmed-active-shows-setup-guidance
	test('installed but no push confirmed shows the configuration guide', async ({
		page,
	}) => {
		await withPushStatus(page, 'unreachable')
		await page.goto(`${PAGE}#notifications`, { waitUntil: 'domcontentloaded' })
		const section = page.locator('#push-notifications')
		await expect(section).toBeVisible({ timeout: 30_000 })
		await expect(section.locator('.push-status').first()).toContainText(
			'notify_push is installed but not yet active',
		)
		await expect(
			section.getByRole('link', { name: 'notify_push configuration guide' }),
		).toHaveAttribute(
			'href',
			'https://github.com/nextcloud/notify_push#configuration',
		)
		await expect(section).not.toContainText(
			'the notify_push app is not installed',
		)
	})

	// @e2e admin-settings::notifypush-active-shows-green-status
	// @e2e admin-settings::status-indicator-uses-css-variables
	test('an active push shows a green status in the theme colour and no action link', async ({
		page,
	}) => {
		await withPushStatus(page, 'active')
		await page.goto(`${PAGE}#notifications`, { waitUntil: 'domcontentloaded' })
		const section = page.locator('#push-notifications')
		await expect(section).toBeVisible({ timeout: 30_000 })
		const status = section.locator('.push-status').first()
		await expect(status).toContainText('Realtime push active')
		await expect(status).toHaveClass(/push-status--success/)
		await expect(
			status.getByRole('link'),
			'no action link when push is active',
		).toHaveCount(0)

		const colours = await status
			.locator('.push-status__badge')
			.evaluate((badge) => {
				const probe = document.createElement('span')
				probe.style.color = 'var(--color-success)'
				document.body.appendChild(probe)
				const theme = getComputedStyle(probe).color
				probe.remove()
				return { badge: getComputedStyle(badge).color, theme }
			})
		expect(colours.theme, 'the theme defines --color-success').not.toBe('')
		expect(colours.badge, 'the green is the theme success colour').toBe(
			colours.theme,
		)
	})
})
