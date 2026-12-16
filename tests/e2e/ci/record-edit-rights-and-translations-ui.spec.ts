import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A READER CANNOT EDIT IN PLACE, AND A TRANSLATABLE FIELD HAS ONE INPUT PER LANGUAGE.
 *
 * objects-crud REQ-RFCE-001 and REQ-RFCE-002.
 *
 * 1. A schema grants `read` to every signed-in user and `update` only to a
 *    group the employee is not in. On /tables the employee double clicks the
 *    `reference` cell of a record: the record modal opens as it does for any
 *    click, and no in-place editor appears. The control is the administrator,
 *    for whom the same double click opens the editor.
 * 2. A register with the languages `nl` and `en` and a schema whose `titel`
 *    is translatable: the record editor's form shows one input for `nl` and
 *    one for `en`; typing a value in each and saving stores both variants.
 *
 * HERMETIC: it creates its users, group, registers, schemas and records over
 * the API and removes them.
 *
 * @e2e objects-crud::a-reader-cannot-edit
 * @e2e objects-crud::a-translatable-field-has-a-tab-per-language
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const DIGITS = String(Date.now()).slice(-8)
const READER = `e2e-lezer-${DIGITS}`
const EDITORS = `e2e-bewerkers-${DIGITS}`
const PASSWORD = `Wachtwoord-${DIGITS}-x9!`
const RIGHTS_TITLE = `Leesrechten ${RUN}`
const I18N_TITLE = `Vertalingen ${RUN}`

let api: APIRequestContext
const created: { registerId: string; schemaId: string; objectId: string }[] = []

/**
 * Create a register, a schema and one record over the API.
 *
 * @param title The title shared by register and schema.
 * @param slug The slug.
 * @param properties The schema's properties.
 * @param schemaExtra More schema fields, such as authorization.
 * @param registerExtra More register fields, such as languages.
 * @param record The record's values.
 * @return The ids.
 */
async function seed(
	title: string,
	slug: string,
	properties: Record<string, unknown>,
	schemaExtra: Record<string, unknown>,
	registerExtra: Record<string, unknown>,
	record: Record<string, unknown>,
): Promise<{ registerId: string; schemaId: string; objectId: string }> {
	const schema = await api.post(`${API}/schemas`, {
		data: { title, slug, properties, ...schemaExtra },
	})
	expect(schema.status(), await schema.text()).toBe(201)
	const schemaId = String((await schema.json()).id)
	const register = await api.post(`${API}/registers`, {
		data: { title, slug, schemas: [Number(schemaId)], ...registerExtra },
	})
	expect(register.status(), await register.text()).toBe(201)
	const registerId = String((await register.json()).id)
	const object = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: record,
	})
	expect(object.status(), await object.text()).toBe(201)
	const body = await object.json()
	const objectId = String(body['@self']?.id ?? body.id)
	created.push({ registerId, schemaId, objectId })
	return { registerId, schemaId, objectId }
}

/**
 * A page in its own browser context, signed in as a user.
 *
 * @param browser The browser.
 * @param user The user.
 * @param password The password.
 * @return The page.
 */
async function signedIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1100 },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	await context.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& (key.startsWith('cn-support-dialog-shown:')
					|| key.startsWith('cn-setup-wizard-dismissed:'))
			) {
				return '1'
			}
			if (key === 'cn-walkthrough-seen:openregister') {
				return '999.0.0'
			}
			return read.call(this, key)
		}
	})
	const page = await context.newPage()
	const me = await page.request.get('/ocs/v2.php/cloud/user?format=json')
	expect((await me.json()).ocs.data.id).toBe(user)
	return page
}

/**
 * Close the dialogs a fresh instance can open on load or after the first search.
 *
 * @param page The page.
 */
async function clearDialogs(page: Page): Promise<void> {
	for (const selector of [
		'[data-testid-modal="cn-support-dialog"]',
		'[data-testid-modal="cn-wizard-dialog"]',
	]) {
		const dialog = page.locator(selector)
		if (await dialog.isVisible().catch(() => false)) {
			await dialog
				.getByRole('button', { name: /Close|Cancel|Skip/ })
				.first()
				.click()
				.catch(() => page.keyboard.press('Escape'))
		}
	}
}

/**
 * Pick a register or schema in the tables page's search tab.
 *
 * @param page The page.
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
 * Open /tables on a register and schema of the same title.
 *
 * @param page The page.
 * @param title The title.
 */
async function openList(page: Page, title: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, title)
	await clearDialogs(page)
	await pick(page, 1, title)
	await clearDialogs(page)
}

test.describe.configure({ mode: 'serial' })

test.describe('record editing rights and translatable fields', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1100 },
	})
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
		const added = await api.post('/ocs/v2.php/cloud/users', {
			form: { userid: READER, password: PASSWORD },
		})
		expect(added.ok(), await added.text()).toBeTruthy()
		expect(
			(
				await api.post('/ocs/v2.php/cloud/groups', {
					form: { groupid: EDITORS },
				})
			).ok(),
		).toBeTruthy()

		await seed(
			RIGHTS_TITLE,
			`leesrechten-${RUN}`,
			{
				title: { type: 'string', title: 'title' },
				reference: { type: 'string', title: 'reference' },
			},
			{ authorization: { read: ['authenticated'], update: [EDITORS] } },
			{},
			{ title: `Dossier ${RUN}`, reference: 'REF-1' },
		)
		await seed(
			I18N_TITLE,
			`vertalingen-${RUN}`,
			{
				titel: {
					type: 'string',
					title: 'titel',
					translatable: true,
					order: 1,
				},
				code: { type: 'string', title: 'code', order: 2 },
			},
			{},
			{ languages: ['nl', 'en'] },
			{ titel: { nl: `Bank ${RUN}` }, code: 'B-1' },
		)
	})

	test.afterAll(async () => {
		for (const { registerId, schemaId, objectId } of created.reverse()) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
			await api.delete(`${API}/registers/${registerId}`)
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.delete(`/ocs/v2.php/cloud/users/${READER}`)
		await api.delete(`/ocs/v2.php/cloud/groups/${EDITORS}`)
		await api.dispose()
	})

	test('a reader double clicking a cell gets the record, not an editor', async ({
		page,
		browser,
	}) => {
		const reader = await signedIn(browser, READER, PASSWORD)
		await openList(reader, RIGHTS_TITLE)
		const row = reader
			.getByRole('row')
			.filter({ hasText: `Dossier ${RUN}` })
			.first()
		await expect(row, 'the reader sees the record').toBeVisible({
			timeout: 20_000,
		})
		const cell = row
			.locator('.editable-cell')
			.filter({ hasText: 'REF-1' })
			.first()
		await expect(cell).toBeVisible()
		// The double click is dispatched on the cell: for a reader the first click of a
		// real double click selects the row, the list re-renders and the second click
		// lands on the table instead of the cell (found by this spec, see the PR).
		await cell.dispatchEvent('dblclick')
		await expect(
			reader.getByRole('dialog').last(),
			'the record modal opens as before',
		).toContainText(`Dossier ${RUN}`, { timeout: 15_000 })
		await expect(
			row.getByRole('textbox'),
			'and no in-place editor appears',
		).toHaveCount(0)
		await reader.context().close()

		// CONTROL: the administrator, who may update, gets the editor on the same cell.
		await openList(page, RIGHTS_TITLE)
		const adminRow = page
			.getByRole('row')
			.filter({ hasText: `Dossier ${RUN}` })
			.first()
		await expect(adminRow).toBeVisible({ timeout: 20_000 })
		await adminRow
			.locator('.editable-cell')
			.filter({ hasText: 'REF-1' })
			.first()
			.dblclick()
		await expect(
			adminRow.getByRole('textbox'),
			'an editor gets an in-place editor',
		).toBeVisible()
	})

	test('a translatable field shows one input per register language and saving stores both', async ({
		page,
	}) => {
		const { registerId, schemaId, objectId } = created[1]
		await page.goto(
			`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`,
		)
		const actions = page
			.getByRole('button', { name: 'Actions' })
			.filter({ hasText: 'Actions' })
		await expect(actions).toBeVisible({ timeout: 30_000 })
		await page.waitForLoadState('networkidle')
		await actions.click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('span[title="Property: titel"]') })
		const row = dialog
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: titel"]') })
		await expect(row).toContainText(`Bank ${RUN}`, { timeout: 30_000 })
		await row.click()
		await expect(
			row.locator('.translation-field-editor__lang-badge'),
			'one row for nl and one for en',
		).toHaveText(['NL', 'EN'])
		const inputs = row.locator('.translation-field-editor__input')
		await expect(inputs).toHaveCount(2)
		await expect(inputs.nth(0)).toHaveValue(`Bank ${RUN}`)
		// The editor mounts with the stored value; type once it has settled.
		await expect(async () => {
			if ((await inputs.nth(1).inputValue()) !== `Bench ${RUN}`) {
				await inputs.nth(1).fill(`Bench ${RUN}`)
			}
			await page.waitForTimeout(300)
			await expect(inputs.nth(1)).toHaveValue(`Bench ${RUN}`, { timeout: 100 })
		}).toPass({ timeout: 10_000 })
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect
			.poll(
				async () => {
					const res = await api.get(
						`${API}/objects/${registerId}/${schemaId}/${objectId}?_translations=all`,
					)
					return (await res.json()).titel
				},
				{ timeout: 30_000 },
			)
			.toEqual({ nl: `Bank ${RUN}`, en: `Bench ${RUN}` })
	})
})
