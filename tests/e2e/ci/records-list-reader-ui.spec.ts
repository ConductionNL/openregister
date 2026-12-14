/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A READER CANNOT EDIT A CELL IN PLACE.
 *
 * objects-crud REQ-RFCE-002 "A cell in the records list can be edited in
 * place", scenario "a reader cannot edit". A schema grants read to a group
 * and update to the administrators only. A user in that group opens the
 * records list on /tables and double clicks the `reference` cell: the record
 * modal opens as before and no inline editor appears, and the stored value
 * stays what it was.
 *
 * HERMETIC: it creates its user, group, register, schema and record and
 * removes them.
 *
 * @e2e objects-crud::a-reader-cannot-edit
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Lezerslijst ${RUN}`
const READER = `lezer${RUN}`
const READER_PASS = `Lezer-${RUN}-Pass-2026`
const GROUP = `lezers${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let objectId = ''

/**
 * Close the dialogs a fresh instance can open on load or after the first search.
 *
 * @param page The page.
 */
async function clearDialogs(page: Page): Promise<void> {
	for (const selector of ['[data-testid-modal="cn-support-dialog"]', '[data-testid-modal="cn-wizard-dialog"]']) {
		const dialog = page.locator(selector)
		if (await dialog.isVisible().catch(() => false)) {
			await dialog.getByRole('button', { name: /Close|Cancel|Skip/ }).first().click().catch(() => page.keyboard.press('Escape'))
		}
	}
}

/**
 * Pick a register or schema in the tables page's search tab.
 *
 * @param page  The page.
 * @param index 0 for the register, 1 for the schema.
 * @param label The option to pick.
 */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	const option = page.getByRole('option', { name: label }).first()
	await expect(async () => {
		await clearDialogs(page)
		await select.click()
		await page.keyboard.press('Control+A')
		await page.keyboard.type(label)
		await expect(option).toBeVisible({ timeout: 3000 })
	}).toPass({ timeout: 20_000 })
	await option.click()
}

/**
 * The stored `reference` of the test record.
 *
 * @return The value.
 */
async function storedReference(): Promise<unknown> {
	const response = await api.get(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
	expect(response.status()).toBe(200)
	return (await response.json()).reference
}

test.describe.configure({ mode: 'serial' })

test.describe('a reader cannot edit a cell in place', () => {
	test.use({ viewport: { width: 1600, height: 1100 } })
	test.setTimeout(120_000)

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
		const group = await api.post('/ocs/v2.php/cloud/groups?format=json', { form: { groupid: GROUP } })
		expect(group.ok(), await group.text()).toBe(true)
		const user = await api.post('/ocs/v2.php/cloud/users?format=json', {
			form: { userid: READER, password: READER_PASS, 'groups[]': GROUP },
		})
		expect(user.ok(), await user.text()).toBe(true)

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: TITLE,
				slug: `lezerslijst-${RUN}`,
				properties: {
					title: { type: 'string', title: 'title' },
					reference: { type: 'string', title: 'reference' },
				},
				authorization: {
					read: [GROUP, 'admin'],
					create: ['admin'],
					update: ['admin'],
					delete: ['admin'],
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: { title: TITLE, slug: `lezerslijst-${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const record = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Dossier ${RUN}`, reference: 'REF-1' },
		})
		expect(record.status(), await record.text()).toBe(201)
		const body = await record.json()
		objectId = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (objectId) await api.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.delete(`/ocs/v2.php/cloud/users/${READER}?format=json`)
		await api.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`)
		await api.dispose()
	})

	test('a double click on a cell opens the record and shows no inline editor', async ({ browser }) => {
		// The config sends the administrator's Basic auth and storage state to every
		// context; this one carries the reader's own.
		const context = await browser.newContext({
			baseURL: BASE,
			viewport: { width: 1600, height: 1100 },
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${READER}:${READER_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})
		await context.addInitScript(() => {
			window.localStorage.setItem('cn-walkthrough-seen:openregister', '999.0.0')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(`cn-setup-wizard-dismissed:openregister:${v}`, '1')
			}
		})
		const page = await context.newPage()
		// Who the page is signed in as, so a wrong identity fails here and not as a missing row.
		const me = await page.request.get('/ocs/v2.php/cloud/user?format=json')
		expect((await me.json()).ocs.data.id).toBe(READER)
		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, TITLE)
		await clearDialogs(page)
		await pick(page, 1, TITLE)
		await clearDialogs(page)

		const row = page.getByRole('row').filter({ hasText: `Dossier ${RUN}` }).first()
		await expect(row, 'the reader sees the record').toBeVisible({ timeout: 20_000 })
		const cell = row.getByText('REF-1', { exact: true }).first()
		await expect(cell).toBeVisible()
		await expect(row.getByRole('button', { name: 'Edit reference' }), 'the cell is not offered as an editor').toHaveCount(0)

		await cell.dblclick()

		await expect(page.getByRole('dialog').last(), 'the record modal opens as before').toContainText(`Dossier ${RUN}`, { timeout: 15_000 })
		await expect(page.getByRole('textbox', { name: 'Edit reference' }), 'no inline editor appears').toHaveCount(0)
		expect(await storedReference(), 'the stored value is untouched').toBe('REF-1')
		await context.close()
	})
})
