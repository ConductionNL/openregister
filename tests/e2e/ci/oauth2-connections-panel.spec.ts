/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The connected-accounts panel in the user settings dialog
 * (openspec/specs/credential-oauth2-connect/spec.md, requirement "A person can
 * connect, see and repair a connection from user settings"):
 *
 * 1. the panel offers the provider picker and the connect action;
 * 2. a connection in relink_needed carries the Relink needed chip, and its
 *    Reconnect asks the server to start a flow onto that same credential
 *    (same id, provider and server); the server cannot reach the reserved
 *    .example host, so the person is told the provider did not accept it;
 * 3. a connection shows its account handle, granted scopes and expiry, and no
 *    token or vault reference anywhere on the panel.
 *
 * Hermetic: one connection is seeded as the broker's metadata object over the
 * API (the secret never lives there) and removed in afterAll. The start request
 * is real, not stubbed. The API-only parts of the connect flow (client
 * metadata, callback refusals, provider list) are in
 * tests/e2e/credential-oauth2-connect.spec.ts and belong to Newman.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
 */

import { expect, test } from '@playwright/test'

const ADMIN = process.env.OR_USER || 'admin'
const PASSWORD = process.env.OR_PASSWORD || 'admin'

// The user settings dialog; App.vue opens it on this hash.
const SETTINGS_PATH = '/apps/openregister/#user-settings'
// The broker's metadata objects: one per stored credential, no secret in them.
const BROKER_OBJECTS_PATH =
	'/index.php/apps/openregister/api/objects/credential-broker/brokeredcredential'

/**
 * Basic-auth header for the seeding calls.
 *
 * @return The Authorization header.
 */
function authHeader(): Record<string, string> {
	const encoded = Buffer.from(`${ADMIN}:${PASSWORD}`).toString('base64')

	return { Authorization: `Basic ${encoded}`, 'OCS-APIRequest': 'true' }
}

test.describe('the connected-accounts panel', () => {
	test('shows the connect action on personal settings', async ({ page }) => {
		await page.goto(SETTINGS_PATH)

		const section = page.getByTestId('oauth2-connections-section')
		await expect(section).toBeVisible()
		await expect(page.getByTestId('oauth2-connect-button')).toBeVisible()
		await expect(page.getByTestId('oauth2-provider-select')).toBeVisible()
	})

	// One connection of the admin's own, in relink_needed, seeded as the broker's
	// metadata object (the secret never lives there). Its server is on the
	// reserved .example domain, so a real start can never reach it.
	const RUN = Math.random().toString(36).slice(2, 10)
	const SEEDED = {
		name: `Mastodon ${RUN}`,
		provider: 'mastodon',
		owner: ADMIN,
		kind: 'oauth2-token-set',
		status: 'relink_needed',
		scopes: ['read', 'write:statuses'],
		account: { handle: `@gemeente-${RUN}@social.example` },
		expiresAt: '2027-01-15T10:00:00+00:00',
		instanceBaseUrl: 'https://social.example',
	}
	let seededId = ''

	// The first-run setup wizard and walkthrough would open over the settings
	// dialog on a fresh instance and swallow the clicks.
	test.beforeEach(async ({ page }) => {
		await page.addInitScript(() => {
			window.localStorage.setItem(
				'cn-walkthrough-seen:openregister',
				'999.0.0',
			)
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:openregister:${v}`,
					'1',
				)
			}
		})
	})

	test.beforeAll(async ({ request }) => {
		const created = await request.post(BROKER_OBJECTS_PATH, {
			headers: authHeader(),
			data: SEEDED,
		})
		expect(created.status(), await created.text()).toBe(201)
		seededId = String((await created.json())['@self'].id)
	})

	test.afterAll(async ({ request }) => {
		if (seededId !== '') {
			await request.delete(`${BROKER_OBJECTS_PATH}/${seededId}`, {
				headers: authHeader(),
			})
		}
	})

	/**
	 * @e2e credential-oauth2-connect::a-connection-that-needs-repair-says-so-and-offers-the-repair
	 */
	test('a connection in relink_needed says so and its Reconnect starts the flow onto it', async ({
		page,
	}) => {
		await page.goto(SETTINGS_PATH)

		const item = page.getByTestId(`oauth2-connection-${seededId}`)
		await expect(item).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId(`oauth2-status-${seededId}`)).toHaveText(
			'Relink needed',
		)

		// Reconnect asks the server to start a flow for THIS credential: same id,
		// same provider and server, so the re-authorisation lands on it.
		const start = page.waitForRequest(
			(req) =>
				req.url().includes('/api/v1/credentials/oauth2/start')
				&& req.method() === 'POST',
		)
		await page.getByTestId(`oauth2-reconnect-${seededId}`).click()
		const body = (await start).postDataJSON()
		expect(body).toMatchObject({
			credentialId: seededId,
			provider: 'mastodon',
			instanceBaseUrl: 'https://social.example',
		})

		// The server cannot reach social.example: the person is told so on the panel.
		await expect(page.getByTestId('oauth2-connections-error')).toContainText(
			"The provider's server did not accept the connection. Try again later.",
		)
	})

	/**
	 * @e2e credential-oauth2-connect::the-panel-shows-no-secret-material
	 */
	test('a connection shows its handle, scopes and expiry, and no token', async ({
		page,
	}) => {
		await page.goto(SETTINGS_PATH)

		const item = page.getByTestId(`oauth2-connection-${seededId}`)
		await expect(item).toBeVisible({ timeout: 30_000 })
		await expect(item.locator('.oauth2-connections__handle')).toHaveText(
			SEEDED.account.handle,
		)
		await expect(item.locator('.oauth2-connections__scopes')).toHaveText(
			'read, write:statuses',
		)
		await expect(item.locator('.oauth2-connections__expiry')).toContainText(
			'Expires',
		)
		await expect(item.locator('.oauth2-connections__expiry')).toContainText(
			'2027',
		)

		const panelText = await page
			.getByTestId('oauth2-connections-section')
			.innerText()
		for (const secret of [
			'Bearer ',
			'access_token',
			'refresh_token',
			'vaultRef',
			'clientCredentialRef',
			'code_verifier',
		]) {
			expect(panelText).not.toContain(secret)
		}
	})
})
