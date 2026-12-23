/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard's Objects by Schema table gets its rows in batches: the first
 * 24 rows with the answer, all of them once the browser has been idle.
 *
 * @e2e built-in-dashboards::a-fleet-install-with-378-schemas-in-the-chart
 *
 * The chart answer is the instance's own panels response with the
 * objects-by-schema chart swapped for 378 entries (a fleet install). The
 * browser's idle callbacks are held back by the page, so the first state is
 * observable; they are released afterwards and the table must hold every row.
 */

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const TOTAL = 378
const FIRST_BATCH = 24
const labels = Array.from(
	{ length: TOTAL },
	(_, i) => `Batchschema ${String(i + 1).padStart(3, '0')}`,
)
const series = labels.map((_, i) => i + 1)

test('a fleet install with 378 schemas in the chart shows 24 rows with the answer and all 378 after the idle batches', async ({
	page,
}) => {
	// Hold the idle callbacks until the test releases them.
	await page.addInitScript(() => {
		const held: Array<() => void> = []
		let next = 1
		const w = window as unknown as Record<string, unknown>
		w.requestIdleCallback = (cb: (d: unknown) => void) => {
			held.push(() => cb({ didTimeout: true, timeRemaining: () => 50 }))
			return next++
		}
		w.cancelIdleCallback = () => undefined
		w.__releaseIdle = () => {
			let ran = 0
			while (held.length > 0) {
				held.shift()?.()
				ran++
			}
			return ran
		}
	})

	// The panels read, with the objects-by-schema chart made a fleet install's.
	await page.route(/\/api\/v1\/dashboard\/panels(\?|$)/, async (route) => {
		const real = await route.fetch()
		const body = await real.json()
		body.objectsBySchema = { status: 200, data: { labels, series } }
		await route.fulfill({ response: real, json: body })
	})
	await page.route(
		/\/api\/v1\/dashboard\/charts\/objects-by-schema(\?|$)/,
		(route) =>
			route.fulfill({
				json: { labels, series },
			}),
	)

	await page.goto('/index.php/apps/openregister/', {
		waitUntil: 'domcontentloaded',
	})

	const rows = page.locator('tbody tr', { hasText: /^Batchschema/ })
	await expect(rows.first()).toBeVisible({ timeout: 30_000 })
	// Only the first batch is in the table while the idle callbacks are held.
	await expect(rows).toHaveCount(FIRST_BATCH)

	// The browser goes idle: every further batch is handed over.
	await expect(async () => {
		await page.evaluate(() =>
			(window as unknown as { __releaseIdle: () => number }).__releaseIdle(),
		)
		await expect(rows).toHaveCount(TOTAL, { timeout: 1_000 })
	}).toPass({ timeout: 20_000 })
	await expect(rows.last()).toHaveText(/Batchschema 378/)
})
