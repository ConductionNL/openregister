/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation form's Quota tab (openspec/specs/organisation-quota/spec.md,
 * "The quota tab is saved"): an administrator fills the quota fields and saves,
 * and reading the organisation back answers what was typed, a 0 meaning no limit.
 *
 * The test edits an organisation through the real edit form on the Organisations
 * page and reads the stored organisation back over HTTP: the read-back is the
 * assertion.
 *
 * SELF-CLEANING. The organisation is created under a per-run name and removed in afterAll.
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN_ID = `e2e${Date.now()}`

test.describe.configure({ mode: 'serial' })

test.describe('organisation-quota-tab-ui', () => {
	test.use({ storageState: STORAGE_STATE })
	test.setTimeout(120_000)

	let uuid: string | null = null
	const NAME = `Waterland ${RUN_ID}`

	test.beforeAll(async ({ request }) => {
		const created = await request.post(`${API}/organisations`, {
			headers: { Accept: 'application/json' },
			data: { name: NAME, description: 'e2e quota fixture' },
		})
		expect(created.ok(), 'the fixture organisation is accepted').toBeTruthy()
		uuid = String((await created.json()).organisation?.uuid ?? '')
		expect(uuid, 'the create answers a uuid').toBeTruthy()
		// A request limit to clear again: 0 in the form must remove it.
		const seeded = await request.put(`${API}/organisations/${uuid}`, {
			headers: { Accept: 'application/json' },
			data: { name: NAME, requestQuota: 100 },
		})
		expect(seeded.ok(), 'the request limit is seeded').toBeTruthy()
	})

	test.afterAll(async ({ request }) => {
		if (uuid) {
			await request.delete(`${API}/organisations/${uuid}`)
		}
	})

	// @e2e organisation-quota::the-quota-tab-is-saved
	test('an administrator saves limits on the Quota tab and the organisation answers them', async ({
		page,
		request,
	}) => {
		await page.goto('/index.php/apps/openregister/organisation', {
			waitUntil: 'domcontentloaded',
		})
		const card = page
			.getByText(NAME, { exact: true })
			.locator('xpath=ancestor::*[.//button[contains(., "Actions")]][1]')
		await expect(card, 'the organisation is listed').toBeVisible({
			timeout: 30_000,
		})
		await card.getByRole('button', { name: /actions/i }).click()
		await page.getByRole('menuitem', { name: 'Edit', exact: true }).click()

		const dialog = page.getByRole('dialog')
		await dialog.getByRole('tab', { name: 'Quota' }).click()
		await dialog.getByLabel('Storage quota (MB)').fill('10')
		await dialog.getByLabel(/API request quota/).fill('0')
		await dialog.getByLabel('User quota').fill('50')
		await dialog.getByTestId('organisation-object-quota').fill('5000')
		await dialog.getByTestId('organisation-object-quota-schema').fill('case')
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog, 'the form closes once saved').toBeHidden({
			timeout: 30_000,
		})

		const read = await request.get(`${API}/organisations/${uuid}`, {
			headers: { Accept: 'application/json' },
		})
		expect(read.ok(), 'the organisation is readable').toBeTruthy()
		const body = await read.json()
		const quota = (body.organisation ?? body).quota
		expect(quota.storage, 'storage is stored in bytes').toBe(10485760)
		expect(quota.users).toBe(50)
		expect(quota.objects).toBe(5000)
		expect(quota.objectsSchema).toBe('case')
		expect(
			quota.requests ?? null,
			'a request limit set to 0 is no limit',
		).toBeNull()
	})
})
