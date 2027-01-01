/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin opt-out for Features & roadmap, end to end
 * (openspec/specs/features-roadmap-menu/spec.md, "Admin opt-out for the
 * navigation entry").
 *
 * With `openregister::features_roadmap_enabled = false` the navigation hides
 * the entry, a direct visit to the route shows the disabled notice instead of
 * the panel, and the roadmap proxy answers 403 `feature_disabled`. Before
 * 7 Dec 2026 only the proxy honoured the key: the page never carried it, so
 * the entry and the panel stayed.
 *
 * Every assertion has its control in the same test: the key is first removed
 * (the default, enabled) and the same locators must then show the entry and
 * the panel, so the hidden entry and the notice are the flag at work and not
 * a page that failed to render.
 *
 * Self-cleaning: the key is deleted in `finally`, which restores the absent
 * state the instance started in.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const FLAG_PATH =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/features_roadmap_enabled'

const OCS = { 'OCS-APIRequest': 'true' }

const ROADMAP_API = /\/apps\/openregister\/api\/(v1\/)?github\/issues(\?|$)/

const DISABLED_NOTICE = 'This feature has been disabled by your administrator'

/**
 * Open the route and wait until the app's navigation has drawn its entries.
 *
 * @param page The page.
 */
async function openRoute(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/features-roadmap', {
		waitUntil: 'domcontentloaded',
	})
	// The navigation is drawn when its always-present Dashboard entry is.
	await expect(
		page
			.locator('#app-navigation-vue')
			.getByRole('link', { name: /^Dashboard$/ }),
	).toBeVisible({ timeout: 30_000 })
}

/**
 * The Features & roadmap entry in the app navigation.
 *
 * @param page The page.
 */
function roadmapEntry(page: Page) {
	return page
		.locator('#app-navigation-vue')
		.getByRole('link', { name: /Features & roadmap/i })
}

test.describe('features-roadmap — the admin opt-out', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * @e2e features-roadmap-menu::admin-disables-the-feature
	 */
	test('with the flag off the entry is gone, the route shows the notice and the proxy refuses', async ({
		page,
		request,
	}) => {
		// Hermetic: the panel's roadmap read never reaches github.com. Only the
		// GET is stubbed; the POST below must reach the app's own guard.
		await page.route(ROADMAP_API, (route) =>
			route.request().method() === 'GET'
				? route.fulfill({
						status: 200,
						contentType: 'application/json',
						body: '{"items":[]}',
					})
				: route.continue(),
		)

		// CONTROL: the default (key absent) shows the entry and the panel.
		await request.delete(FLAG_PATH, { headers: OCS })
		await openRoute(page)
		await expect(roadmapEntry(page)).toBeVisible()
		await expect(
			page.locator('.cn-features-and-roadmap-view__panel'),
		).toBeVisible({ timeout: 20_000 })
		await expect(page.getByText(DISABLED_NOTICE)).toHaveCount(0)

		try {
			const set = await request.post(FLAG_PATH, {
				headers: OCS,
				form: { value: 'false' },
			})
			expect(set.status(), 'could not write the app-config key').toBe(200)

			await openRoute(page)

			// THEN the navigation does not render the entry,
			await expect(roadmapEntry(page)).toHaveCount(0)
			// AND a direct visit shows the localized notice instead of the tabs,
			await expect(page.getByText(DISABLED_NOTICE)).toBeVisible({
				timeout: 20_000,
			})
			await expect(
				page.locator('.cn-features-and-roadmap-view__panel'),
			).toHaveCount(0)
			await expect(
				page.getByRole('button', { name: /Show roadmap/i }),
			).toHaveCount(0)

			// AND the proxy refuses a direct call with feature_disabled.
			const get = await request.get(
				'/index.php/apps/openregister/api/github/issues',
			)
			expect(get.status()).toBe(403)
			expect(await get.json()).toMatchObject({ error: 'feature_disabled' })
			// The POST goes from the signed-in page with its CSRF token, so the
			// refusal is the flag's and not the CSRF check's (412).
			const post = await page.evaluate(async () => {
				const res = await fetch(
					(window as any).OC.generateUrl(
						'/apps/openregister/api/github/issues',
					),
					{
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: (window as any).OC.requestToken,
						},
						body: JSON.stringify({ title: 'e2e', body: 'e2e' }),
					},
				)
				return { status: res.status, body: await res.text() }
			})
			expect(post.status).toBe(403)
			expect(post.body).toContain('feature_disabled')
		} finally {
			await request.delete(FLAG_PATH, { headers: OCS })
		}

		// Restored: the entry is back, so nothing later inherits a disabled feature.
		await openRoute(page)
		await expect(roadmapEntry(page)).toBeVisible()
	})
})
