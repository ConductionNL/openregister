import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHAT THE ENTITY RECOGNITION CARD SAYS ABOUT THE INSTANCE'S APPS.
 *
 * anonymiser-backend-selection (openspec/specs/anonymiser-backend-selection/
 * spec.md), the two scenarios whose THEN is on the admin screen and depends on
 * which apps the instance has:
 *
 * - AppAPI missing: with app_api disabled the card tells the admin to install
 *   AppAPI (and the OpenAnonymiser ExApp), and the state reads appapi_missing.
 * - A detected ExApp: with the method never chosen (`auto`) and
 *   `openanonymiser_light` enabled, the Detection method select shows
 *   OpenAnonymiser, never an "auto" entry.
 *
 * The ExApp is the stand-in app tests/e2e/ci/fixtures/openanonymiser_light
 * (seed.sh copies it in, disabled): OpenRegister detects the ExApp by asking
 * the app manager whether that id is enabled, nothing more.
 *
 * HERMETIC: the raw file settings are restored, app_api is put back the way it
 * was, the stand-in is disabled again, and the OpenAnonymiser probe is
 * refreshed afterwards so no later spec reads this file's cached probe.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const FILES_API = '/index.php/apps/openregister/api/settings/files'
const STATE_API =
	'/index.php/apps/openregister/api/admin/anonymisation/backend-state'
const PROBE_API =
	'/index.php/apps/openregister/api/admin/anonymisation/test-connection'
const RAW_KEY =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/fileManagement'
const APPS_API = '/ocs/v2.php/cloud/apps'
const STAND_IN = 'openanonymiser_light'

let api: APIRequestContext
let snapshot = ''
let appApiWasEnabled = true

/** Whether an app is enabled, per the provisioning API. */
async function isEnabled(appId: string): Promise<boolean> {
	const res = await api.get(`${APPS_API}?filter=enabled`)
	expect(res.ok(), await res.text()).toBe(true)
	const apps: string[] = (await res.json()).ocs?.data?.apps ?? []
	return apps.includes(appId)
}

/** Enable or disable an app through the provisioning API. */
async function setEnabled(appId: string, on: boolean): Promise<void> {
	const res = on
		? await api.post(`${APPS_API}/${appId}`)
		: await api.delete(`${APPS_API}/${appId}`)
	expect(
		res.ok(),
		`${on ? 'enable' : 'disable'} ${appId}: ${await res.text()}`,
	).toBe(true)
}

/** Probe OpenAnonymiser afresh, so the cached probe behind the state matches the apps now enabled. */
async function reprobe(): Promise<{ error?: string | null }> {
	const res = await api.post(PROBE_API, { data: { method: 'openanonymiser' } })
	expect(res.ok(), await res.text()).toBe(true)
	return res.json()
}

/** The resolved backend state. */
async function backendState(): Promise<Record<string, any>> {
	const res = await api.get(STATE_API)
	expect(res.ok(), await res.text()).toBe(true)
	return res.json()
}

/** Open the admin settings on the Entity recognition card, unfolded. */
async function openRecognition(page: Page): Promise<Locator> {
	await page.goto(
		'/index.php/settings/admin/openregister#section-text-extraction',
		{ waitUntil: 'domcontentloaded' },
	)
	const section = page.locator('#section-text-extraction')
	await expect(section).toBeVisible({ timeout: 30_000 })
	await section
		.locator('.settings-card .collapsible-header')
		.filter({ hasText: /Entity recognition$/ })
		.click()
	await expect(section.getByText('Detection method', { exact: true })).toBeVisible(
		{ timeout: 15_000 },
	)
	return section
}

/** The setting holding the Detection method select. */
function methodItem(section: Locator): Locator {
	return section.locator('.setting-item').filter({
		has: section.page().locator('label[for="entity-recognition-method"]'),
	})
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('detection backend and the instance apps', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1200 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const raw = await api.get(RAW_KEY)
		expect(raw.ok(), await raw.text()).toBe(true)
		snapshot = String((await raw.json()).ocs?.data?.data ?? '')
		appApiWasEnabled = await isEnabled('app_api')
	})

	test.afterAll(async () => {
		// Each step on its own: one failure must not leave the instance half restored.
		await api.delete(`${APPS_API}/${STAND_IN}`).catch(() => undefined)
		if (appApiWasEnabled) {
			await api.post(`${APPS_API}/app_api`).catch(() => undefined)
		}
		if (snapshot === '') {
			await api.delete(RAW_KEY).catch(() => undefined)
		} else {
			await api
				.post(RAW_KEY, { form: { value: snapshot } })
				.catch(() => undefined)
		}
		await api
			.post(PROBE_API, { data: { method: 'openanonymiser' } })
			.catch(() => undefined)
		await api.dispose()
	})

	/**
	 * @e2e anonymiser-backend-selection::appapi-missing-from-the-instance
	 */
	test('without AppAPI the card tells the admin to install AppAPI, and the state reads appapi_missing', async ({
		page,
	}) => {
		const seeded = await api.put(FILES_API, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
			},
		})
		expect(seeded.ok(), await seeded.text()).toBe(true)
		await setEnabled('app_api', false)
		expect(await isEnabled('app_api')).toBe(false)
		expect((await reprobe()).error).toBe('appapi_missing')

		const state = await backendState()
		expect(state.backends.openanonymiser.available).toBe(false)

		const section = await openRecognition(page)
		await expect(
			section
				.getByText(
					'AppAPI is not installed. Install AppAPI and the OpenAnonymiser ExApp to enable Dutch-focused PII detection.',
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		// Not the ExApp-only hint: the missing piece named is AppAPI.
		await expect(
			section.getByText(
				'The OpenAnonymiser ExApp is not installed. Install it to enable Dutch-focused PII detection.',
			),
		).toHaveCount(0)

		await setEnabled('app_api', appApiWasEnabled)
	})

	/**
	 * @e2e anonymiser-backend-selection::unconfigured-install-pre-selects-a-detected-exapp
	 */
	test('a never-chosen method with the OpenAnonymiser ExApp enabled shows OpenAnonymiser pre-selected, never auto', async ({
		page,
	}) => {
		test.skip(
			!appApiWasEnabled,
			'AppAPI is not enabled on this instance, so no ExApp can be detected',
		)
		// Never chosen: the stored method is the `auto` marker.
		const seeded = await api.put(FILES_API, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'auto',
			},
		})
		expect(seeded.ok(), await seeded.text()).toBe(true)
		const stored = await api.get(FILES_API)
		expect((await stored.json()).entityRecognitionMethod).toBe('auto')

		await setEnabled(STAND_IN, true)
		expect((await reprobe()).error ?? null).toBeNull()

		const state = await backendState()
		expect(state.activeMethod).toBe('openanonymiser')
		expect(state.effectiveMethod).toBe('openanonymiser')

		const section = await openRecognition(page)
		const selected = methodItem(section).locator('.vs__selected')
		await expect(selected).toContainText('OpenAnonymiser', { timeout: 30_000 })
		await expect(selected).not.toContainText(/auto/i)
		// Nor is "auto" offered as a choice.
		await methodItem(section).locator('.vs__dropdown-toggle').click()
		await expect(
			page.getByRole('option', { name: /OpenAnonymiser/ }).first(),
		).toBeVisible()
		await expect(page.getByRole('option', { name: /^auto$/i })).toHaveCount(0)
		await page.keyboard.press('Escape')

		await setEnabled(STAND_IN, false)
	})
})
