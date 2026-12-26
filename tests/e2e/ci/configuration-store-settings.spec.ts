/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Configuration store section of the user settings dialog
 * (federated-config-sharing Phase 8, nextcloud-vue CnConfigurationStore).
 *
 * A person picks which GitHub credential the federated store publishes and
 * searches with. The pick is the `federated-config-credential` preference
 * FederatedConfigController reads; this spec proves the dialog writes it, and
 * that the instance signing key shown is the one the API serves.
 *
 * NcSelect options carry no accessible name, so they are found by vue-select's
 * `.vs__dropdown-option` class and their text.
 *
 * ⚠️ SCOPE NAV SELECTORS TO `[data-testid="cn-nav"]` (see app-chrome.spec.ts).
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const API = '/index.php/apps/openregister/api'
const PREFERENCE = `${API}/preferences/federated-config-credential`

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

/**
 * Open OpenRegister's user settings dialog from the settings foldout.
 *
 * @param page The page.
 */
async function openUserSettings(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/', {
		waitUntil: 'domcontentloaded',
	})
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav).toBeVisible({ timeout: 30_000 })
	const wizard = page.locator('[data-testid="cn-modal"]')
	if ((await wizard.count()) > 0) {
		await wizard.first().getByRole('button', { name: 'Close' }).click()
		await expect(wizard).toHaveCount(0, { timeout: 15_000 })
	}
	await nav.locator('[data-testid="cn-nav-settings"]').click()
	await nav.locator('[data-testid="cn-nav-personal-settings"]').click()
	await expect(page.locator('[data-testid="config-store"]')).toBeVisible({
		timeout: 15_000,
	})
}

test.describe('configuration store settings (federated-config-sharing)', () => {
	let credentialId = ''

	test.beforeAll(async ({ request }) => {
		const created = await request.post(`${API}/credentials`, {
			headers: { 'Content-Type': 'application/json' },
			data: {
				name: `E2E GitHub ${Date.now()}`,
				provider: 'github',
				secret: 'ghp_fictitious_e2e_token',
				allowedApps: ['openregister'],
			},
		})
		expect(created.status(), 'create a GitHub credential').toBeLessThanOrEqual(
			201,
		)
		credentialId = (await created.json()).id
		await request.put(PREFERENCE, {
			headers: { 'Content-Type': 'application/json' },
			data: { value: '' },
		})
	})

	test.afterAll(async ({ request }) => {
		await request.put(PREFERENCE, {
			headers: { 'Content-Type': 'application/json' },
			data: { value: '' },
		})
		if (credentialId) {
			await request.delete(`${API}/credentials/${credentialId}`)
		}
	})

	test('shows the signing key the API serves', async ({ page, request }) => {
		const key = (
			await (await request.get(`${API}/federated-config/public-key`)).json()
		).publicKey
		expect(key, 'the instance has a signing key').toBeTruthy()
		await openUserSettings(page)
		await expect(page.locator('[data-testid="config-store-key"]')).toHaveText(
			key,
		)
	})

	test('choosing a GitHub credential stores the preference the store reads', async ({
		page,
		request,
	}) => {
		await openUserSettings(page)
		const select = page.locator('[data-testid="config-store-credential"]')
		await select.click()
		const name = (
			await (await request.get(`${API}/credentials?scope=personal`)).json()
		).results.find((c: { id: string }) => c.id === credentialId).name
		await page.locator('.vs__dropdown-option', { hasText: name }).click()
		await expect(
			page.locator('[data-testid="config-store-credential-saved"]'),
		).toBeVisible()

		const stored = await (await request.get(PREFERENCE)).json()
		expect(stored.value).toBe(credentialId)

		// The choice survives a reload of the dialog.
		await openUserSettings(page)
		await expect(select).toContainText(name)
	})

	test('offers the registered shareable types to browse', async ({
		page,
		request,
	}) => {
		const types = (
			await (await request.get(`${API}/federated-config/types`)).json()
		).types
		await openUserSettings(page)
		await page.locator('[data-testid="config-store-type"]').click()
		for (const type of types) {
			await expect(
				page.locator('.vs__dropdown-option', { hasText: type.name }),
			).toBeVisible()
		}
	})
})

test.describe('shared configuration trust, admin settings (federated-config-sharing)', () => {
	const TRUST = `${API}/federated-config/trust`
	let before: Record<string, string> = {}

	test.beforeAll(async ({ request }) => {
		before = await (await request.get(TRUST)).json()
	})

	test.afterAll(async ({ request }) => {
		await request.put(TRUST, {
			headers: { 'Content-Type': 'application/json' },
			data: before,
		})
	})

	test('an administrator saves the allowed sources and sees this instance key', async ({
		page,
		request,
	}) => {
		const key = (
			await (await request.get(`${API}/federated-config/public-key`)).json()
		).publicKey
		await page.goto('/index.php/settings/admin/openregister', {
			waitUntil: 'domcontentloaded',
		})
		// The section sits on the Integrations tab of the admin settings.
		await page
			.getByRole('tab', { name: 'Integrations' })
			.click({ timeout: 30_000 })
		const section = page.locator('#federated-config-trust')
		await section.scrollIntoViewIfNeeded({ timeout: 15_000 })
		await expect(section.locator('#federated-trust-public-key')).toHaveValue(key)

		const sources = section.locator('#federated-trust-sources')
		await expect(sources).toBeEnabled()
		await sources.fill('ConductionNL, gemeente-voorbeeld/zaaktypen')
		await section.getByRole('button', { name: 'Save' }).click()

		await expect
			.poll(
				async () =>
					(await (await request.get(TRUST)).json()).sourceAllowlist,
			)
			.toContain('ConductionNL')
	})
})

test.describe('store kind chips (federated-config-sharing)', () => {
	test('each offered kind chip reads its type name, not its id', async ({
		page,
		request,
	}) => {
		const served = await (await request.get(`${API}/store/items`)).json()
		await page.goto('/index.php/apps/openregister/store', {
			waitUntil: 'domcontentloaded',
		})
		const store = page.locator('[data-testid="store-page"]')
		await expect(store).toBeVisible({ timeout: 30_000 })
		for (const kind of served.kinds as string[]) {
			const name = served.kindNames?.[kind]
			expect(name, `the engine names ${kind}`).toBeTruthy()
			await expect(
				store.getByText(name, { exact: true }).first(),
			).toBeVisible()
			await expect(store.getByText(kind, { exact: true })).toHaveCount(0)
		}
	})
})
