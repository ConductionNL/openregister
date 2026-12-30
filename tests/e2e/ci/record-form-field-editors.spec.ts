import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE RECORD FORM'S FIELD EDITORS (openspec/specs/objects-crud/spec.md, "The record
 * form gives a date a date picker and a yes or no field a switch, and checks an
 * email or web address on save"), driven in the record's edit dialog.
 *
 * @e2e objects-crud::a-date-gets-a-date-picker
 * @e2e objects-crud::a-yes-or-no-field-gets-a-switch
 * @e2e objects-crud::a-wrong-email-address-is-refused
 *
 * Hermetic: its own schema, register and record, removed at the end.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Aanvraag ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let uuid = ''

/** The stored record, as the API reads it. */
async function stored(): Promise<Record<string, any>> {
	const res = await api.get(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
	expect(res.ok(), await res.text()).toBeTruthy()
	return res.json()
}

/** Open the record's page and its edit dialog. */
async function openEditDialog(page: Page): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${uuid}`,
	)
	await page.getByRole('button', { name: 'Actions' }).last().click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog', { name: new RegExp(TITLE) })
	await expect(dialog.getByRole('tab', { name: 'Properties' })).toBeVisible({
		timeout: 30_000,
	})
	// The record is loaded into the form before anything is edited.
	await expect(
		dialog
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: titel"]') }),
	).toContainText(TITLE)
	await page.waitForLoadState('domcontentloaded')
	return dialog
}

/** Click a property's row so its editor opens, and return the value cell. */
async function editRow(dialog: Locator, property: string): Promise<Locator> {
	const row = dialog.locator('tr').filter({
		has: dialog.page().locator(`span[title="Property: ${property}"]`),
	})
	await row.click()
	return row.locator('.value-cell')
}

test.describe.configure({ mode: 'serial' })

test.describe('the record form gives each field the editor its type asks for', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Aanvragen ${RUN}`,
				slug: `aanvragen-${RUN}`,
				properties: {
					titel: { type: 'string' },
					ingangsdatum: { type: 'string', format: 'date' },
					spoed: { type: 'boolean' },
					email: { type: 'string', format: 'email' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Aanvraagregister ${RUN}`,
				slug: `aanvraagregister-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: {
				titel: TITLE,
				ingangsdatum: '2026-12-01',
				spoed: false,
				email: 'jan@example.com',
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		uuid = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (uuid !== '')
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		if (registerId !== '') await api.delete(`${API}/registers/${registerId}`)
		if (schemaId !== '') await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('a date is edited with a date picker and the picked date is saved', async ({
		page,
	}) => {
		const dialog = await openEditDialog(page)
		const cell = await editRow(dialog, 'ingangsdatum')
		const picker = cell.locator('input[type="date"]')
		await expect(picker).toHaveValue('2026-12-01')
		await picker.fill('2026-12-15')

		const saved = page.waitForResponse(
			(res) => res.request().method() === 'PUT' && res.url().includes(uuid),
		)
		await dialog.getByRole('button', { name: 'Save' }).click()
		expect((await saved).ok()).toBeTruthy()
		expect((await stored()).ingangsdatum).toBe('2026-12-15')
	})

	test('a yes or no field is edited with a switch and the switched value is saved', async ({
		page,
	}) => {
		const dialog = await openEditDialog(page)
		const cell = await editRow(dialog, 'spoed')
		const toggle = cell.getByRole('switch')
		await expect(toggle).not.toBeChecked()
		await cell.locator('.checkbox-radio-switch__content').click()
		await expect(toggle).toBeChecked()

		const saved = page.waitForResponse(
			(res) => res.request().method() === 'PUT' && res.url().includes(uuid),
		)
		await dialog.getByRole('button', { name: 'Save' }).click()
		expect((await saved).ok()).toBeTruthy()
		expect((await stored()).spoed).toBe(true)
		// Read back in the form, a yes is shown as a yes, not as a date.
		await editRow(dialog, 'titel')
		const value = dialog
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: spoed"]') })
			.locator('.value-cell')
		await expect(value).toHaveText('true')
	})

	test('saving a wrong email address is refused with a message naming the field', async ({
		page,
	}) => {
		const dialog = await openEditDialog(page)
		const cell = await editRow(dialog, 'email')
		const input = cell.locator('input[type="email"]')
		await expect(input).toHaveValue('jan@example.com')
		await input.fill('jan-at-example')

		const refused = page.waitForResponse(
			(res) => res.request().method() === 'PUT' && res.url().includes(uuid),
		)
		await dialog.getByRole('button', { name: 'Save' }).click()
		expect((await refused).status()).toBeGreaterThanOrEqual(400)
		const message = dialog.getByTestId('view-object-save-error')
		await expect(message).toBeVisible()
		await expect(message).toContainText('email')
		await expect(dialog).toBeVisible()
		expect((await stored()).email, 'nothing was stored').toBe('jan@example.com')
	})
})
