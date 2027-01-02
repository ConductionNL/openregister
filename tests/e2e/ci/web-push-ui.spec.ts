/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Browser web push as people see it (web-push-delivery), in a browser.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * The PHPUnit and jest specs check the key store, the controller and the
 * client against mocks. This spec opens real pages and proves:
 * - the admin Notifications tab says whether a VAPID keypair exists: on a
 *   clean instance (no keypair) it says so and names the occ command; with a
 *   keypair it says so and shows the public key. A clean instance cannot hold
 *   a keypair without occ, so the second test answers the page's own
 *   vapid-public-key call with a configured key; the private key is never in
 *   what the page receives or draws;
 * - loading OpenRegister's pages asks the browser for no notification
 *   permission and subscribes to nothing: the spec counts every call to
 *   `Notification.requestPermission` and `PushManager.subscribe`.
 *
 * Read-only: it changes no setting.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN_PAGE = '/index.php/settings/admin/openregister'
const APP = '/index.php/apps/openregister'
// An uncompressed P-256 point, base64url: the shape of a VAPID public key.
const PUBLIC_KEY =
	'BEl62iUYgUivxIkv69yViEuiBIa-Ib9-SkvMeAtA3LFgDzkrxZJjSgSnfckjBJuBkr3qBUYIHBQFLXYp5Nksh8U'

/**
 * Count calls to the permission prompt and to push subscription from the
 * first script on every page.
 *
 * @param page The page
 */
async function countPushCalls(page: Page): Promise<void> {
	await page.addInitScript(() => {
		const w = window as any
		w.__pushCalls = { requestPermission: 0, subscribe: 0 }
		if (typeof w.Notification === 'function') {
			const original = w.Notification.requestPermission
			w.Notification.requestPermission = (...args: unknown[]) => {
				w.__pushCalls.requestPermission++
				return original.apply(w.Notification, args)
			}
		}
		if (w.PushManager?.prototype?.subscribe) {
			const original = w.PushManager.prototype.subscribe
			w.PushManager.prototype.subscribe = function (...args: unknown[]) {
				w.__pushCalls.subscribe++
				return original.apply(this, args)
			}
		}
	})
}

test.describe('web-push-delivery in the browser', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	// @e2e web-push-delivery::admin-views-vapid-status
	test('the admin Notifications tab says whether a VAPID keypair exists', async ({
		page,
	}) => {
		// A clean instance: no keypair, the page says so and names the command.
		await page.goto(`${ADMIN_PAGE}#notifications`, {
			waitUntil: 'domcontentloaded',
		})
		const vapid = page.locator('.push-vapid-section')
		await expect(vapid).toBeVisible({ timeout: 30_000 })
		await expect(vapid).toContainText('Browser web push is not configured', {
			timeout: 30_000,
		})
		await expect(vapid.locator('.push-vapid-section__command')).toHaveText(
			'occ openregister:web-push:generate-vapid',
		)
		await expect(vapid).not.toContainText('VAPID public key')

		// With a keypair: configured, and the public key on screen.
		let served = ''
		await page.route(
			'**/apps/openregister/webpush/vapid-public-key',
			async (route) => {
				const response = await route.fetch()
				const body = await response.json()
				expect(
					body,
					'the endpoint never sends a private key',
				).not.toHaveProperty('privateKey')
				served = JSON.stringify({
					...body,
					configured: true,
					publicKey: PUBLIC_KEY,
				})
				await route.fulfill({ response, body: served })
			},
		)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(vapid).toContainText('Browser web push is configured', {
			timeout: 30_000,
		})
		await expect(vapid.locator('.push-vapid-section__key-value')).toHaveText(
			PUBLIC_KEY,
		)
		await expect(vapid.locator('.push-status--success')).toHaveCount(1)
		await expect(vapid).not.toContainText('is not configured')
		expect(served, 'the page asked for the key').not.toBe('')
		await expect(page.locator('body')).not.toContainText(/private key:/i)
	})

	// @e2e web-push-delivery::no-permission-prompt-on-page-load
	test('opening OpenRegister pages asks for no notification permission', async ({
		page,
	}) => {
		await countPushCalls(page)
		// The pages a user opens first: the dashboard, a list, a log and the admin page.
		for (const url of [
			`${APP}/`,
			`${APP}/registers`,
			`${APP}/search-trails`,
			`${ADMIN_PAGE}#notifications`,
		]) {
			await page.goto(url, { waitUntil: 'domcontentloaded' })
			await page
				.waitForLoadState('domcontentloaded', { timeout: 30_000 })
				.catch(() => {})
			const calls = await page.evaluate(() => (window as any).__pushCalls)
			expect(calls, `${url}: the counter is installed`).toBeTruthy()
			expect(
				calls.requestPermission,
				`${url}: no permission prompt on load`,
			).toBe(0)
			expect(calls.subscribe, `${url}: no subscription on load`).toBe(0)
		}
	})
})
