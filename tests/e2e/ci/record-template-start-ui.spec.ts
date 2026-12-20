import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A NEW RECORD STARTS FROM A TEMPLATE (record-templates).
 *
 * The template "Melding wateroverlast" holds a category, a priority and an
 * omschrijving for the schema `melding`. A caseworker opens the create dialog
 * from the Tables page, chooses the template under "Start from a template",
 * sees its values in the form, adds an address and saves: the stored melding
 * carries the template's values and the address.
 *
 * @e2e record-templates::a-caseworker-starts-a-melding-from-a-template
 *
 * HERMETIC. It creates its own schema, register and template and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = Date.now().toString(36)
const TEMPLATE = `Melding wateroverlast ${RUN}`
const VALUES = {
	categorie: 'Wateroverlast',
	prioriteit: 'hoog',
	omschrijving: `Water in de kelder na hevige regen ${RUN}`,
}
const ADDRESS = `Dorpsstraat 1 ${RUN}`

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })

test.describe('starting a record from a template', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let templateId = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `melding ${RUN}`,
				properties: {
					categorie: { type: 'string', title: 'Categorie' },
					prioriteit: {
						type: 'string',
						title: 'Prioriteit',
						enum: ['laag', 'hoog'],
					},
					omschrijving: { type: 'string', title: 'Omschrijving' },
					adres: { type: 'string', title: 'Adres' },
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: { title: `meldingen ${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)

		const template = await admin.post(`${API}/record-templates`, {
			data: {
				name: TEMPLATE,
				register: Number(registerId),
				schema: Number(schemaId),
				values: VALUES,
				isPublic: false,
			},
		})
		expect(template.ok(), await template.text()).toBeTruthy()
		const body = await template.json()
		templateId = String(body.uuid ?? body.id)
	})

	test.afterAll(async () => {
		const objects = await admin.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=50`,
		)
		if (objects.ok()) {
			for (const row of (await objects.json()).results ?? []) {
				const id = row['@self']?.id ?? row.id
				await admin
					.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
					.catch(() => undefined)
			}
		}
		if (templateId) {
			await admin
				.delete(`${API}/record-templates/${templateId}`)
				.catch(() => undefined)
		}
		await admin.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		await admin.dispose()
	})

	test('choosing the template fills the form, and saving stores its values', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		await page.goto('/index.php/apps/openregister/tables', {
			waitUntil: 'domcontentloaded',
		})
		for (const [id, title] of [
			['registerSelect', `meldingen ${RUN}`],
			['schemaSelect', `melding ${RUN}`],
		]) {
			const select = page
				.locator(`#${id}`)
				.locator('xpath=ancestor-or-self::*[contains(@class,"v-select")][1]')
				.getByRole('combobox')
				.first()
			await expect(select).toBeEnabled({ timeout: 30_000 })
			await select.click()
			await select.fill(title)
			await expect(
				page.locator('.vs__dropdown-option', { hasText: title }).first(),
			).toBeVisible({ timeout: 15_000 })
			await select.press('Enter')
			await select.press('Escape')
		}

		await page.getByTestId('cn-cta-primary').click()
		const dialog = page.getByRole('dialog').last()
		const picker = dialog.locator('.record-template-picker')
		await expect(picker, 'the create dialog offers no template').toBeVisible({
			timeout: 30_000,
		})
		const choose = picker.getByRole('combobox')
		await choose.click()
		await page
			.locator('.vs__dropdown-option', { hasText: TEMPLATE })
			.first()
			.click()

		// The form shows the template's values.
		for (const [label, value] of [
			['Categorie', VALUES.categorie],
			['Prioriteit', VALUES.prioriteit],
			['Omschrijving', VALUES.omschrijving],
		]) {
			await expect(
				dialog.locator('tr', { hasText: label }),
				`the form does not show the template's ${label}`,
			).toContainText(value)
		}

		// The caseworker adds an address and saves.
		const addressRow = dialog.locator('tr', { hasText: 'Adres' })
		await addressRow.click()
		const addressInput = addressRow.locator('input, textarea').first()
		await expect(addressInput).toBeVisible({ timeout: 10_000 })
		await addressInput.fill(ADDRESS)
		await addressInput.press('Tab')

		const created = page.waitForResponse(
			(response) =>
				response.request().method() === 'POST'
				&& new URL(response.url()).pathname.endsWith(
					`/objects/${registerId}/${schemaId}`,
				),
			{ timeout: 30_000 },
		)
		await dialog.getByRole('button', { name: 'Create' }).click()
		const response = await created
		expect(
			response.status(),
			`the melding was not saved: ${(await response.text()).slice(0, 300)}`,
		).toBeLessThan(300)
		const body = await response.json()
		const id = body['@self']?.id ?? body.id
		const stored = await (
			await admin.get(`${API}/objects/${registerId}/${schemaId}/${id}`)
		).json()
		expect(
			stored,
			'the melding is stored with the template values',
		).toMatchObject({
			...VALUES,
			adres: ADDRESS,
		})
	})
})
