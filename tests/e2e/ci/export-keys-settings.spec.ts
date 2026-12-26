/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Export keys" section of the Open Register admin settings
 * (data-import-export, "an administrator creates an export key"): creating a
 * key shows its recovery string once, with the advice to keep it elsewhere,
 * and after a reload the section lists the key by fingerprint and creation
 * date without the recovery string anywhere on the page.
 *
 * The key is made through the section's button; every key this test made is
 * deleted over the API in afterEach, keys that were there before are left.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister#integrations'
const KEYS = '/index.php/apps/openregister/api/v1/export-keys'
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

type ExportKey = { id: string; fingerprint?: string; createdAt?: string }

/**
 * The export keys of the active organisation.
 *
 * @param request The API context.
 * @return The keys.
 */
async function listKeys(request: APIRequestContext): Promise<ExportKey[]> {
	const response = await request.get(KEYS, { headers: HEADERS })
	expect(
		response.status(),
		`GET export-keys: ${(await response.text()).slice(0, 300)}`,
	).toBe(200)
	const body = await response.json()
	return (
		Array.isArray(body) ? body : (body.results ?? body.keys ?? [])
	) as ExportKey[]
}

let before: string[] = []

test.describe('export keys in the admin settings', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test.beforeEach(async ({ request }) => {
		before = (await listKeys(request)).map((key) => key.id)
	})

	test.afterEach(async ({ request }) => {
		for (const key of await listKeys(request)) {
			if (!before.includes(key.id)) {
				await request.delete(`${KEYS}/${encodeURIComponent(key.id)}`, {
					headers: HEADERS,
				})
			}
		}
	})

	// @e2e data-import-export::an-administrator-creates-an-export-key
	test('a new key shows its recovery string once; after a reload it is listed by fingerprint and date alone', async ({
		page,
		request,
	}) => {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const section = page.locator('#export-keys')
		await section.scrollIntoViewIfNeeded()
		await expect(
			section.getByRole('heading', { name: 'Export keys' }),
		).toBeVisible({ timeout: 30_000 })

		await section.getByRole('button', { name: 'Create export key' }).click()

		// Shown once, with the advice to store it elsewhere.
		await expect(
			section.getByText(
				'Store this recovery string somewhere else now. It is shown only once',
			),
		).toBeVisible({ timeout: 30_000 })
		const recoveryCell = section.locator('[data-test="recovery"]')
		await expect(recoveryCell).toBeVisible()
		const recovery = (await recoveryCell.textContent())?.trim() ?? ''
		expect(recovery.length, 'a recovery string is shown').toBeGreaterThan(16)

		// The key exists for the organisation, with a fingerprint.
		const created = (await listKeys(request)).filter(
			(key) => !before.includes(key.id),
		)
		expect(created).toHaveLength(1)
		const fingerprint = created[0].fingerprint ?? ''
		expect(fingerprint, 'the new key has a fingerprint').not.toBe('')
		expect(
			JSON.stringify(created[0]),
			'the list API does not hand out the recovery string',
		).not.toContain(recovery)

		// After a reload: listed by fingerprint and creation date, the recovery string gone.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await section.scrollIntoViewIfNeeded()
		const row = section.locator('tbody tr').filter({ hasText: fingerprint })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row.locator('td').nth(1)).not.toHaveText(/^\s*(Unknown)?\s*$/)
		await expect(row.getByRole('button', { name: 'Rotate' })).toBeVisible()
		await expect(section.locator('[data-test="recovery"]')).toHaveCount(0)
		await expect(
			section.getByText('Store this recovery string somewhere else now.'),
		).toHaveCount(0)
		expect(
			await page.content(),
			'the recovery string is nowhere on the reloaded page',
		).not.toContain(recovery)
	})
})
