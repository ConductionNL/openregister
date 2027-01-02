/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Credential sharing through the personal settings screen (shared-credentials-and-flows 10.1).
 *
 * The owner shares a broker credential with another person from the Credentials
 * section (nextcloud-vue CnCredentials + CnCredentialSharePanel), the other person
 * finds it under "Shared with you", a broker call as that person is let through the
 * access check, and after the owner removes the share the same call is refused.
 *
 * "Let through" is asserted as "not 403": the credential's provider host is a real
 * outside API and the secret is fake, so the upstream answer (an error from the
 * provider, or 502 when the sandbox cannot reach it) is not what this test is about.
 * 403 is the broker's one answer for a caller the share list does not admit.
 *
 * Users are the fixed e2e-owner / e2e-other accounts the seed command creates
 * (see object-sharing.spec.ts for why they are fixed).
 *
 * @spec openspec/changes/archive/2026-12-27-shared-credentials-and-flows/tasks.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const OWNER = 'e2e-owner'
const OTHER = 'e2e-other'
const PASS = 'E2e-Share-Pass-123'
const RUN = Math.random().toString(36).slice(2, 10)
const NAME = `Shared key ${RUN}`

const CREDENTIALS = '/index.php/apps/openregister/api/credentials'
// App.vue opens the user settings dialog on this hash.
const SETTINGS_PATH = '/index.php/apps/openregister/#user-settings'

async function apiAs(user: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

async function pageAs(browser: Browser, user: string): Promise<Page> {
	// The config sends admin Basic auth (and an admin storage state) to every context;
	// this context carries the user's own instead.
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	// The first-run wizard and walkthrough would open over the settings dialog.
	await context.addInitScript(() => {
		window.localStorage.setItem('cn-walkthrough-seen:openregister', '999.0.0')
		for (let v = 0; v <= 20; v++) {
			window.localStorage.setItem(
				`cn-setup-wizard-dismissed:openregister:${v}`,
				'1',
			)
		}
	})
	return context.newPage()
}

/** Open a credential's Share panel; the list reloads once after first paint, which can close it. */
async function openSharePanel(page: Page) {
	const item = page.locator('.cn-credentials__item', { hasText: NAME })
	await expect(item).toBeVisible({ timeout: 30_000 })
	const panel = item.getByTestId('credential-share-panel')
	await expect(async () => {
		if ((await panel.count()) === 0) {
			await item.getByTestId('credential-share-toggle').click()
		}
		await expect(panel).toBeVisible({ timeout: 2_000 })
	}).toPass({ timeout: 30_000 })
	return panel
}

async function brokerStatusAs(api: APIRequestContext, id: string): Promise<number> {
	const res = await api.post(`${CREDENTIALS}/${id}/session-request`, {
		data: { appId: 'openregister', method: 'GET', path: '/v1/balance' },
	})
	return res.status()
}

test.describe('sharing a credential from the settings screen', () => {
	test.describe.configure({ mode: 'serial' })

	let owner: APIRequestContext
	let other: APIRequestContext
	let credentialId = ''

	test.beforeAll(async () => {
		owner = await apiAs(OWNER)
		other = await apiAs(OTHER)
		const created = await owner.post(CREDENTIALS, {
			data: {
				name: NAME,
				provider: 'stripe',
				secret: `sk_test_${RUN}`,
				allowedApps: ['openregister'],
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		credentialId = String(body.id ?? body.uuid ?? body['@self']?.id)
		expect(credentialId).not.toBe('')
	})

	test.afterAll(async () => {
		if (credentialId !== '') {
			await owner.delete(`${CREDENTIALS}/${credentialId}`)
		}
		await owner.dispose()
		await other.dispose()
	})

	test('before any share the other person cannot use it', async () => {
		expect(await brokerStatusAs(other, credentialId)).toBe(403)
	})

	test('the owner shares it with a person through the Share panel', async ({
		browser,
	}) => {
		const page = await pageAs(browser, OWNER)
		await page.goto(SETTINGS_PATH)

		const panel = await openSharePanel(page)
		await expect(panel.getByTestId('credential-share-empty')).toBeVisible()
		await panel.getByTestId('credential-share-who').locator('input').fill(OTHER)
		await page
			.getByRole('option', { name: new RegExp(OTHER) })
			.first()
			.click()

		const saved = page.waitForResponse(
			(r) =>
				r.url().includes(`/credentials/${credentialId}/shares`)
				&& r.request().method() === 'PUT',
		)
		await panel.getByTestId('credential-share-add').click()
		expect((await saved).status()).toBe(200)
		await expect(panel.getByTestId('credential-share-row')).toHaveCount(1)

		const shares = await (
			await owner.get(`${CREDENTIALS}/${credentialId}/shares`)
		).json()
		expect(JSON.stringify(shares)).toContain(OTHER)
		await page.context().close()
	})

	test('the other person sees it under Shared with you and may use it', async ({
		browser,
	}) => {
		const page = await pageAs(browser, OTHER)
		await page.goto(SETTINGS_PATH)

		const shared = page.getByTestId('credentials-shared-with-me')
		await expect(shared).toBeVisible({ timeout: 30_000 })
		await expect(
			shared.getByTestId('credential-shared-row').filter({ hasText: NAME }),
		).toHaveCount(1)
		// Read only: the recipient gets no Share or Delete on someone else's credential.
		await expect(shared.getByTestId('credential-share-toggle')).toHaveCount(0)
		await page.context().close()

		expect(await brokerStatusAs(other, credentialId)).not.toBe(403)
	})

	test('after the owner removes the share the call is refused again', async ({
		browser,
	}) => {
		const page = await pageAs(browser, OWNER)
		await page.goto(SETTINGS_PATH)

		const panel = await openSharePanel(page)
		await expect(panel.getByTestId('credential-share-row')).toHaveCount(1)

		const saved = page.waitForResponse(
			(r) =>
				r.url().includes(`/credentials/${credentialId}/shares`)
				&& r.request().method() === 'PUT',
		)
		await panel.getByTestId('credential-share-remove').click()
		expect((await saved).status()).toBe(200)
		await expect(panel.getByTestId('credential-share-empty')).toBeVisible()
		await page.context().close()

		expect(await brokerStatusAs(other, credentialId)).toBe(403)
		const list = await (await other.get(`${CREDENTIALS}/shared-with-me`)).json()
		expect(JSON.stringify(list)).not.toContain(NAME)
	})
})
