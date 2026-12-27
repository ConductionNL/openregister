import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The record page's Translate action, and how a translatable schema shows up
 * in the record form (openspec/specs/register-i18n/spec.md).
 *
 * 1. An administrator opens a two-language record, chooses Translate, picks
 *    nl to en and confirms: the dialog reports the two translatable fields,
 *    and after closing it the record holds an `en` value for both. With AI
 *    translation off the identity provider answers, so the English text is
 *    the Dutch text; what is asserted is that both fields gained an `en`
 *    slot and the non-translatable `code` did not.
 * 2. A register with only `nl` offers no Translate entry in the same menu.
 * 3. A property without the flag (`code`) is one plain input in the record
 *    form, not a set of language rows, and is stored as one value.
 * 4. Properties added through the schema's property form with Translatable on
 *    (naam, omschrijving) are stored translatable; one added with it off
 *    (categorie) and a number (prijs) are not, and the record form shows
 *    language rows for the first two only.
 *
 * Hermetic: its own schemas, registers and records, removed at the end.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const schemas: string[] = []
const registers: string[] = []
const records: Array<{ registerId: string; schemaId: string; uuid: string }> = []

/**
 * A schema with these properties.
 *
 * @param slug A slug part for this schema.
 * @param properties The property definitions.
 */
async function makeSchema(
	slug: string,
	properties: Record<string, unknown>,
): Promise<string> {
	const res = await api.post(`${API}/schemas`, {
		data: {
			title: `Producten ${slug} ${RUN}`,
			slug: `producten-${slug}-${RUN}`,
			properties,
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	const id = String((await res.json()).id)
	schemas.push(id)
	return id
}

/**
 * A register with these languages holding the schema.
 *
 * @param slug A slug part for this register.
 * @param languages The register's ordered language tags.
 * @param schemaId The schema it holds.
 */
async function makeRegister(
	slug: string,
	languages: string[],
	schemaId: string,
): Promise<string> {
	const res = await api.post(`${API}/registers`, {
		data: {
			title: `Productregister ${slug} ${RUN}`,
			slug: `productregister-${slug}-${RUN}`,
			languages,
			schemas: [Number(schemaId)],
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	const id = String((await res.json()).id)
	registers.push(id)
	return id
}

/**
 * A record in the register.
 *
 * @param registerId The register.
 * @param schemaId The schema.
 * @param data The record's values.
 */
async function makeRecord(
	registerId: string,
	schemaId: string,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await api.post(`${API}/objects/${registerId}/${schemaId}`, { data })
	expect(res.status(), await res.text()).toBe(201)
	const body = await res.json()
	const uuid = String(body['@self']?.id ?? body.id)
	records.push({ registerId, schemaId, uuid })
	return uuid
}

/**
 * The record as stored, every language included.
 *
 * @param registerId The register.
 * @param schemaId The schema.
 * @param uuid The record.
 */
async function stored(
	registerId: string,
	schemaId: string,
	uuid: string,
): Promise<Record<string, unknown>> {
	const res = await api.get(
		`${API}/objects/${registerId}/${schemaId}/${uuid}?_translations=all`,
	)
	expect(res.status(), await res.text()).toBe(200)
	return res.json()
}

/**
 * Open the record page and its own actions menu (the labelled one in the
 * page header, not the icon-only menus of the list beside it, which render
 * first).
 *
 * @param page The page.
 * @param path The record's path under /objects.
 */
async function openRecordActions(page: Page, path: string): Promise<void> {
	await page.goto(`/index.php/apps/openregister/objects/${path}`)
	const actions = page
		.getByRole('button', { name: 'Actions' })
		.filter({ hasText: 'Actions' })
	await expect(actions).toBeVisible({ timeout: 30_000 })
	await page.waitForLoadState('domcontentloaded')
	await actions.click()
	await expect(page.getByRole('menuitem', { name: 'Edit' })).toBeVisible()
}

/**
 * Open the record's edit dialog.
 *
 * @param page The page.
 * @param path The record's path under /objects.
 * @param title The record's titel, shown in the form.
 * @param titleProperty The property that holds it.
 */
async function openEditDialog(
	page: Page,
	path: string,
	title: string,
	titleProperty = 'titel',
): Promise<Locator> {
	await openRecordActions(page, path)
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator(`span[title="Property: ${titleProperty}"]`) })
	await expect(
		dialog.locator('tr').filter({
			has: page.locator(`span[title="Property: ${titleProperty}"]`),
		}),
	).toContainText(title, { timeout: 30_000 })
	await page.waitForLoadState('domcontentloaded')
	return dialog
}

/**
 * Click a property's row in the form and return the row.
 *
 * @param dialog The form.
 * @param property The property name.
 */
async function rowOf(dialog: Locator, property: string): Promise<Locator> {
	const row = dialog.locator('tr').filter({
		has: dialog.page().locator(`span[title="Property: ${property}"]`),
	})
	await row.click()
	return row
}

test.describe.configure({ mode: 'serial', timeout: 150_000 })

test.describe('register-i18n — the Translate action and translatable properties in the forms', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				...OCS,
			},
		})
	})

	test.afterAll(async () => {
		for (const r of records)
			await api.delete(
				`${API}/objects/${r.registerId}/${r.schemaId}/${r.uuid}`,
			)
		for (const id of registers) await api.delete(`${API}/registers/${id}`)
		for (const id of schemas) await api.delete(`${API}/schemas/${id}`)
		await api.dispose()
	})

	/**
	 * A product with only Dutch values for the translatable `naam` and
	 * `omschrijving`; Translate nl to en reports two translated fields, and
	 * the record then holds an `en` value for both, the `nl` text unchanged.
	 *
	 * @e2e register-i18n::an-administrator-translates-a-record
	 */
	test('an administrator translates a record from its page', async ({ page }) => {
		const schemaId = await makeSchema('vertaal', {
			naam: { type: 'string', translatable: true, order: 1 },
			omschrijving: { type: 'string', translatable: true, order: 2 },
			code: { type: 'string', order: 3 },
		})
		const registerId = await makeRegister('vertaal', ['nl', 'en'], schemaId)
		const uuid = await makeRecord(registerId, schemaId, {
			naam: { nl: `Paspoort ${RUN}` },
			omschrijving: { nl: 'Paspoort aanvragen' },
			code: 'P-1',
		})

		await openRecordActions(page, `${registerId}/${schemaId}/${uuid}`)
		await page.getByRole('menuitem', { name: 'Translate' }).click()
		const dialog = page.getByRole('dialog', { name: 'Translation' })
		await expect(dialog).toBeVisible()
		const translate = dialog.getByRole('button', {
			name: 'Translate',
			exact: true,
		})
		// Nothing can be sent before both languages are chosen.
		await expect(translate).toBeDisabled()

		await dialog.getByRole('combobox', { name: 'From language' }).click()
		await page.getByRole('option', { name: 'nl', exact: true }).click()
		await dialog.getByRole('combobox', { name: 'To language' }).click()
		await page.getByRole('option', { name: 'en', exact: true }).click()
		await expect(translate).toBeEnabled()
		await translate.click()

		await expect(dialog.locator('[data-test="result"]')).toContainText(
			'2 fields translated.',
			{ timeout: 60_000 },
		)
		await dialog
			.locator('.bulkTranslateActions')
			.getByRole('button', { name: 'Close' })
			.click()
		await expect(dialog).toBeHidden()

		await expect
			.poll(
				async () => {
					const body = await stored(registerId, schemaId, uuid)
					return {
						naam: body.naam,
						omschrijving: body.omschrijving,
						code: body.code,
					}
				},
				{ timeout: 30_000 },
			)
			.toEqual({
				naam: { nl: `Paspoort ${RUN}`, en: `Paspoort ${RUN}` },
				omschrijving: { nl: 'Paspoort aanvragen', en: 'Paspoort aanvragen' },
				code: 'P-1',
			})
	})

	/**
	 * The same kind of record in a register that only has `nl`: the record's
	 * actions menu has no Translate entry (its other actions are there).
	 *
	 * @e2e register-i18n::no-action-where-there-is-nothing-to-translate-into
	 */
	test('a one-language register offers no Translate action', async ({ page }) => {
		const schemaId = await makeSchema('eentalig', {
			naam: { type: 'string', translatable: true, order: 1 },
			omschrijving: { type: 'string', translatable: true, order: 2 },
		})
		const registerId = await makeRegister('eentalig', ['nl'], schemaId)
		const uuid = await makeRecord(registerId, schemaId, {
			naam: { nl: `Rijbewijs ${RUN}` },
			omschrijving: { nl: 'Rijbewijs verlengen' },
		})

		await openRecordActions(page, `${registerId}/${schemaId}/${uuid}`)
		await expect(
			page.getByRole('menuitem', { name: 'Export PDF' }),
		).toBeVisible()
		await expect(page.getByRole('menuitem', { name: 'Translate' })).toHaveCount(
			0,
		)
	})

	/**
	 * `code` has no translatable flag: in the record form it is one plain
	 * input beside the language rows of `omschrijving`; changed and saved it
	 * is stored as one string, not a language map.
	 *
	 * @e2e register-i18n::non-translatable-property-remains-unaffected
	 */
	test('a property without the flag stays one value in the form and in storage', async ({
		page,
	}) => {
		const schemaId = await makeSchema('code', {
			titel: { type: 'string', order: 1 },
			code: { type: 'string', order: 2 },
			omschrijving: { type: 'string', translatable: true, order: 3 },
		})
		const registerId = await makeRegister('code', ['nl', 'en'], schemaId)
		const title = `Bankje ${RUN}`
		const uuid = await makeRecord(registerId, schemaId, {
			titel: title,
			code: 'B-1',
			omschrijving: { nl: 'Een bank' },
		})
		const dialog = await openEditDialog(
			page,
			`${registerId}/${schemaId}/${uuid}`,
			title,
		)

		// CONTROL: the translatable field next to it does get language rows.
		const omschrijving = await rowOf(dialog, 'omschrijving')
		await expect(omschrijving.locator('.translation-field-editor')).toBeVisible()

		const codeRow = await rowOf(dialog, 'code')
		await expect(codeRow.locator('.translation-field-editor')).toHaveCount(0)
		const code = codeRow.locator('input:visible')
		await expect(code).toHaveCount(1)
		await code.fill('B-2')
		await code.press('Tab')
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()

		await expect
			.poll(async () => (await stored(registerId, schemaId, uuid)).code, {
				timeout: 30_000,
			})
			.toBe('B-2')
		expect((await stored(registerId, schemaId, uuid)).omschrijving).toEqual({
			nl: 'Een bank',
		})
	})

	/**
	 * Through the schema's property form the admin adds naam and
	 * omschrijving with Translatable on, categorie without it and a number
	 * prijs. The schema stores the flag on the first two only, and a record's
	 * form shows language rows for naam and omschrijving, a plain input for
	 * categorie.
	 *
	 * @e2e register-i18n::mark-multiple-properties-as-translatable
	 */
	test('several properties are marked translatable in the schema form, the others stay single', async ({
		page,
	}) => {
		const schemaId = await makeSchema('meer', {
			titel: { type: 'string', order: 1 },
		})
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})

		const addProperty = async (
			name: string,
			type: string,
			translatable: boolean,
		) => {
			const add = page.locator('[data-testid="add-schema-property"]').first()
			if (!(await add.isVisible().catch(() => false))) {
				await page
					.getByRole('button', { name: /actions/i })
					.first()
					.click()
			}
			await add.click()
			const dialog = page.getByRole('dialog', { name: /Add Property to/ })
			await expect(
				dialog.locator('[data-testid="property-titles"]'),
			).toBeVisible({ timeout: 30_000 })
			await dialog.getByLabel('Title*').fill(name)
			await dialog
				.locator('.ASP-selectContainer')
				.first()
				.locator('.v-select')
				.first()
				.click()
			await page.getByRole('option', { name: type, exact: true }).click()
			if (translatable) {
				await dialog.getByText('Translatable', { exact: true }).click()
			}
			await dialog.getByRole('button', { name: 'Add', exact: true }).click()
			await expect(
				dialog.getByText('Property successfully added'),
			).toBeVisible({ timeout: 30_000 })
			await page.keyboard.press('Escape')
			await expect(dialog).toBeHidden()
		}
		await addProperty('naam', 'string', true)
		await addProperty('omschrijving', 'string', true)
		await addProperty('categorie', 'string', false)
		await addProperty('prijs', 'number', false)

		const properties = (
			await (await api.get(`${API}/schemas/${schemaId}`)).json()
		).properties
		const flags = Object.fromEntries(
			['naam', 'omschrijving', 'categorie', 'prijs'].map((name) => [
				name,
				properties[name]?.translatable === true,
			]),
		)
		expect(flags).toEqual({
			naam: true,
			omschrijving: true,
			categorie: false,
			prijs: false,
		})

		const registerId = await makeRegister('meer', ['nl', 'en'], schemaId)
		const title = `Product ${RUN}`
		const uuid = await makeRecord(registerId, schemaId, {
			titel: title,
			naam: { nl: 'Paspoort' },
			omschrijving: { nl: 'Aanvragen' },
			categorie: 'reizen',
			prijs: 75,
		})
		const dialog = await openEditDialog(
			page,
			`${registerId}/${schemaId}/${uuid}`,
			title,
		)
		for (const name of ['naam', 'omschrijving']) {
			const row = await rowOf(dialog, name)
			await expect(
				row.locator('.translation-field-editor__lang-badge'),
				`${name} has no language rows`,
			).toHaveText(['NL', 'EN'])
		}
		const categorie = await rowOf(dialog, 'categorie')
		await expect(categorie.locator('.translation-field-editor')).toHaveCount(0)
		await expect(categorie.locator('input:visible')).toHaveCount(1)
	})
})
