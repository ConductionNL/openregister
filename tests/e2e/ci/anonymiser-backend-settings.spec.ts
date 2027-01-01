import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE DETECTION BACKEND, CHOSEN AND TESTED IN THE ADMIN SETTINGS.
 *
 * anonymiser-backend-selection (openspec/specs/anonymiser-backend-selection/
 * spec.md), its three admin UI scenarios, driven in the Entity recognition card
 * of the admin settings: picking a method and reloading, pressing Test
 * connection for Presidio, and the install link when the OpenAnonymiser ExApp
 * is missing (no AppAPI ExApp is installed on the test instance).
 *
 * HERMETIC: the file settings (`fileManagement`) are read raw through the
 * provisioning API before the suite and written back after it.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const FILES_API = '/index.php/apps/openregister/api/settings/files'
const RAW_KEY =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/fileManagement'
// Nothing listens here: the Presidio probe is refused at once.
const DEAD_PRESIDIO = 'http://127.0.0.1:9'

let api: APIRequestContext
let snapshot = ''

/** The stored file settings. */
async function fileSettings(): Promise<Record<string, unknown>> {
	const res = await api.get(FILES_API)
	expect(res.ok(), await res.text()).toBe(true)
	return res.json()
}

/** Open the admin settings on the Entity recognition card, unfolded. */
async function openRecognition(page: Page): Promise<Locator> {
	await page.goto(
		'/index.php/settings/admin/openregister#section-text-extraction',
		{ waitUntil: 'domcontentloaded' },
	)
	const section = page.locator('#section-text-extraction')
	await expect(section).toBeVisible({ timeout: 30_000 })
	// The card starts folded; its header reads "🔍 Entity recognition".
	await section
		.locator('.settings-card .collapsible-header')
		.filter({ hasText: /Entity recognition$/ })
		.click()
	await expect(section.getByText('Detection method', { exact: true })).toBeVisible(
		{ timeout: 15_000 },
	)
	return section
}

/** The setting holding the Detection method select. */
function methodItem(section: Locator): Locator {
	return section.locator('.setting-item').filter({
		has: section.page().locator('label[for="entity-recognition-method"]'),
	})
}

/** The row of one backend in the Detection backends list. */
function backendRow(section: Locator, label: string): Locator {
	return section
		.locator('.backend-status-item')
		.filter({ has: section.page().locator('.backend-name', { hasText: label }) })
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('detection backend settings', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1200 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const raw = await api.get(RAW_KEY)
		expect(raw.ok(), await raw.text()).toBe(true)
		snapshot = String((await raw.json()).ocs?.data?.data ?? '')

		// Recognition on, regex chosen, a Presidio endpoint nothing answers on.
		const seeded = await api.put(FILES_API, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
				presidioApiEndpoint: DEAD_PRESIDIO,
			},
		})
		expect(seeded.ok(), await seeded.text()).toBe(true)
	})

	test.afterAll(async () => {
		if (snapshot === '') {
			await api.delete(RAW_KEY)
		} else {
			await api.post(RAW_KEY, { form: { value: snapshot } })
		}
		await api.dispose()
	})

	/**
	 * @e2e anonymiser-backend-selection::admin-picks-a-method-and-the-choice-persists
	 */
	test('OpenAnonymiser picked in the method select is still selected after a reload, and stored', async ({
		page,
	}) => {
		let section = await openRecognition(page)
		const select = methodItem(section)
		await expect(select).toContainText('Regex')

		await select.locator('.vs__dropdown-toggle').click()
		await page
			.getByRole('option', { name: /OpenAnonymiser/ })
			.first()
			.click()
		// Saved on change, no separate save button.
		await expect
			.poll(async () => (await fileSettings()).entityRecognitionMethod, {
				timeout: 30_000,
			})
			.toBe('openanonymiser')

		await page.reload({ waitUntil: 'domcontentloaded' })
		section = await openRecognition(page)
		await expect(methodItem(section).locator('.vs__selected')).toContainText(
			'OpenAnonymiser',
		)
	})

	/**
	 * @e2e anonymiser-backend-selection::admin-presses-test-connection-and-the-indicator-updates
	 */
	test('Test connection for Presidio shows the probe result in its row without a page reload', async ({
		page,
	}) => {
		const section = await openRecognition(page)
		const presidio = backendRow(section, 'Presidio')
		await expect(presidio).toBeVisible()
		await expect(presidio.locator('.backend-test-result')).toHaveCount(0)

		// A marker on the window survives only if the page is not reloaded.
		await page.evaluate(() => {
			;(window as unknown as { e2eNoReload: boolean }).e2eNoReload = true
		})
		await presidio
			.getByRole('button', { name: 'Test connection for Presidio' })
			.click()

		await expect(presidio.locator('.backend-test-result')).toHaveText(
			'Unreachable',
			{ timeout: 30_000 },
		)
		expect(
			await page.evaluate(
				() => (window as unknown as { e2eNoReload?: boolean }).e2eNoReload,
			),
		).toBe(true)
	})

	/**
	 * @e2e anonymiser-backend-selection::exapp-deep-link-is-shown-when-an-openanonymiser-exapp-is-missing
	 */
	test('without the OpenAnonymiser ExApp the card links to its App Store page and reads not installed', async ({
		page,
	}) => {
		const section = await openRecognition(page)
		const hint = section
			.getByText(
				'The OpenAnonymiser ExApp is not installed. Install it to enable Dutch-focused PII detection.',
			)
			.first()
		await expect(hint).toBeVisible({ timeout: 30_000 })
		const install = section
			.getByRole('link', { name: 'Install OpenAnonymiser' })
			.first()
		await expect(install).toHaveAttribute(
			'href',
			/\/settings\/apps\/discover\/openanonymiser_light$/,
		)
		await expect(backendRow(section, 'OpenAnonymiser')).toContainText(
			/Not configured|Unavailable/,
		)
	})
})
