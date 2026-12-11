/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN APP'S OWN EVENT, OFFERED AND DELIVERED BY THE WEBHOOKS.
 *
 * app-declared-webhook-events (openspec/specs/app-declared-webhook-events/
 * spec.md), driven on the Webhooks pages:
 *
 *   - The event select of "Create webhook" lists the built-in events, and
 *     once an app declared an event, that event after them with the name,
 *     description and category the app gave it.
 *   - A webhook subscribed to the app's event receives exactly the payload
 *     the app's payload method returns: the delivery's log entry, opened from
 *     "View logs", shows that body.
 *
 * The declaring app is the stand-in tests/e2e/ci/fixtures/e2ewebhookevents
 * (seed.sh copies it in, disabled). Its boot() declares ParcelDeliveredEvent
 * and its admin route POST /apps/e2ewebhookevents/parcels/{parcel}/delivered
 * dispatches it, as the app would when a parcel is delivered.
 *
 * HERMETIC: the stand-in is enabled here and disabled again afterwards; the
 * webhook this file creates is deleted before and after.
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const APP = 'e2ewebhookevents'
const EVENT_CLASS = 'OCA\\E2eWebhookEvents\\Event\\ParcelDeliveredEvent'
const API = '/index.php/apps/openregister/api'
const APPS_API = '/ocs/v2.php/cloud/apps'
const RUN = Math.random().toString(36).slice(2, 8)
const HOOK_NAME = `Pakketten e2e ${RUN}`
const PARCEL = `PKT-${RUN}`

let api: APIRequestContext

/** Enable or disable the declaring stand-in through the provisioning API. */
async function setAppEnabled(on: boolean): Promise<void> {
	const res = on ? await api.post(`${APPS_API}/${APP}`) : await api.delete(`${APPS_API}/${APP}`)
	expect(res.ok(), `${on ? 'enable' : 'disable'} ${APP}: ${await res.text()}`).toBe(true)
}

/** Delete every webhook this file can have created. */
async function removeHooks(): Promise<void> {
	const res = await api.get(`${API}/webhooks`)
	if (!res.ok()) {
		return
	}
	const body = await res.json()
	const hooks: Array<{ id: number, name: string }> = body.results ?? body ?? []
	for (const hook of hooks) {
		if (typeof hook.name === 'string' && hook.name.startsWith('Pakketten e2e ')) {
			await api.delete(`${API}/webhooks/${hook.id}`)
		}
	}
}

/** Open "Create webhook" on its Events tab and unfold the event select. */
async function openEventSelect(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/webhooks', { waitUntil: 'domcontentloaded' })
	await page.getByRole('button', { name: 'Create webhook' }).click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog.getByRole('tab', { name: 'Events' }).click()
	await dialog.getByRole('combobox').first().click()
}

/** The titles of the event select's options, in the order they are offered. */
async function offeredEvents(page: Page): Promise<string[]> {
	const titles = page.locator('.vs__dropdown-menu [role="option"] .option-title')
	await expect(titles.first()).toBeVisible({ timeout: 30_000 })
	return (await titles.allInnerTexts()).map((title) => title.trim())
}

test.describe.configure({ mode: 'serial', timeout: 300_000 })

test.describe('an app\'s own event on the webhooks', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1200 } })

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
		await api.delete(`${APPS_API}/${APP}`)
		await removeHooks()
	})

	test.afterAll(async () => {
		await removeHooks().catch(() => undefined)
		await api.delete(`${APPS_API}/${APP}`).catch(() => undefined)
		await api.dispose()
	})

	/**
	 * @e2e app-declared-webhook-events::the-catalogue-shows-an-apps-events
	 */
	test('the event select offers the built-in events, then the app\'s declared event', async ({ page }) => {
		// Without the app, its event is not offered.
		await openEventSelect(page)
		const builtIn = await offeredEvents(page)
		expect(builtIn.length, 'built-in events are offered').toBeGreaterThan(0)
		expect(builtIn.some((label) => label.includes('Parcel delivered'))).toBe(false)
		await page.keyboard.press('Escape')

		await setAppEnabled(true)
		await openEventSelect(page)
		const withApp = await offeredEvents(page)

		// The built-in events unchanged and in their order, the declared one after them.
		expect(withApp.length).toBe(builtIn.length + 1)
		expect(withApp.slice(0, builtIn.length)).toEqual(builtIn)
		expect(withApp[withApp.length - 1]).toBe('Parcel delivered (E2E parcels)')

		// The option shows what the app declared: its description and category, type after.
		const declared = page.locator('.vs__dropdown-menu [role="option"]').last()
		await declared.scrollIntoViewIfNeeded()
		await expect(declared).toContainText('A parcel reached its recipient (e2e stand-in)')
		await expect(declared).toContainText(/E2E parcels\s*•\s*After/)

		// Picking it selects the app's class and offers the payload property the
		// catalogue gives it, as the one property to send.
		await declared.click()
		const dialog = page.getByRole('dialog')
		await expect(dialog.locator('.vs__selected').first()).toHaveText(EVENT_CLASS)
		await dialog.getByRole('combobox').nth(1).click()
		await expect(page.locator('.vs__dropdown-menu [role="option"]')).toHaveText(['payload'])
	})

	/**
	 * @e2e app-declared-webhook-events::the-apps-payload-reaches-the-webhook
	 */
	test('a webhook on the app\'s event is delivered the app\'s payload, as its log shows', async ({ page }) => {
		await setAppEnabled(true)

		// The receiver reads the event payload itself (payloadAsIs); the target is
		// this instance, which the admin-only allowPrivateTargets opt-in permits.
		const created = await api.post(`${API}/webhooks`, {
			data: {
				name: HOOK_NAME,
				url: `${BASE}/status.php`,
				method: 'POST',
				events: [EVENT_CLASS],
				enabled: true,
				configuration: { payloadAsIs: true, allowPrivateTargets: true },
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const hook = await created.json()

		// The app dispatches its event.
		const fired = await api.post(`/index.php/apps/${APP}/parcels/${PARCEL}/delivered`)
		expect(fired.status(), await fired.text()).toBe(200)

		// Delivery runs as a background job. cron.php in ajax mode runs one job per
		// call, oldest first, so call it until the attempt is logged.
		let logged = 0
		const deadline = Date.now() + 150_000
		while (logged === 0 && Date.now() < deadline) {
			for (let i = 0; i < 10; i++) {
				await api.get('/cron.php')
			}
			const logs = await (await api.get(`${API}/webhooks/${hook.id}/logs`)).json()
			logged = (logs.results ?? logs ?? []).length
		}
		expect(logged, 'the delivery attempt is logged').toBe(1)

		// Read it on screen: Webhooks > the hook's View logs > View details.
		await page.goto('/index.php/apps/openregister/webhooks', { waitUntil: 'domcontentloaded' })
		const row = page.locator('tr').filter({ hasText: HOOK_NAME })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'View logs' }).click()
		await expect(page.getByText('Webhook logs').first()).toBeVisible({ timeout: 30_000 })

		// The page opened from the hook's row is filtered to it, by name.
		const filter = page.locator('.vs__selected').first()
		await expect(filter).toHaveText(HOOK_NAME, { timeout: 30_000 })
		const logRow = page.locator('tbody tr').filter({ hasText: 'ParcelDeliveredEvent' })
		await expect(logRow).toHaveCount(1, { timeout: 30_000 })

		// Choosing the hook again from the filter keeps exactly its attempt.
		await page.getByRole('combobox').first().click()
		await page.locator('.vs__dropdown-menu [role="option"]').filter({ hasText: 'All webhooks' }).click()
		await expect(filter).toHaveText('All webhooks')
		await page.getByRole('combobox').first().click()
		await page.locator('.vs__dropdown-menu [role="option"]').filter({ hasText: HOOK_NAME }).click()
		await expect(filter).toHaveText(HOOK_NAME)
		await expect(page.locator('tbody tr')).toHaveCount(1, { timeout: 30_000 })
		await expect(logRow).toHaveCount(1)
		// The attempt names its webhook and, delivered with a 200, reads Success
		// (a delivery job run by web cron used to be logged as Failed: the
		// statistics write after it was refused for want of a user).
		await expect(logRow).toContainText(HOOK_NAME)
		await expect(logRow).toContainText('Success')
		await expect(logRow).toContainText('200')
		// One row action, so NcActions draws it inline.
		await logRow.getByRole('button', { name: 'View details' }).click()

		const body = page.locator('.codeBlock').filter({ hasText: 'Request body' }).locator('pre')
		await expect(body).toBeVisible({ timeout: 30_000 })
		// Exactly the app's payload: its three keys and nothing OpenRegister adds.
		expect(JSON.parse(await body.innerText())).toEqual({
			parcel: PARCEL,
			status: 'delivered',
			recipient: 'Fenna Jansen',
		})
	})
})
