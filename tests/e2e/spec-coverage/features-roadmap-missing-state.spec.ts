/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Features & roadmap route without its `features_roadmap_features`
 * initial state (openspec/specs/features-roadmap-menu/spec.md, "Manifest
 * consumption in the app").
 *
 * The test takes the state away itself: it intercepts the route's HTML and
 * removes any `initial-state-openregister-features_roadmap_features` input
 * before the browser sees it, so the scenario holds whether or not the server
 * carries the manifest. The roadmap proxy is stubbed; nothing is written.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const ROUTE = '/index.php/apps/openregister/features-roadmap'

const ROADMAP_API = /\/apps\/openregister\/api\/(v1\/)?github\/issues(\?|$)/

const FEATURES_STATE =
	/<input[^>]*id="initial-state-openregister-features_roadmap_features"[^>]*>/g

test.describe('features-roadmap — without the features initial state', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * @e2e features-roadmap-menu::missing-initial-state-degrades-to-the-empty-state
	 */
	test('the Features panel shows the documented empty state, not an error', async ({
		page,
	}) => {
		const pageErrors: string[] = []
		page.on('pageerror', (error) => pageErrors.push(error.message))

		await page.route(ROADMAP_API, (route) =>
			route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: '{"items":[]}',
			}),
		)
		let served = ''
		await page.route(
			(url) => url.pathname === ROUTE,
			async (route) => {
				const response = await route.fetch()
				served = (await response.text()).replace(FEATURES_STATE, '')
				await route.fulfill({ response, body: served })
			},
		)

		await page.goto(ROUTE, { waitUntil: 'domcontentloaded' })

		// The page the browser got carries no features state, but is the app.
		expect(served, 'the route was not intercepted').toContain(
			'id="openregister"',
		)
		expect(served).not.toContain(
			'initial-state-openregister-features_roadmap_features',
		)

		const panel = page.locator('.cn-features-and-roadmap-view__panel')
		await expect(panel.locator('.cn-features-tab')).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			panel.locator('.cn-features-tab .empty-content__name'),
		).toHaveText('No features documented yet')
		await expect(panel.locator('.cn-features-tab__title')).toHaveCount(0)

		// CONTROL: the same panel is live; it swaps to the roadmap and its own
		// empty state, so the message above is a render and not a dead page.
		await page.getByRole('button', { name: /Show roadmap/i }).click()
		await expect(
			panel.locator('.cn-roadmap-tab .empty-content__name'),
		).toHaveText('No roadmap items yet')
		expect(pageErrors, `the page threw: ${pageErrors.join('; ')}`).toHaveLength(
			0,
		)
	})
})
