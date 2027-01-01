/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The operations console shows the last run of the operator's seed directory
 * (seed-from-a-mounted-directory task 2.2, REQ-SMD-002).
 *
 * The console section and `GET /api/settings/seed` must tell the same story,
 * so the test reads the report over the API first and then checks the screen
 * against it: after the CI seed of task 1.3 that is the fixture run (status,
 * directory and totals); on an instance where no seed has run it is the empty
 * line. Either way a section that renders nothing, or something other than
 * the report, fails.
 *
 * @e2e openspec/specs/data-import-export/spec.md
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const SEED_REPORT = '/index.php/apps/openregister/api/settings/seed'
const CONSOLE = '/index.php/apps/openregister/operations'

const STATUS_LABELS: Record<string, string> = {
	success: 'Succeeded',
	partial: 'Partly succeeded',
	failed: 'Failed',
}

test.describe('seed-report', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(90_000)

	test('the operations console shows the last seed report as the API answers it', async ({
		page,
		request,
	}) => {
		const response = await request.get(SEED_REPORT, {
			headers: { Accept: 'application/json' },
		})
		expect(response.status(), 'an administrator reads the seed report').toBe(200)
		const report = (await response.json()).report as null | {
			status: string
			directory: string
			totals: { imported: number; skipped: number; failed: number }
		}

		await page.goto(CONSOLE, { waitUntil: 'domcontentloaded' })

		const section = page.locator('section.seedReport')
		await expect(
			section,
			'the console has a seed directory section',
		).toBeVisible({ timeout: 30_000 })
		await expect(
			section.getByRole('heading', { name: 'Seed directory' }),
		).toBeVisible()
		await expect(
			section.locator('.seedReportError'),
			'the report was read',
		).toHaveCount(0)

		if (report === null) {
			await expect(section.locator('.seedReportEmpty')).toHaveText(
				'No seed has run yet',
			)
			return
		}

		await expect(section.locator('.seedReportStatus')).toHaveText(
			STATUS_LABELS[report.status] ?? report.status,
		)
		await expect(section.locator('.seedReportStatus')).toHaveClass(
			new RegExp(`seedReportStatus--${report.status}`),
		)
		await expect(section).toContainText(`Read from ${report.directory}`)
		await expect(section).toContainText(
			`Imported ${report.totals.imported}, skipped ${report.totals.skipped}, failed ${report.totals.failed}`,
		)
	})
})
