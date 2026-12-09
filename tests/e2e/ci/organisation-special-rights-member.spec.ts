import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A MEMBER EDITS AN ORGANISATION BUT NOT WHO HOLDS ITS SPECIAL RIGHTS.
 *
 * A member who is not the organisation's owner opens it in the organisation
 * editor. The Special rights tab says only an administrator or the owner can
 * change them, and its group pickers cannot be changed. The member renames the
 * organisation and the save goes through, the special rights unchanged.
 *
 * @e2e organisation-special-rights::a-member-renames-the-organisation
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user and organisation over the
 * OCS and OpenRegister APIs and removes the user afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const MEMBER = `lid${RUN}`
const MEMBER_PASS = `Organisatie-${RUN}-e2e!`
const NAME = `Wijkteam ${RUN}`
const RENAMED = `Wijkteam Noord ${RUN}`

test.describe.configure({ mode: 'serial', timeout: 120_000 })
test.use({ viewport: { width: 1600, height: 1000 } })

let admin: APIRequestContext
let uuid = ''

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
	const user = await admin.post('/ocs/v2.php/cloud/users?format=json', { data: { userid: MEMBER, password: MEMBER_PASS } })
	expect(user.ok(), await user.text()).toBeTruthy()
	const created = await admin.post(`${API}/organisations`, { data: { name: NAME, description: 'Created by an e2e spec.' } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	uuid = String(body.organisation?.uuid ?? body.uuid)
	const joined = await admin.post(`${API}/organisations/${uuid}/join`, { data: { userId: MEMBER } })
	expect(joined.status(), await joined.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	await admin.delete(`/ocs/v2.php/cloud/users/${MEMBER}?format=json`).catch(() => undefined)
	await admin.dispose()
})

/**
 * The organisation as the admin reads it.
 *
 * @return The organisation.
 */
async function stored(): Promise<Record<string, any>> {
	const read = await admin.get(`${API}/organisations/${uuid}`)
	expect(read.status(), await read.text()).toBe(200)
	const body = await read.json()
	return body.organisation ?? body
}

/**
 * A page signed in as the member, not the admin.
 *
 * @param browser The browser.
 * @return The page.
 */
async function asMember(browser: import('@playwright/test').Browser): Promise<Page> {
	// Its own credentials: the suite's config sends the admin's Authorization
	// header from every context unless replaced here.
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: { Authorization: `Basic ${Buffer.from(`${MEMBER}:${MEMBER_PASS}`).toString('base64')}`, 'OCS-APIRequest': 'true' },
	})
	const page = await context.newPage()
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(page.locator('#user-menu, header [aria-label="Settings menu"]').first()).toBeVisible({ timeout: 60_000 })
	return page
}

test('a member renames the organisation and cannot change its special rights', async ({ browser }) => {
	const before = await stored()
	const page = await asMember(browser)
	await page.goto('/index.php/apps/openregister/organisation', { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('heading', { name: 'Organisations', level: 1 })).toBeVisible({ timeout: 30_000 })
	// A new user's first visit opens the support dialog over the page, late.
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	await support.waitFor({ state: 'visible', timeout: 10_000 }).catch(() => undefined)
	if (await support.isVisible()) {
		await support.getByRole('button', { name: 'Close' }).first().click()
		await expect(support).toBeHidden()
	}
	// The table view: one row per organisation, with its own actions.
	await page.getByRole('button', { name: 'Table' }).click()
	const row = page.getByRole('row').filter({ hasText: NAME }).first()
	await expect(row).toBeVisible({ timeout: 30_000 })
	await row.getByRole('button', { name: 'Actions' }).click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()

	const dialog = page.getByRole('dialog', { name: 'Edit organisation' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await dialog.getByRole('tab', { name: 'Security' }).click()
	await dialog.getByRole('tab', { name: 'Special rights' }).click()
	await expect(dialog.getByTestId('special-rights-readonly')).toHaveText('Only an administrator or the owner of this organisation can change its special rights.')
	for (const picker of await dialog.locator('.special-rights-table .v-select').all()) {
		await expect(picker).toHaveClass(/vs--disabled/)
	}

	await dialog.getByRole('tab', { name: 'Settings' }).click().catch(() => undefined)
	const name = dialog.getByRole('textbox', { name: /^Name/ })
	await name.fill(RENAMED)
	await dialog.getByRole('button', { name: 'Save' }).click()
	await expect(page.locator('.notecard, [class*="note-card"]').filter({ hasText: /saved|updated|success/i }).first()
		.or(page.getByText(/Organisation (saved|updated)/i).first())).toBeVisible({ timeout: 30_000 })

	await expect.poll(async () => (await stored()).name, { timeout: 30_000 }).toBe(RENAMED)
	const after = await stored()
	expect(after.authorization?.llm_use).toEqual(before.authorization?.llm_use)
	await page.context().close()
})
