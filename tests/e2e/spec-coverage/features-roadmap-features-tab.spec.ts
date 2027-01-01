/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Features panel draws from the `features_roadmap_features` initial
 * state, and the route's chrome in Dutch
 * (openspec/specs/features-roadmap-menu/spec.md).
 *
 * The features list is the page's own initial state. Each test intercepts the
 * route's HTML and swaps that one input for the list the scenario names, so
 * the order and the links asserted are exactly the scenario's and do not
 * follow whatever docs/features.json ships today. Everything after the swap
 * is the real app: the route, the view from @conduction/nextcloud-vue and its
 * sorter. The roadmap proxy is stubbed; nothing reaches github.com and
 * nothing is written, except the admin's language, which the Dutch test puts
 * back in `finally`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const ROUTE = '/index.php/apps/openregister/features-roadmap'

const ROADMAP_API = /\/apps\/openregister\/api\/(v1\/)?github\/issues(\?|$)/

const FEATURES_STATE =
	/<input[^>]*id="initial-state-openregister-features_roadmap_features"[^>]*>/g

const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

interface Feature {
	slug: string
	title: string
	summary: string
	status?: string
	docsUrl?: string
}

/**
 * Open the route with `features` as its features initial state.
 *
 * Any state input the server rendered is removed and one carrying `features`
 * is put in its place, so the test holds whether or not the installed app
 * ships a manifest.
 *
 * @param page The page.
 * @param features The list the Features panel receives.
 */
async function openWithFeatures(page: Page, features: Feature[]): Promise<void> {
	await page.route(ROADMAP_API, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: '{"items":[]}',
		}),
	)
	const encoded = Buffer.from(JSON.stringify(features), 'utf8').toString('base64')
	const input = `<input type="hidden" id="initial-state-openregister-features_roadmap_features" value="${encoded}">`
	let served = ''
	await page.route(
		(url) => url.pathname === ROUTE,
		async (route) => {
			const response = await route.fetch()
			served = (await response.text()).replace(FEATURES_STATE, '')
			served = served.replace(/(<body[^>]*>)/, `$1${input}`)
			await route.fulfill({ response, body: served })
		},
	)

	await page.goto(ROUTE, { waitUntil: 'domcontentloaded' })
	expect(served, 'the route was not intercepted').toContain('id="openregister"')
	await page
		.locator('.cn-features-and-roadmap-view__panel .cn-features-tab')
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

test.describe('features-roadmap — the Features panel and its Dutch chrome', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * The list arrives out of order and mixes case; the panel shows the cards
	 * by title, alphabetically and case-insensitively. A plain code-point sort
	 * would put "Zaken" before "audit trail", and the source order is neither.
	 *
	 * @e2e features-roadmap-menu::alphabetical-ordering
	 */
	test('the Features panel lists the features alphabetically by title', async ({
		page,
	}) => {
		await openWithFeatures(page, [
			{ slug: 'zaken', title: 'Zaken', summary: 'Cases.' },
			{ slug: 'audit', title: 'audit trail', summary: 'Who changed what.' },
			{ slug: 'mdm', title: 'Master data', summary: 'One golden record.' },
			{ slug: 'beta', title: 'Bulk import', summary: 'Load a spreadsheet.' },
		])

		const titles = page.locator(
			'.cn-features-and-roadmap-view__panel .cn-features-tab__title',
		)
		await expect(titles).toHaveCount(4)
		await expect(titles).toHaveText([
			'audit trail',
			'Bulk import',
			'Master data',
			'Zaken',
		])
	})

	/**
	 * A feature with an absolute docsUrl renders a link to it that opens in a
	 * new tab without handing the opener or the referrer to the target.
	 *
	 * CONTROL: a feature without docsUrl in the same list renders no link, so
	 * the anchor asserted belongs to the feature that named the URL.
	 *
	 * @e2e features-roadmap-menu::feature-docsurl-link-safety
	 */
	test('a feature docsUrl link opens in a new tab with noopener noreferrer', async ({
		page,
	}) => {
		await openWithFeatures(page, [
			{
				slug: 'with-docs',
				title: 'Alpha with docs',
				summary: 'Has a page.',
				docsUrl: 'https://example.invalid/spec',
			},
			{
				slug: 'without-docs',
				title: 'Beta without docs',
				summary: 'Has no page.',
			},
		])

		const cards = page.locator(
			'.cn-features-and-roadmap-view__panel .cn-features-tab__card',
		)
		await expect(cards).toHaveCount(2)

		const withDocs = cards.filter({ hasText: 'Alpha with docs' })
		const link = withDocs.locator('a[href="https://example.invalid/spec"]')
		await expect(link).toHaveCount(1)
		await expect(link).toHaveAttribute('target', '_blank')
		await expect(link).toHaveAttribute('rel', 'noopener noreferrer')

		// CONTROL: no docsUrl, no external link on that card.
		await expect(
			cards
				.filter({ hasText: 'Beta without docs' })
				.locator('a[href^="https://"]'),
		).toHaveCount(0)
	})

	/**
	 * In Dutch the route's chrome is Dutch: the title of the panel, both panel
	 * names (the toggle swaps them) and the "Suggest feature" link.
	 *
	 * CONTROL: the same route in English shows the English link label, so the
	 * Dutch strings are the locale at work and not fixed text.
	 *
	 * @e2e features-roadmap-menu::nl-locale-translates-all-route-chrome
	 */
	test('in Dutch the title, both panel names and the suggest link are Dutch', async ({
		page,
		request,
	}) => {
		const me = await request.get('/ocs/v2.php/cloud/users/admin', {
			headers: OCS,
		})
		expect(me.status()).toBe(200)
		const original: string = (await me.json()).ocs.data.language || 'en'
		const title = page.locator('.cn-features-and-roadmap-view__title')
		const header = page.locator('.cn-features-and-roadmap-view__header')

		try {
			await setLanguage(request, 'nl')
			await openWithFeatures(page, [{ slug: 'a', title: 'A', summary: 'a' }])
			await expect(title).toHaveText('Functies')
			await expect(
				header.getByRole('link', { name: /^\s*Functie voorstellen\s*$/ }),
			).toBeVisible()
			await expect(
				header.getByText('Suggest feature', { exact: true }),
			).toHaveCount(0)

			await header
				.getByRole('button', { name: /^\s*Toon roadmap\s*$/ })
				.click()
			await expect(title).toHaveText('Roadmap')
			await expect(
				header.getByRole('button', { name: /^\s*Toon functies\s*$/ }),
			).toBeVisible()

			// CONTROL: in English the same link reads "Suggest feature".
			await setLanguage(request, 'en')
			await openWithFeatures(page, [{ slug: 'a', title: 'A', summary: 'a' }])
			await expect(title).toHaveText('Features')
			await expect(
				header.getByRole('link', { name: /^\s*Suggest feature\s*$/ }),
			).toBeVisible()
		} finally {
			await setLanguage(request, original)
		}
	})
})
