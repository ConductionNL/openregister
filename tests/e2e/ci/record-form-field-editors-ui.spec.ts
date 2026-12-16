import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EACH DECLARED FIELD GETS ITS OWN EDITOR, IN THE RECORD FORM AND IN THE LIST.
 *
 * objects-crud REQ-RFCE-001, REQ-RFCE-002 and "The record form gives a date a
 * date picker and a yes or no field a switch, and checks an email or web
 * address on save". A schema declares `ingangsdatum` (string, format date),
 * `spoed` (boolean), `status` (enum open/closed), `email` (format email) and
 * `reference` (text). On /tables:
 *
 * - in the edit dialog of a record, `ingangsdatum` is a date input, `spoed` a
 *   switch and `status` a select offering exactly open and closed; choosing
 *   closed and saving stores closed;
 * - saving `email` as `jan-at-example` is refused with a message that names
 *   `email`, and the stored record keeps its address;
 * - a double click on the `reference` cell of the records list opens an
 *   in-place editor; typing a value and Enter stores it, and the cell shows it.
 *
 * HERMETIC: it creates its register, schema and record and removes them.
 *
 * @e2e objects-crud::a-date-gets-a-date-picker
 * @e2e objects-crud::a-yes-or-no-field-gets-a-switch
 * @e2e objects-crud::an-enum-field-is-a-choice-list
 * @e2e objects-crud::a-wrong-email-address-is-refused
 * @e2e objects-crud::a-record-editor-fixes-a-value-in-the-list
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
const TITLE = `Veldeditors ${RUN}`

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
 * Open /tables on the test register and schema.
 *
 * @param page The page.
 */
async function openList(page: Page): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, TITLE)
	await clearDialogs(page)
	await pick(page, 1, TITLE)
	await clearDialogs(page)
}

/**
 * Open the edit dialog of the test record from the records list.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openRecord(page: Page): Promise<Locator> {
	await openList(page)
	const row = page
		.getByRole('row')
		.filter({ hasText: `Dossier ${RUN}` })
		.first()
	await expect(row).toBeVisible({ timeout: 20_000 })
	// A click on an editable cell stays in the cell (REQ-RFCE-002), so the
	// record opens from the row's actions.
	await row.getByRole('button', { name: 'Actions' }).click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog').last()
	await expect(dialog).toContainText(`Dossier ${RUN} (${TITLE})`)
	return dialog
}

/**
 * The test record as stored.
 *
 * @return The record.
 */
async function stored(): Promise<Record<string, unknown>> {
	const response = await api.get(
		`${API}/objects/${registerId}/${schemaId}/${objectId}`,
	)
	expect(response.status()).toBe(200)
	return response.json()
}

test.describe.configure({ mode: 'serial' })

test.describe('each declared field gets its own editor', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1100 },
	})
	test.setTimeout(90_000)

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
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: TITLE,
				slug: `veldeditors-${RUN}`,
				properties: {
					title: { type: 'string', title: 'title' },
					ingangsdatum: {
						type: 'string',
						format: 'date',
						title: 'ingangsdatum',
					},
					spoed: { type: 'boolean', title: 'spoed' },
					status: {
						type: 'string',
						enum: ['open', 'closed'],
						title: 'status',
					},
					email: { type: 'string', format: 'email', title: 'email' },
					reference: { type: 'string', title: 'reference' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: TITLE,
				slug: `veldeditors-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const record = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: {
				title: `Dossier ${RUN}`,
				ingangsdatum: '2026-12-01',
				spoed: false,
				status: 'open',
				email: 'jan@example.nl',
				reference: 'REF-1',
			},
		})
		expect(record.status(), await record.text()).toBe(201)
		const body = await record.json()
		objectId = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (objectId)
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('a date gets a date picker and a yes or no field a switch', async ({
		page,
	}) => {
		const dialog = await openRecord(page)
		await dialog.getByText('ingangsdatum', { exact: true }).first().click()
		const date = dialog.locator(
			'.value-input-container .native-datetime-picker input[type="date"]',
		)
		await expect(date, 'the date property is a date input').toBeVisible()
		await expect(date).toHaveValue('2026-12-01')

		await dialog.getByText('spoed', { exact: true }).first().click()
		const toggle = dialog
			.locator(
				'.value-input-container .checkbox-radio-switch-switch, .value-input-container [role="switch"]',
			)
			.first()
		await expect(toggle, 'the yes or no property is a switch').toBeVisible()
		await expect(
			dialog.locator('.value-input-container input[type="text"]'),
			'and no text field',
		).toHaveCount(0)
	})

	test('an enum field is a choice list of the declared values, and saving stores the choice', async ({
		page,
	}) => {
		const dialog = await openRecord(page)
		await dialog.getByText('status', { exact: true }).first().click()
		const select = dialog.locator('.value-input-container').getByRole('combobox')
		await expect(select, 'the enum property is a select').toBeVisible()
		await select.click()
		const options = page.getByRole('option')
		await expect(options).toHaveText(['open', 'closed'])
		await page.getByRole('option', { name: 'closed', exact: true }).click()
		await dialog.getByRole('button', { name: /^Save/ }).first().click()
		await expect(async () => {
			expect((await stored()).status, 'the chosen value is saved').toBe(
				'closed',
			)
		}).toPass({ timeout: 15_000 })
	})

	test('a wrong email address is refused with a message that names the field', async ({
		page,
	}) => {
		const dialog = await openRecord(page)
		await dialog.getByText('email', { exact: true }).first().click()
		const input = dialog.getByRole('textbox', { name: 'email' })
		await expect(input, 'an email property is edited as text').toBeVisible()
		// The editor mounts with the stored value; type once it has settled.
		await expect(async () => {
			if ((await input.inputValue()) !== 'jan-at-example') {
				await input.fill('jan-at-example')
			}
			await page.waitForTimeout(300)
			await expect(input).toHaveValue('jan-at-example', { timeout: 100 })
		}).toPass({ timeout: 10_000 })
		await dialog.getByRole('button', { name: /^Save/ }).first().click()
		await expect(
			dialog
				.getByText(/email/i)
				.and(dialog.getByText(/format|valid|address/i))
				.first(),
			'the refusal names email',
		).toBeVisible({ timeout: 15_000 })
		expect((await stored()).email, 'the stored address is unchanged').toBe(
			'jan@example.nl',
		)
	})

	test('a record editor fixes a value in the list by double clicking the cell', async ({
		page,
	}) => {
		await openList(page)
		const row = page
			.getByRole('row')
			.filter({ hasText: `Dossier ${RUN}` })
			.first()
		await expect(row).toBeVisible({ timeout: 20_000 })
		const cell = row
			.locator('.editable-cell')
			.filter({ hasText: 'REF-1' })
			.first()
		await expect(cell, 'the reference cell is editable in place').toBeVisible()
		await cell.dblclick()
		const editor = row.getByRole('textbox')
		await expect(
			editor,
			'an in-place editor opens, not the record',
		).toBeVisible()
		await editor.fill(`REF-${RUN}`)
		await editor.press('Enter')
		await expect(
			row
				.locator('.editable-cell')
				.filter({ hasText: `REF-${RUN}` })
				.first(),
		).toBeVisible()
		await expect(async () => {
			expect((await stored()).reference, 'the new value is saved').toBe(
				`REF-${RUN}`,
			)
		}).toPass({ timeout: 15_000 })
	})
})
