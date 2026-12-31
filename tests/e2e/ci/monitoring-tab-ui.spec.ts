/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Monitoring tab of the admin page (openspec/specs/production-observability/spec.md,
 * "The monitoring tab shows health, the last request window and how metrics are reached"):
 * the health checks with their outcome, the last request window or a line saying
 * nothing was measured, the object, register and schema totals, and the metrics
 * endpoint with whether a token is set, never the token itself.
 *
 * The totals the page shows are compared with the ones the admin endpoint answers,
 * so the page is proven to draw the endpoint's figures.
 *
 * Read-only: it changes no setting.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister'
const API = '/index.php/apps/openregister/api'

test.describe('monitoring-tab-ui', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(90_000)

	// @e2e production-observability::the-monitoring-tab-shows-health-the-last-request-window-and-how-metrics-are-reached
	test('the Monitoring tab shows health, the request window, the totals and the metrics access', async ({
		page,
		request,
	}) => {
		const read = await request.get(`${API}/monitoring`, {
			headers: { Accept: 'application/json' },
		})
		expect(read.ok(), 'the admin endpoint answers').toBeTruthy()
		const summary = await read.json()

		await page.goto(`${PAGE}#monitoring`, { waitUntil: 'domcontentloaded' })
		const overview = page.getByTestId('monitoring-overview')
		await expect(overview, 'the Monitoring tab opens').toBeVisible({
			timeout: 30_000,
		})

		// Health: the same checks as /api/health, each with an outcome.
		await expect(
			overview.getByRole('columnheader', { name: 'Health check' }),
		).toBeVisible()
		await expect(
			overview.getByRole('columnheader', { name: 'Outcome' }).first(),
		).toBeVisible()
		await expect(
			page.getByTestId('monitoring-health-status'),
			'the overall health status is shown',
		).toBeVisible()

		// The last request window, or the line saying nothing was measured yet.
		if (summary.window === null) {
			await expect(page.getByTestId('monitoring-no-window')).toBeVisible()
		} else {
			await expect(page.getByTestId('monitoring-requests')).toBeVisible()
			await expect(page.getByTestId('monitoring-errors')).toBeVisible()
		}

		// The totals are the endpoint's figures.
		for (const key of ['objects', 'registers', 'schemas']) {
			const shown = (
				await page.getByTestId(`monitoring-total-${key}`).innerText()
			).replace(/[^\d–]/g, '')
			expect(shown, `the ${key} total is the one the endpoint answers`).toBe(
				String(summary.totals[key]),
			)
		}

		// How metrics are reached: the address, whether a token is set, never the token.
		await expect(overview.getByText('Prometheus metrics').first()).toBeVisible()
		await expect(overview.locator('code').first()).toContainText('/metrics')
		await expect(
			page.getByTestId('monitoring-token'),
			'the token cell says whether one is set',
		).toHaveText(summary.metrics.tokenSet ? 'Configured' : 'Not configured')
		expect(
			JSON.stringify(summary.metrics),
			'the endpoint never carries the token itself',
		).not.toMatch(/"token"\s*:\s*"[^"]/)
	})
})
