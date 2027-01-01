/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the Features & roadmap entry sits and what its two panels are
 * called (openspec/specs/features-roadmap-menu/spec.md).
 *
 * The roadmap proxy is stubbed with `page.route()`, so nothing reaches
 * github.com. The locale test changes the admin's own `language` setting and
 * puts the value it found back in `finally`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const ROADMAP_API = /\/apps\/openregister\/api\/(v1\/)?github\/issues(\?|$)/

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

/**
 * Stub the roadmap read and open the route; resolves once the view is drawn.
 *
 * @param page The page.
 */
async function openRoute(page: Page): Promise<void> {
	await page.route(ROADMAP_API, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: '{"items":[]}',
		}),
	)
	await page.goto('/index.php/apps/openregister/features-roadmap', {
		waitUntil: 'domcontentloaded',
	})
	await page
		.locator('.cn-features-and-roadmap-view')
		.waitFor({ state: 'visible', timeout: 30_000 })
}

/**
 * Set the signed-in admin's UI language.
 *
 * @param request The API context (admin session).
 * @param language A Nextcloud language code.
 */
async function setLanguage(
	request: APIRequestContext,
	language: string,
): Promise<void> {
	const res = await request.put('/ocs/v2.php/cloud/users/admin', {
		headers: OCS,
		form: { key: 'language', value: language },
	})
	expect(res.status(), `could not set the language to ${language}`).toBe(200)
}

test.describe('features-roadmap — entry placement and panel names', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * The entry renders above the settings rows (Personal settings, Admin
	 * settings) in the navigation's bottom block: the footer list with the
	 * entry comes before the settings foldout, open or closed.
	 *
	 * @e2e features-roadmap-menu::mounted-above-settings-in-host-app
	 */
	test('the Features & roadmap row renders above the Settings rows', async ({
		page,
	}) => {
		await openRoute(page)
		const nav = page.locator('#app-navigation-vue')
		const entry = nav.getByRole('link', { name: /Features & roadmap/i })
		const settings = nav
			.locator('.cn-app-nav__settings-list')
			.getByText('Personal settings', { exact: true })
		await expect(entry).toBeVisible()
		// The settings rows live in the navigation's settings foldout
		// ("Advanced"), collapsed on load; open it to measure them.
		await nav.getByTestId('cn-nav-settings').getByRole('button').first().click()
		await expect(settings).toBeVisible()

		const entryBox = await entry.boundingBox()
		const settingsBox = await settings.boundingBox()
		expect(entryBox, 'the entry has no box').not.toBeNull()
		expect(settingsBox, 'the settings row has no box').not.toBeNull()
		expect(
			entryBox!.y + entryBox!.height,
			'the Features & roadmap row is not above the Settings row',
		).toBeLessThanOrEqual(settingsBox!.y)
	})

	/**
	 * In English the panels are called Features and Roadmap. The control is
	 * the same page in Dutch: the Features panel is then called Functies, so
	 * the English names are the locale at work and not fixed text.
	 *
	 * @e2e features-roadmap-menu::english-locale-shows-english-tab-labels
	 */
	test('in English the two panels are Features and Roadmap', async ({
		page,
		request,
	}) => {
		const me = await request.get('/ocs/v2.php/cloud/users/admin', {
			headers: OCS,
		})
		expect(me.status()).toBe(200)
		const original: string = (await me.json()).ocs.data.language || 'en'
		const title = page.locator('.cn-features-and-roadmap-view__title')

		try {
			await setLanguage(request, 'en')
			await openRoute(page)
			await expect(title).toHaveText('Features')
			await page.getByRole('button', { name: /^\s*Show roadmap\s*$/ }).click()
			await expect(title).toHaveText('Roadmap')
			await expect(
				page.getByRole('button', { name: /^\s*Show features\s*$/ }),
			).toBeVisible()

			// CONTROL: the same view in Dutch names the Features panel differently.
			await setLanguage(request, 'nl')
			await openRoute(page)
			await expect(title).toHaveText('Functies')
			await expect(
				page.getByRole('button', { name: /^\s*Show roadmap\s*$/ }),
			).toHaveCount(0)
		} finally {
			await setLanguage(request, original)
		}
	})

	/**
	 * In Dutch the panels are Functies and Roadmap: the shipped nextcloud-vue
	 * catalogue keeps "Roadmap" (spec amended on the 7 Dec 2026 decision).
	 * The toggle buttons are Dutch too, so the page really runs in nl.
	 *
	 * CONTROL: the same page in English reads Features, so "Functies" is the
	 * locale at work.
	 *
	 * @e2e features-roadmap-menu::dutch-locale-shows-dutch-tab-labels
	 */
	test('in Dutch the two panels are Functies and Roadmap', async ({
		page,
		request,
	}) => {
		const me = await request.get('/ocs/v2.php/cloud/users/admin', {
			headers: OCS,
		})
		expect(me.status()).toBe(200)
		const original: string = (await me.json()).ocs.data.language || 'en'
		const title = page.locator('.cn-features-and-roadmap-view__title')

		try {
			await setLanguage(request, 'nl')
			await openRoute(page)
			await expect(title).toHaveText('Functies')
			await page.getByRole('button', { name: /^\s*Toon roadmap\s*$/ }).click()
			await expect(title).toHaveText('Roadmap')
			await expect(
				page.getByRole('button', { name: /^\s*Toon functies\s*$/ }),
			).toBeVisible()

			// CONTROL: in English the Features panel has its English name.
			await setLanguage(request, 'en')
			await openRoute(page)
			await expect(title).toHaveText('Features')
		} finally {
			await setLanguage(request, original)
		}
	})
})
