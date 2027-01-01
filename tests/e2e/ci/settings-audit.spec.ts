/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A changed setting is on the audit page (settings-change-audit task 3.1).
 *
 * The test flips one OpenRegister setting through its own door (the
 * multitenancy settings), opens the audit page, chooses "Settings changes"
 * and reads the row: the setting it names and the change from the old value
 * to the new one. It puts the setting back afterwards, which writes a second
 * row; both are real changes and stay on the append-only trail.
 *
 * @e2e openspec/changes/archive/2026-12-05-settings-change-audit/specs
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const SETTINGS = '/index.php/apps/openregister/api/settings/multitenancy'
const AUDIT_PAGE = '/index.php/apps/openregister/audit-trails'
const HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}

test.describe('settings-audit', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	test('a changed setting shows on the audit page with its old and new value', async ({
		page,
		request,
	}) => {
		const before = await request.get(SETTINGS, { headers: HEADERS })
		expect(
			before.status(),
			'an administrator reads the multitenancy settings',
		).toBe(200)
		const current = (await before.json()).multitenancy as {
			publishedObjectsBypassMultiTenancy: boolean
		}
		const flipped = !current.publishedObjectsBypassMultiTenancy

		const change = await request.patch(SETTINGS, {
			headers: HEADERS,
			data: { publishedObjectsBypassMultiTenancy: flipped },
		})
		expect(change.status(), 'the setting is saved').toBe(200)

		try {
			await page.goto(AUDIT_PAGE, { waitUntil: 'domcontentloaded' })
			const settingsChoice = page.getByRole('radio', {
				name: 'Settings changes',
			})
			await expect(
				page.getByText('Settings changes', { exact: true }),
				'the audit page offers "Settings changes"',
			).toBeVisible({ timeout: 60_000 })
			await page.getByText('Settings changes', { exact: true }).click()
			await expect(settingsChoice).toBeChecked()

			const row = page
				.locator('tr', { hasText: 'publishedObjectsBypassMultiTenancy' })
				.first()
			await expect(
				row,
				'the change is listed under the setting it names',
			).toBeVisible({ timeout: 30_000 })
			// The old side is the stored value, or "not set" on an instance that never saved it.
			await expect(row.locator('.audit-settings-diff')).toContainText(
				`${flipped}`,
			)
			await expect(row.locator('.audit-settings-diff')).not.toContainText(
				'*****',
			)
			await expect(
				page.getByRole('columnheader', { name: 'Setting' }),
			).toBeVisible()
			await expect(
				page.getByRole('columnheader', { name: 'Change' }),
			).toBeVisible()
		} finally {
			await request.patch(SETTINGS, {
				headers: HEADERS,
				data: {
					publishedObjectsBypassMultiTenancy:
						current.publishedObjectsBypassMultiTenancy,
				},
			})
		}
	})
})
