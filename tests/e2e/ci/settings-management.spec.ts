/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings capability's operator actions in a browser
 * (openspec/specs/settings-management): clearing every cache from the Cache
 * tab, and a real mass validation run from the General tab.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * SettingsServiceTest asserts the facade with its handlers mocked. Here the
 * admin page drives the real controller, facade and handlers on a live
 * instance:
 * - the Cache tab leaves its "statistics unavailable" state once the figures
 *   load (it never did: Clear cache stayed disabled);
 * - "Clear cache" with the dialog's default choice asks the server to clear
 *   all caches, the server's report names all five and the page says the
 *   cache was cleared (it used to say "Failed to clear cache");
 * - a mass validation over the objects this spec seeds really re-saves them
 *   and the dialog shows the aggregate statistics the server returned
 *   (processed, successful and failed counts, execution time, memory).
 *
 * Seeds its own register, schema and three objects over the API and removes
 * them in afterAll. No request is answered by `page.route()`.
 */

import type { SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createObject,
	makeRunId,
	seedRegisterWithSchema,
	teardownTarget,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister'
const CACHE_API = /\/apps\/openregister\/api\/(v1\/)?settings\/cache(\?|$)/
const VALIDATE_API =
	/\/apps\/openregister\/api\/(v1\/)?settings\/mass-validate(\?|$)/
const RUN = makeRunId()

let target: SeededTarget

test.describe('settings management', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test.beforeAll(async ({ request }) => {
		target = await seedRegisterWithSchema(request, RUN)
		for (let i = 1; i <= 3; i++) {
			await createObject(request, target.register.id, target.schema.id, {
				title: `${RUN} object ${i}`,
				count: i,
			})
		}
	})

	test.afterAll(async ({ request }) => {
		if (target) {
			await teardownTarget(request, target)
		}
	})

	// @e2e settings-management::clear-cache-with-no-type-clears-everything
	test('clear cache with the default choice clears every cache', async ({
		page,
	}) => {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		await page.getByRole('tab', { name: 'Cache' }).click()
		// Once the figures load, the tab leaves its "unavailable" state.
		await expect(
			page.getByText('Cache services', { exact: false }).first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText('Cache statistics unavailable')).toHaveCount(0)
		const open = page.getByRole('button', { name: 'Clear cache' })
		await expect(open).toBeEnabled({ timeout: 30_000 })
		await open.click()

		const dialog = page.getByRole('dialog', { name: 'Clear cache' })
		await expect(dialog).toBeVisible()
		// The dialog starts on "all"; the operator changes nothing.
		await expect(
			dialog.getByRole('radio', { name: 'Clear all cache (recommended)' }),
		).toBeChecked()

		const cleared = page.waitForResponse(
			(r) => CACHE_API.test(r.url()) && r.request().method() === 'DELETE',
		)
		await dialog.getByRole('button', { name: 'Clear cache' }).click()
		const response = await cleared
		expect(response.request().postDataJSON()).toEqual({ type: 'all' })
		expect(response.status()).toBe(200)
		const body = await response.json()
		// The clear report names every cache it cleared: all five, not one.
		expect(body.type).toBe('all')
		expect(Object.keys(body.results).sort()).toEqual([
			'distributed',
			'facet',
			'names',
			'object',
			'schema',
		])

		await expect(
			page.getByText('Cache cleared successfully', { exact: true }),
		).toBeVisible({ timeout: 15_000 })
		await expect(page.getByText(/Failed to clear cache/)).toHaveCount(0)
		await expect(dialog).toBeHidden()
	})

	// @e2e settings-management::results-carry-aggregate-statistics
	test('a mass validation run shows its aggregate statistics', async ({
		page,
	}) => {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const open = page.getByRole('button', { name: 'Mass validate objects' })
		await expect(open).toBeEnabled({ timeout: 30_000 })
		await open.click()
		const dialog = page.getByRole('dialog', { name: 'Mass validate objects' })
		await expect(dialog).toBeVisible()

		const ran = page.waitForResponse(
			(r) => VALIDATE_API.test(r.url()) && r.request().method() === 'POST',
			{ timeout: 90_000 },
		)
		await dialog.getByRole('button', { name: 'Start mass validation' }).click()
		const response = await ran
		expect(response.status()).toBe(200)
		const body = await response.json()
		const stats = body.stats
		expect(stats, JSON.stringify(body).slice(0, 400)).toBeTruthy()
		// Our three objects are among those re-saved; nothing failed.
		expect(stats.total_objects).toBeGreaterThanOrEqual(3)
		expect(stats.processed_objects).toBe(stats.total_objects)
		expect(stats.successful_saves).toBe(stats.total_objects)
		expect(stats.failed_saves).toBe(0)
		for (const key of [
			'duration_seconds',
			'batches_processed',
			'objects_per_second',
		]) {
			expect(stats, `stats.${key}`).toHaveProperty(key)
		}
		expect(body.memory_usage, 'memory_usage section').toBeTruthy()

		await expect(
			dialog.getByRole('heading', {
				name: 'Mass validation completed successfully',
			}),
		).toBeVisible({ timeout: 30_000 })
		const summary = dialog.locator('.performance-summary')
		await expect(
			summary.getByRole('heading', { name: 'Performance summary' }),
		).toBeVisible()
		const row = (label: string) =>
			summary
				.locator('.summary-item')
				.filter({ hasText: `${label}:` })
				.locator('.summary-value')
		await expect(row('Objects processed')).toHaveText(
			stats.processed_objects.toLocaleString('en-US'),
		)
		await expect(row('Successful saves')).toHaveText(
			stats.successful_saves.toLocaleString('en-US'),
		)
		await expect(row('Failed saves')).toHaveText('0')
		await expect(row('Execution time')).not.toBeEmpty()
		await expect(
			dialog.getByText(
				`${stats.successful_saves} of ${stats.total_objects} saved`,
			),
		).toBeVisible()
	})
})
