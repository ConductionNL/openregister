/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Machine credentials an administrator manages (scoped-api-tokens-machine-callers
 * W.6, REQ-SAT-007).
 *
 * On the Access tab of the OpenRegister admin settings an administrator
 * provisions a credential for a supplier, sees the token once, sees the
 * credential listed with its owner group and contact, calls the API with the
 * token (200), revokes it and calls again (401).
 *
 * Hermetic: it creates its own owner group and a run-unique account name.
 *
 * @e2e auth-system::a-functional-administrator-issues-and-later-revokes-a-credential-for-a-supplier
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const PAGE = '/index.php/settings/admin/openregister'
const WHOAMI = '/index.php/apps/openregister/api/whoami'

const RUN = randomBytes(4).toString('hex')
const NAME = `leverancier-scan-${RUN}`
const UID = `svc-${NAME}`
const GROUP = `team-dip-${RUN}`

/** Basic auth header for a user and password. */
function basic(user: string, password: string): string {
	return `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`
}

test.describe('machine credentials', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	let admin: APIRequestContext

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: basic(ADMIN, ADMIN_PASS),
			},
		})
		const created = await admin.post('/ocs/v2.php/cloud/groups', {
			form: { groupid: GROUP },
		})
		expect(created.status(), 'the owner group is created').toBe(200)
	})

	test.afterAll(async () => {
		await admin.delete(`/ocs/v2.php/cloud/users/${UID}`)
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}`)
		await admin.dispose()
	})

	test('provision, list, call, revoke, call again', async ({ page }) => {
		await page.goto(`${PAGE}#access`, { waitUntil: 'domcontentloaded' })
		const section = page.locator('#machine-credentials')
		await expect(section).toBeVisible({ timeout: 30_000 })

		await section
			.locator('[data-test="mc-name"]')
			.locator('xpath=descendant-or-self::input')
			.fill(NAME)
		await section
			.locator('[data-test="mc-owner-group"]')
			.locator('xpath=descendant-or-self::input')
			.fill(GROUP)
		await section
			.locator('[data-test="mc-contact-name"]')
			.locator('xpath=descendant-or-self::input')
			.fill('Servicedesk Leverancier')
		await section
			.locator('[data-test="mc-contact-email"]')
			.locator('xpath=descendant-or-self::input')
			.fill('servicedesk@leverancier.example')
		await section
			.locator('[data-test="mc-purpose"]')
			.locator('xpath=descendant-or-self::input')
			.fill('Scanned documents into the document register')
		await section
			.locator('[data-test="mc-schemas"]')
			.locator('xpath=descendant-or-self::input')
			.fill('document')
		const until = new Date(Date.now() + 30 * 86400_000)
			.toISOString()
			.slice(0, 10)
		await section
			.locator('[data-test="mc-expires"]')
			.locator('xpath=descendant-or-self::input')
			.fill(until)

		const created = page.waitForResponse(
			(r) =>
				/\/api\/(v1\/)?admin\/machine-credentials$/.test(r.url())
				&& r.request().method() === 'POST',
		)
		await section.locator('[data-test="mc-create"]').click()
		expect((await created).status(), 'the credential is created').toBe(201)

		const token = (
			await section.locator('[data-test="mc-token"]').innerText()
		).trim()
		expect(token.length, 'the token is shown once').toBeGreaterThan(30)

		const row = section.locator(`[data-test="mc-row-${UID}"]`)
		await expect(row).toContainText(GROUP)
		await expect(row).toContainText('servicedesk@leverancier.example')
		await expect(row).not.toContainText(token)

		// An empty storage state: the describe's admin session cookie would win over Basic auth.
		const machine = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: basic(UID, token),
			},
		})
		const before = await machine.get(WHOAMI)
		expect(before.status(), 'the token works before revoking').toBe(200)
		expect((await before.json()).user).toBe(UID)

		const revoked = page.waitForResponse(
			(r) =>
				r.url().endsWith(`/admin/machine-credentials/${UID}`)
				&& r.request().method() === 'DELETE',
		)
		await section.locator(`[data-test="mc-revoke-${UID}"]`).click()
		expect((await revoked).status(), 'the credential is revoked').toBe(200)

		const after = await machine.get(WHOAMI)
		expect(after.status(), 'the token is refused after revoking').toBe(401)
		await machine.dispose()
	})
})
