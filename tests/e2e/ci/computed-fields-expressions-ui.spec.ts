/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * COMPUTED VALUES ON THE TABLES PAGE, beyond one source field
 * (openspec/specs/computed-fields, requirement "Computed Fields in the UI").
 *
 * An invoice schema materialises `subtotaal = aantal * prijs_per_stuk` and
 * `totaal = subtotaal - korting`; a person schema materialises
 * `volledigeNaam = voornaam + " " + achternaam`. The tables page lists the
 * computed values, and the edit dialog changes a source field and saves: the
 * stored value and the row follow.
 *
 * @e2e computed-fields::reference-multiple-fields-in-one-expression
 * @e2e computed-fields::computed-field-references-another-computed-field
 * @e2e computed-fields::recompute-value-on-object-update
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own registers, schemas and
 * records, and afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const FACTUREN = `Facturen ${RUN}`
const PERSONEN = `Personen ${RUN}`

interface Fixture {
	registerId: string
	schemaId: string
	uuid: string
}

let api: APIRequestContext
const invoice: Fixture = { registerId: '', schemaId: '', uuid: '' }
const person: Fixture = { registerId: '', schemaId: '', uuid: '' }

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
	// The option list fills asynchronously on a cold instance: retype until it shows.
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
 * Open the tables page on one register and schema.
 *
 * @param page  The page.
 * @param title The title the register and the schema share.
 */
async function openTable(page: Page, title: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	await clearDialogs(page)
	await pick(page, 0, title)
	await clearDialogs(page)
	await pick(page, 1, title)
	await clearDialogs(page)
}

/**
 * Make a register and a schema that share a title, with the calculations given.
 *
 * @param title        The title, also the slug's base.
 * @param properties   The schema's properties.
 * @param calculations The schema's materialised calculations.
 * @param into         Where the ids are kept.
 */
async function seed(
	title: string,
	properties: Record<string, unknown>,
	calculations: Record<string, unknown>,
	into: Fixture,
): Promise<void> {
	const slug = title.toLowerCase().replace(/\s+/g, '-')
	const schema = await api.post(`${API}/schemas`, {
		data: {
			title,
			slug,
			properties,
			configuration: { 'x-openregister-calculations': calculations },
		},
	})
	expect(schema.status(), await schema.text()).toBe(201)
	into.schemaId = String((await schema.json()).id)
	const register = await api.post(`${API}/registers`, {
		data: { title, slug, schemas: [Number(into.schemaId)] },
	})
	expect(register.status(), await register.text()).toBe(201)
	into.registerId = String((await register.json()).id)
}

/**
 * Create the one record of a fixture.
 *
 * @param fixture The fixture.
 * @param data    The record's values.
 */
async function create(
	fixture: Fixture,
	data: Record<string, unknown>,
): Promise<void> {
	const created = await api.post(
		`${API}/objects/${fixture.registerId}/${fixture.schemaId}`,
		{ data },
	)
	expect(created.status(), await created.text()).toBe(201)
	const body = await created.json()
	fixture.uuid = String(body['@self']?.id ?? body.id)
}

/**
 * A fixture record as stored.
 *
 * @param fixture The fixture.
 *
 * @return The record.
 */
async function stored(fixture: Fixture): Promise<Record<string, any>> {
	const response = await api.get(
		`${API}/objects/${fixture.registerId}/${fixture.schemaId}/${fixture.uuid}`,
	)
	return response.json()
}

/**
 * Remove what a fixture made.
 *
 * @param fixture The fixture.
 */
async function remove(fixture: Fixture): Promise<void> {
	if (fixture.uuid) {
		await api.delete(
			`${API}/objects/${fixture.registerId}/${fixture.schemaId}/${fixture.uuid}`,
		)
	}
	if (fixture.registerId) {
		await api.delete(`${API}/registers/${fixture.registerId}`)
	}
	if (fixture.schemaId) {
		await api.delete(`${API}/schemas/${fixture.schemaId}`)
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('computed values built from several fields, in the tables page', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		await seed(
			FACTUREN,
			{
				aantal: { type: 'integer' },
				prijs_per_stuk: { type: 'number' },
				korting: { type: 'number' },
				subtotaal: { type: 'number' },
				totaal: { type: 'number' },
			},
			{
				subtotaal: {
					type: 'number',
					materialise: true,
					expression: {
						'*': [{ prop: 'aantal' }, { prop: 'prijs_per_stuk' }],
					},
				},
				totaal: {
					type: 'number',
					materialise: true,
					expression: {
						'-': [{ prop: 'subtotaal' }, { prop: 'korting' }],
					},
				},
			},
			invoice,
		)
		await create(invoice, { aantal: 5, prijs_per_stuk: 100, korting: 50 })

		await seed(
			PERSONEN,
			{
				voornaam: { type: 'string' },
				achternaam: { type: 'string' },
				volledigeNaam: { type: 'string' },
			},
			{
				volledigeNaam: {
					type: 'string',
					materialise: true,
					expression: {
						concat: [
							{ prop: 'voornaam' },
							{ lit: ' ' },
							{ prop: 'achternaam' },
						],
					},
				},
			},
			person,
		)
		await create(person, { voornaam: 'Jan', achternaam: 'de Vries' })
	})

	test.afterAll(async () => {
		await remove(invoice)
		await remove(person)
		await api.dispose()
	})

	test('a total built from three fields, through a subtotal that is itself computed, shows in the table', async ({
		page,
	}) => {
		const record = await stored(invoice)
		expect(Number(record.subtotaal), 'the subtotal is aantal times price').toBe(
			500,
		)
		expect(
			Number(record.totaal),
			'the total is the subtotal less the discount',
		).toBe(450)

		await openTable(page, FACTUREN)
		const row = page.locator('table tbody tr').first()
		await expect(row).toContainText('500')
		await expect(row).toContainText('450')
	})

	test('changing a source field in the edit dialog recomputes the value the table shows', async ({
		page,
	}) => {
		expect((await stored(person)).volledigeNaam).toBe('Jan de Vries')

		await openTable(page, PERSONEN)
		const row = page.locator('table tbody tr').first()
		await expect(row).toContainText('Jan de Vries')

		await row.locator('button').last().click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const dialog = page.getByRole('dialog').last()
		const field = dialog
			.getByRole('textbox', { name: 'achternaam' })
			.or(
				dialog
					.locator('input[type=text]')
					.filter({ hasNot: page.locator('[disabled]') })
					.nth(1),
			)
			.first()
		// A busy single-file database answers "Please try again": a person presses Save again.
		await expect(async () => {
			if (!(await field.isVisible())) {
				await dialog.getByText('de Vries', { exact: true }).click()
			}
			await field.fill('van Dijk')
			await dialog.getByRole('button', { name: 'Save' }).click()
			expect(
				(await stored(person)).volledigeNaam,
				'the stored name follows the new last name',
			).toBe('Jan van Dijk')
		}).toPass({ timeout: 30_000, intervals: [1500] })
		await clearDialogs(page)
		await expect(page.locator('table tbody tr').first()).toContainText(
			'Jan van Dijk',
		)
		await expect(page.locator('table tbody tr').first()).not.toContainText(
			'de Vries',
		)
	})
})
