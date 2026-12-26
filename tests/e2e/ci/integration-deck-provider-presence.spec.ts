/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE DECK LEAF FOLLOWS THE DECK APP (integration-deck, provider registration).
 *
 * With Deck enabled a record's Integrations widget shows the Deck leaf (its
 * cards and Link/Create actions) and the integration registry reports `deck`
 * enabled. With Deck disabled (over the OCS app API, as an administrator
 * would in Apps) the registry reports it off and the Deck tab shows the
 * 'Deck not available' set-up state instead of the leaf (the widget keeps a
 * tab per integration by design, CnIntegrationWidget AVAILABILITY). Deck is enabled again afterwards,
 * whatever the outcome, so the specs after this one find it.
 *
 * Needs the Deck app (tests/e2e/ci/seed.sh installs it). The CI suite runs
 * with one worker, so switching Deck off cannot race another spec.
 *
 * SELF-CLEANING: the object, register and schema are removed; Deck is
 * re-enabled.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const APPS = '/ocs/v2.php/cloud/apps'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
let schemaId = ''
let schemaSlug = ''
let uuid = ''

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** Open the record and its Integrations tab; resolve once the widget's tab strip is drawn. */
async function openIntegrations(page: Page): Promise<void> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${uuid}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
	await expect(
		integrations,
		'no Integrations tab on the object detail page',
	).toBeVisible({ timeout: 30_000 })
	await expect(async () => {
		await clearDialogs(page)
		await integrations.click()
		await expect(integrations).toHaveAttribute('aria-selected', 'true', {
			timeout: 2_000,
		})
		// Calendar and Contacts stay enabled, so the strip is drawn either way.
		await expect(
			page.locator('[data-testid^="cn-integration-widget-tab-"]').first(),
		).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
}

/** The ids the integration registry reports as enabled (it lists every provider, with an `enabled` flag). */
async function registryIds(): Promise<string[]> {
	const response = await api.get(`${API}/integrations`)
	expect(response.ok(), `integration registry: ${response.status()}`).toBeTruthy()
	const rows: Array<{ id?: string; enabled?: boolean }> =
		(await response.json()).integrations ?? []
	return rows.filter((row) => row.enabled === true).map((row) => String(row.id))
}

async function setDeck(enabled: boolean): Promise<void> {
	const response = enabled
		? await api.post(`${APPS}/deck`)
		: await api.delete(`${APPS}/deck`)
	expect(
		response.ok(),
		`${enabled ? 'enable' : 'disable'} deck: ${response.status()}`,
	).toBeTruthy()
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('the Deck leaf follows the Deck app', () => {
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

		const apps = await api.get(`${APPS}?filter=enabled&format=json`)
		const enabled: string[] = apps.ok()
			? ((await apps.json()).ocs?.data?.apps ?? [])
			: []
		expect(
			enabled,
			'the Deck app must be enabled (tests/e2e/ci/seed.sh)',
		).toContain('deck')

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Melding ${RUN}`,
				slug: `melding-deckapp-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Deck app ${RUN}`,
				slug: `deckapp-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const object = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}`,
			{ data: { titel: 'Bankje beklad' } },
		)
		expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
		const body = await object.json()
		uuid = body.id ?? body['@self']?.id
	})

	test.afterAll(async () => {
		await api.post(`${APPS}/deck`).catch(() => {})
		if (uuid) {
			await api
				.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`)
				.catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	/**
	 * @e2e integration-deck::present-when-deck-installed
	 */
	test('with Deck enabled the record shows the Deck leaf and the registry reports deck enabled', async ({
		page,
	}) => {
		expect(await registryIds()).toContain('deck')
		await openIntegrations(page)
		await page.getByTestId('cn-integration-widget-tab-deck').click()
		const panel = page.locator('.cn-integration-widget__panel')
		await expect(panel.locator('.cn-deck-tab')).toBeVisible({ timeout: 15_000 })
		await expect(
			panel.getByRole('button', { name: 'Link existing card' }),
		).toBeVisible()
		await expect(panel.getByText(/not available/)).toHaveCount(0)
	})

	/**
	 * @e2e integration-deck::hidden-when-deck-missing
	 */
	test('with Deck disabled the registry reports deck off and the tab shows it is not available', async ({
		page,
	}) => {
		await setDeck(false)
		try {
			expect(await registryIds()).not.toContain('deck')
			// The widget keeps a tab for an integration whose app is off and
			// shows its set-up state there instead of the cards.
			await openIntegrations(page)
			await page.getByTestId('cn-integration-widget-tab-deck').click()
			const panel = page.locator('.cn-integration-widget__panel')
			await expect(panel.getByText(/not available/).first()).toBeVisible({
				timeout: 15_000,
			})
			await expect(panel.locator('.cn-deck-tab')).toHaveCount(0)
			await expect(
				panel.getByRole('button', { name: 'Link existing card' }),
			).toHaveCount(0)
		} finally {
			await setDeck(true)
		}
		// And back: the tab returns once Deck is enabled again.
		expect(await registryIds()).toContain('deck')
		await openIntegrations(page)
		await page.getByTestId('cn-integration-widget-tab-deck').click()
		await expect(
			page.locator('.cn-integration-widget__panel .cn-deck-tab'),
		).toBeVisible({ timeout: 15_000 })
	})
})
