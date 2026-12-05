import type { Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The anonymisation pipeline list on the file configuration page (REQ-ADI-006).
 *
 * @e2e anonymisation-disclosure::an-operator-sees-a-step-that-is-off
 *
 * anonymisation-discloses-itself-pipeline 2.3: the page lists every step that
 * changes a document's content with its state, and a step switched off names
 * the setting that switched it off. The anonymiser is the one step a setting
 * turns off (the sanitisers have no switch and report "Always on"), so this
 * switches Entity Recognition through the API, opens the page and reads the
 * list both ways. Each direction is asserted, because a list that always said
 * "Off" would pass the off half alone.
 *
 * It restores the setting it found.
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister#search'
const API = '/index.php/apps/openregister/api'

test.describe.configure({ mode: 'serial' })

test.describe('the anonymisation pipeline names each step and its state', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
	test.setTimeout(90_000)

	let original: boolean | undefined

	test.beforeAll(async ({ request }) => {
		const settings = await (await request.get(`${API}/settings/files`)).json()
		original = settings.entityRecognitionEnabled === true
	})

	test.afterAll(async ({ request }) => {
		if (original !== undefined) {
			await request.patch(`${API}/settings/files`, { data: { entityRecognitionEnabled: original } })
		}
	})

	/** Open the page and unfold the pipeline card; return the anonymiser's state cell. */
	async function anonymiserState(page: Page) {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const card = page.getByText(/^\S+ Anonymisation pipeline$/)
		await expect(card).toBeVisible({ timeout: 30_000 })
		await card.click()
		return page.locator('.pipeline-step[data-step="anonymiser"] .pipeline-step-state')
	}

	test('a step switched off is reported off, naming its setting', async ({ page, request }) => {
		const off = await request.patch(`${API}/settings/files`, { data: { entityRecognitionEnabled: false } })
		expect(off.ok()).toBeTruthy()

		const state = await anonymiserState(page)
		await expect(state).toHaveText('Off (setting: Entity Recognition)', { timeout: 30_000 })
		await expect(page.locator('.pipeline-step[data-step="pdf-metadata-sanitiser"] .pipeline-step-state')).toHaveText('Always on')
	})

	test('the same step switched on is reported on', async ({ page, request }) => {
		const on = await request.patch(`${API}/settings/files`, { data: { entityRecognitionEnabled: true } })
		expect(on.ok()).toBeTruthy()

		const state = await anonymiserState(page)
		await expect(state).toHaveText('On', { timeout: 30_000 })
	})
})
