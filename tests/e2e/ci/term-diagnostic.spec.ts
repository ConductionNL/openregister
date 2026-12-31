/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TRY A DATE: A TERM IS EXPLAINED DAY BY DAY.
 *
 * term-engine-diagnostic task 3.2. The working calendars section of the admin
 * settings opens from a deep link with a term filled in
 * (`?section=calendars&calendar=nl-national&sla=2:businessDays`). The
 * administrator gives the start moment, Thursday 2 April 2026 09:00, and asks
 * for the calculation. Two business days across Easter end on Wednesday
 * 8 April at 09:00: Good Friday, the weekend and Easter Monday are skipped and
 * named, and Thursday and Tuesday are counted.
 *
 * The diagnostic writes nothing; the unit tests prove that structurally
 * (TermDiagnosticServiceTest). This spec proves the panel opens from the link
 * and shows the walk the engine computes. HERMETIC: it reads the shipped
 * `nl-national` calendar and creates nothing.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE =
	'/index.php/settings/admin/openregister?section=calendars&calendar=nl-national&sla=2:businessDays'

test.use({ storageState: STORAGE_STATE })

test.describe('term diagnostic', () => {
	test.setTimeout(120_000)

	// @e2e term-engine-diagnostic::an-administrator-tries-a-date
	// @e2e flow-business-timers::the-working-of-a-term-across-easter-is-printed
	test('a deep link opens the calendar with the term, and the walk names the skipped days', async ({
		page,
	}) => {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })

		const panel = page.locator('[data-testid="term-diagnostic"]')
		await expect(
			panel,
			'the link opens the calendar with the Try a date panel',
		).toBeVisible({ timeout: 60_000 })
		await expect(
			panel.getByLabel('Length of the term'),
			'the link fills the length',
		).toHaveValue('2')

		await panel.getByLabel('Start moment').fill('2026-04-02T09:00')
		await panel.locator('[data-testid="term-diagnostic-run"]').click()

		const result = panel.locator('[data-testid="term-diagnostic-result"]')
		await expect(result, 'the term is worked out').toBeVisible({
			timeout: 30_000,
		})
		await expect(
			result,
			'two business days across Easter end on Wednesday',
		).toContainText('2026-04-08')

		const walk = panel.locator('[data-testid="term-diagnostic-walk"] li')
		await expect(
			walk.filter({ hasText: '2026-04-03' }),
			'Good Friday is named by its rule',
		).toContainText('Goede Vrijdag')
		await expect(
			walk.filter({ hasText: '2026-04-04' }),
			'Saturday is weekend',
		).toContainText(/Weekend/)
		await expect(
			walk.filter({ hasText: '2026-04-05' }),
			'Sunday is weekend',
		).toContainText(/Weekend/)
		await expect(
			walk.filter({ hasText: '2026-04-06' }),
			'Easter Monday is named by its rule',
		).toContainText('Tweede Paasdag')
		await expect(
			walk.filter({ hasText: '2026-04-07' }),
			'Tuesday is counted',
		).toContainText(/Working day/)
	})
})
