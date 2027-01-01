import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A translatable field in the record form: one input per register language
 * (openspec/specs/register-i18n/spec.md).
 *
 * The record form renders a translatable property as TranslationFieldEditor,
 * one labelled row per register language (the spec's "language tabs" are
 * these rows; there is no tab strip). The tests assert:
 *
 * 1. the rows follow the register's language order, and the
 *    non-translatable fields stay in the form;
 * 2. an Arabic row gets dir="rtl" and lang="ar" and is right-aligned, the
 *    Dutch row stays left to right;
 * 3. every right-to-left code the register names (ar, he, fa, ur) is
 *    detected from its code alone, nothing configured;
 * 4. a user with a Dutch interface types English content into the EN row:
 *    the form's chrome stays Dutch ("Opslaan") and the English text is
 *    stored under `en`.
 *
 * Hermetic: its own schema, two registers and two records, removed at the
 * end. The Dutch test puts the admin's language back in `finally`.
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
let schemaId = ''

interface Seeded {
	registerId: string
	uuid: string
	title: string
}

const seeded: Seeded[] = []

/**
 * A register with these languages and one record of the shared schema.
 *
 * @param languages The register's ordered language tags.
 */
async function seed(languages: string[]): Promise<Seeded> {
	const n = seeded.length
	const register = await api.post(`${API}/registers`, {
		data: {
			title: `Vertaalregister ${RUN} ${n}`,
			slug: `vertaalregister-${RUN}-${n}`,
			languages,
			schemas: [Number(schemaId)],
		},
	})
	expect(register.status(), await register.text()).toBe(201)
	const registerId = String((await register.json()).id)
	const title = `Bankje ${RUN} ${n}`
	const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: {
			titel: title,
			code: `B-${n}`,
			omschrijving: { [languages[0]]: 'Een bank in het park' },
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	const body = await created.json()
	const item = { registerId, uuid: String(body['@self']?.id ?? body.id), title }
	seeded.push(item)
	return item
}

/**
 * Open the record's page and its edit dialog, with the record loaded.
 *
 * @param page The page.
 * @param item The seeded record.
 * @param labels The interface's words for Actions and Edit.
 * @param labels.actions The actions menu button.
 * @param labels.edit The edit menu item.
 */
async function openEditDialog(
	page: Page,
	item: Seeded,
	labels = { actions: 'Actions', edit: 'Edit' },
): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${item.registerId}/${schemaId}/${item.uuid}`,
	)
	// The record's own menu is the labelled one in the header; the list's icon-only menus render first.
	const actions = page
		.getByRole('button', { name: labels.actions })
		.filter({ hasText: labels.actions })
	await expect(actions).toBeVisible({ timeout: 30_000 })
	await actions.click()
	await page.getByRole('menuitem', { name: labels.edit }).click()
	const dialog = page.getByRole('dialog', { name: new RegExp(item.title) })
	await expect(
		dialog
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: titel"]') }),
	).toContainText(item.title, { timeout: 30_000 })
	await page.waitForLoadState('domcontentloaded')
	return dialog
}

/**
 * Click the translatable property's row and return its editor.
 *
 * @param dialog The edit dialog.
 */
async function openTranslationEditor(dialog: Locator): Promise<Locator> {
	const row = dialog.locator('tr').filter({
		has: dialog.page().locator('span[title="Property: omschrijving"]'),
	})
	await row.click()
	const editor = row.locator('.translation-field-editor')
	await expect(editor).toBeVisible()
	return editor
}

/**
 * The input of one language row.
 *
 * @param editor The translation editor.
 * @param lang The language tag.
 */
function inputFor(editor: Locator, lang: string): Locator {
	return editor.locator(`.translation-field-editor__input[lang="${lang}"]`)
}

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('register-i18n — a translatable field in the record form', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				...OCS,
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Vertalingen ${RUN}`,
				slug: `vertalingen-${RUN}`,
				properties: {
					titel: { type: 'string', order: 1 },
					code: { type: 'string', order: 2 },
					omschrijving: { type: 'string', translatable: true, order: 3 },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
	})

	test.afterAll(async () => {
		for (const item of seeded) {
			await api.delete(
				`${API}/objects/${item.registerId}/${schemaId}/${item.uuid}`,
			)
			await api.delete(`${API}/registers/${item.registerId}`)
		}
		if (schemaId !== '') await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	/**
	 * The register names nl, en, de, fr; the field's rows read NL, EN, DE, FR
	 * in that order, and code and titel remain in the form beside them.
	 *
	 * @e2e register-i18n::language-tab-order-matches-register-configuration
	 */
	test('the language rows follow the register order', async ({ page }) => {
		const item = await seed(['nl', 'en', 'de', 'fr'])
		const dialog = await openEditDialog(page, item)
		const editor = await openTranslationEditor(dialog)

		await expect(
			editor.locator('.translation-field-editor__lang-badge'),
		).toHaveText(['NL', 'EN', 'DE', 'FR'])
		await expect(inputFor(editor, 'nl')).toHaveValue('Een bank in het park')
		await expect(inputFor(editor, 'en')).toHaveValue('')
		// Non-translatable fields stay in the form.
		await expect(dialog.locator('span[title="Property: code"]')).toBeVisible()
		await expect(dialog.locator('span[title="Property: titel"]')).toBeVisible()
	})

	/**
	 * The Arabic row is written right to left and is marked as Arabic; the
	 * Dutch row above it stays left to right.
	 *
	 * @e2e register-i18n::arabic-language-tab-renders-rtl
	 */
	test('the Arabic row renders right to left, the Dutch row left to right', async ({
		page,
	}) => {
		const item = await seed(['nl', 'ar'])
		const dialog = await openEditDialog(page, item)
		const editor = await openTranslationEditor(dialog)

		const ar = inputFor(editor, 'ar')
		await expect(ar).toHaveAttribute('dir', 'rtl')
		await expect(ar).toHaveAttribute('lang', 'ar')
		await ar.fill('مقعد في الحديقة')
		const style = await ar.evaluate((el) => {
			const s = getComputedStyle(el)
			return { direction: s.direction, textAlign: s.textAlign }
		})
		expect(style.direction).toBe('rtl')
		// `start` in a right-to-left box is its right edge.
		expect(['right', 'start']).toContain(style.textAlign)

		// CONTROL: the Dutch row in the same editor runs left to right.
		const nl = inputFor(editor, 'nl')
		await expect(nl).toHaveAttribute('dir', 'ltr')
		expect(await nl.evaluate((el) => getComputedStyle(el).direction)).toBe('ltr')
	})

	/**
	 * ar, he, fa and ur are recognised as right to left from their codes
	 * alone; nl and en in the same register are not.
	 *
	 * @e2e register-i18n::rtl-detection-based-on-language-code
	 */
	test('right-to-left languages are detected from their code', async ({
		page,
	}) => {
		const item = await seed(['nl', 'ar', 'he', 'fa', 'ur', 'en'])
		const dialog = await openEditDialog(page, item)
		const editor = await openTranslationEditor(dialog)

		for (const lang of ['ar', 'he', 'fa', 'ur']) {
			await expect(
				inputFor(editor, lang),
				`${lang} is not right to left`,
			).toHaveAttribute('dir', 'rtl')
		}
		for (const lang of ['nl', 'en']) {
			await expect(
				inputFor(editor, lang),
				`${lang} is not left to right`,
			).toHaveAttribute('dir', 'ltr')
		}
	})

	/**
	 * With a Dutch interface the user fills the EN row: the form's own words
	 * stay Dutch (the Save button reads Opslaan), the English text is taken
	 * as typed and stored under `en`, and the Dutch value is untouched.
	 *
	 * @e2e register-i18n::dutch-user-editing-english-content
	 */
	test('a Dutch interface edits English content and stays Dutch', async ({
		page,
		request,
	}) => {
		const item = seeded[0]
		const me = await request.get('/ocs/v2.php/cloud/users/admin', {
			headers: OCS,
		})
		expect(me.status()).toBe(200)
		const original: string = (await me.json()).ocs.data.language || 'en'
		const setLanguage = async (language: string) => {
			const res = await request.put('/ocs/v2.php/cloud/users/admin', {
				headers: OCS,
				form: { key: 'language', value: language },
			})
			expect(res.status(), `could not set the language to ${language}`).toBe(
				200,
			)
		}

		try {
			await setLanguage('nl')
			const dialog = await openEditDialog(page, item, {
				actions: 'Acties',
				edit: 'Bewerken',
			})
			await expect(
				dialog.getByRole('button', { name: 'Opslaan' }),
			).toBeVisible()
			await expect(
				dialog.getByRole('button', { name: 'Save', exact: true }),
			).toHaveCount(0)

			const editor = await openTranslationEditor(dialog)
			await inputFor(editor, 'en').fill('A bench in the park')
			await expect(inputFor(editor, 'en')).toHaveValue('A bench in the park')
			await dialog.getByRole('button', { name: 'Opslaan' }).click()

			await expect
				.poll(
					async () => {
						const res = await api.get(
							`${API}/objects/${item.registerId}/${schemaId}/${item.uuid}?_translations=all`,
						)
						return (await res.json()).omschrijving
					},
					{ timeout: 30_000 },
				)
				.toMatchObject({
					nl: 'Een bank in het park',
					en: 'A bench in the park',
				})
		} finally {
			await setLanguage(original)
		}
	})
	/**
	 * Each language row edits its own translation: the user changes the NL
	 * row, fills the empty EN row and changes the non-translatable `code`
	 * beside them in the same form. Saved, the record holds both languages
	 * and the new code; opened again, each row shows its own language's text.
	 *
	 * @e2e register-i18n::edit-translations-via-language-tabs
	 */
	test('each language row edits its own translation, the other fields stay editable', async ({
		page,
	}) => {
		const item = await seed(['nl', 'en'])
		const dialog = await openEditDialog(page, item)
		const editor = await openTranslationEditor(dialog)

		await expect(
			editor.locator('.translation-field-editor__lang-badge'),
		).toHaveText(['NL', 'EN'])
		await inputFor(editor, 'nl').fill('Een groene bank in het park')
		await inputFor(editor, 'en').fill('A green bench in the park')

		// The non-translatable code stays editable next to the language rows.
		const codeRow = dialog
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: code"]') })
		await codeRow.click()
		const code = codeRow.locator('input:visible').first()
		await code.fill('B-groen')
		await code.press('Tab')

		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect
			.poll(
				async () => {
					const res = await api.get(
						`${API}/objects/${item.registerId}/${schemaId}/${item.uuid}?_translations=all`,
					)
					const body = await res.json()
					return { omschrijving: body.omschrijving, code: body.code }
				},
				{ timeout: 30_000 },
			)
			.toEqual({
				omschrijving: {
					nl: 'Een groene bank in het park',
					en: 'A green bench in the park',
				},
				code: 'B-groen',
			})

		// Opened again, each row reads its own language.
		await page.keyboard.press('Escape')
		const again = await openTranslationEditor(await openEditDialog(page, item))
		await expect(inputFor(again, 'nl')).toHaveValue(
			'Een groene bank in het park',
		)
		await expect(inputFor(again, 'en')).toHaveValue('A green bench in the park')
	})

	/**
	 * A new record's form opens with the register's default language (nl)
	 * as the first row, empty; the user fills the EN row as well before the
	 * first save, and the record is created with both translations.
	 *
	 * @e2e register-i18n::create-object-defaults-to-default-language-tab
	 */
	test('a new record starts on the default language and takes other languages before its first save', async ({
		page,
	}) => {
		const item = await seed(['nl', 'en'])
		await page.goto(
			`/index.php/apps/openregister/objects/${item.registerId}/${schemaId}/${item.uuid}`,
		)
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Add Object' }).click()
		const form = page.getByRole('dialog', { name: 'Add Object' })
		await expect(
			form.locator('span[title="Property: omschrijving"]'),
		).toBeVisible({ timeout: 30_000 })

		const title = `Nieuw bankje ${RUN}`
		const titelRow = form
			.locator('tr')
			.filter({ has: page.locator('span[title="Property: titel"]') })
		await titelRow.click()
		const titel = titelRow.locator('input:visible').first()
		await titel.fill(title)
		await titel.press('Tab')

		const editor = await openTranslationEditor(form)
		await expect(
			editor.locator('.translation-field-editor__lang-badge').first(),
		).toHaveText('NL')
		await expect(
			editor.locator('.translation-field-editor__input').first(),
		).toHaveAttribute('lang', 'nl')
		await expect(inputFor(editor, 'nl')).toHaveValue('')
		await inputFor(editor, 'nl').fill('Een nieuwe bank')
		await inputFor(editor, 'en').fill('A new bench')

		const created = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes(`/objects/${item.registerId}/${schemaId}`),
		)
		await form.getByRole('button', { name: 'Create' }).click()
		const response = await created
		expect(response.status(), await response.text()).toBeLessThan(300)
		const body = await response.json()
		const uuid = String(body['@self']?.id ?? body.id)
		seeded.push({ registerId: item.registerId, uuid, title })

		const stored = await api.get(
			`${API}/objects/${item.registerId}/${schemaId}/${uuid}?_translations=all`,
		)
		expect(stored.status(), await stored.text()).toBe(200)
		expect((await stored.json()).omschrijving).toEqual({
			nl: 'Een nieuwe bank',
			en: 'A new bench',
		})
	})
	/**
	 * The schema's property form offers a Translatable switch for a string
	 * property; switched on, the property is stored with `translatable: true`.
	 * A number property gets no switch.
	 *
	 * @e2e register-i18n::translatable-flag-in-schema-ui-editor
	 */
	test('the property form marks a string property translatable', async ({
		page,
	}) => {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
			waitUntil: 'domcontentloaded',
		})
		const add = page.locator('[data-testid="add-schema-property"]').first()
		if (!(await add.isVisible().catch(() => false))) {
			await page
				.getByRole('button', { name: /actions/i })
				.first()
				.click()
		}
		await add.click()
		const dialog = page.getByRole('dialog', { name: /Add Property to/ })
		await expect(dialog.locator('[data-testid="property-titles"]')).toBeVisible({
			timeout: 30_000,
		})
		const pickType = async (type: string) => {
			await dialog
				.locator('.ASP-selectContainer')
				.first()
				.locator('.v-select')
				.first()
				.click()
			await page.getByRole('option', { name: type, exact: true }).click()
		}
		const translatable = dialog.getByText('Translatable', { exact: true })

		// CONTROL: a number cannot be translated, so it gets no switch.
		await pickType('number')
		await expect(translatable).toHaveCount(0)

		await dialog.getByLabel('Title*').fill('samenvatting')
		await pickType('string')
		await expect(translatable).toBeVisible()
		await translatable.click()
		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(dialog.getByText('Property successfully added')).toBeVisible({
			timeout: 30_000,
		})

		const stored = await (await api.get(`${API}/schemas/${schemaId}`)).json()
		expect(stored.properties.samenvatting).toMatchObject({
			type: 'string',
			translatable: true,
		})
		// The property that was already translatable keeps its flag.
		expect(stored.properties.omschrijving.translatable).toBe(true)
	})
})
