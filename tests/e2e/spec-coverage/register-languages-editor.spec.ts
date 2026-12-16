/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The register's language list, edited in the Edit register dialog of the
 * register detail page (openspec/specs/register-i18n/spec.md):
 *
 * 1. Adding a language: typing `de` and saving stores `["nl", "en", "de"]`;
 *    the register's objects are untouched.
 * 2. Reordering: moving `en` above `nl` and saving stores `["en", "nl"]`, and
 *    `en` carries the default badge when the dialog opens again.
 * 3. Removing: removing `de` asks first, with the warning that its
 *    translations stay; once confirmed and saved the register holds
 *    `["nl", "en"]` and the object still carries its German text.
 * 4. The default language cannot be removed: the attempt is refused with the
 *    reason and the list is unchanged.
 * 5. Native names: each listed language carries its own name (NL Nederlands),
 *    and the add field offers every ISO 639-1 language as "Deutsch (de)".
 *
 * Hermetic: it seeds its own register (and one object) over the API and
 * removes them afterwards.
 */
import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
const registers: string[] = []
const schemas: string[] = []

/**
 * Create a register with these languages.
 *
 * @param languages The ordered language tags.
 * @param schemaIds Schemas to attach.
 */
async function seedRegister(
	languages: string[],
	schemaIds: number[] = [],
): Promise<string> {
	const res = await api.post(`${API}/registers`, {
		data: {
			title: `Talen ${RUN} ${registers.length}`,
			slug: `talen-${RUN}-${registers.length}`,
			languages,
			schemas: schemaIds,
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	const id = String((await res.json()).id)
	registers.push(id)
	return id
}

/** The register's stored languages. */
async function languagesOf(id: string): Promise<string[]> {
	const res = await api.get(`${API}/registers/${id}`)
	expect(res.status(), await res.text()).toBe(200)
	return (await res.json()).languages
}

/**
 * Open the register detail page and its Edit register dialog.
 *
 * @param page The page.
 * @param id The register id.
 */
async function openEdit(page: Page, id: string) {
	await page.goto(`/index.php/apps/openregister/registers/${id}`, {
		waitUntil: 'domcontentloaded',
	})
	// The register page opens with its details sidebar.
	const sidebar = page.locator('aside').filter({ hasText: 'Register details' })
	await expect(sidebar).toBeVisible({ timeout: 30_000 })
	await sidebar.getByRole('button', { name: 'Actions' }).first().click()
	await page.getByRole('menuitem', { name: 'Edit register' }).click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.locator('.register-languages-editor') })
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	return dialog
}

/**
 * The language tags in the editor, in order.
 *
 * @param dialog The edit dialog.
 */
async function rows(dialog: ReturnType<Page['getByRole']>): Promise<string[]> {
	return (
		await dialog.locator('.register-languages-editor__lang').allInnerTexts()
	).map((t) => t.split(/\s+/)[0])
}

/**
 * Set the administrator's Nextcloud interface language.
 *
 * @param language The language code, e.g. `nl`.
 */
async function setUiLanguage(language: string) {
	const res = await api.put(`/ocs/v2.php/cloud/users/${ADMIN}`, {
		data: { key: 'language', value: language },
	})
	expect(res.status(), await res.text()).toBe(200)
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('register language list', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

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
				title: `Talen ${RUN}`,
				slug: `talen-${RUN}`,
				properties: {
					title: { type: 'string', order: 1 },
					omschrijving: { type: 'string', translatable: true, order: 2 },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemas.push(String((await schema.json()).id))
	})

	test.afterAll(async () => {
		for (const id of registers) {
			const res = await api.get(`${API}/objects/${id}/${schemas[0]}?_limit=50`)
			for (const o of (await res.json().catch(() => ({}))).results ?? []) {
				await api.delete(
					`${API}/objects/${id}/${schemas[0]}/${o['@self']?.id ?? o.id}`,
				)
			}
			await api.delete(`${API}/registers/${id}`)
		}
		for (const id of schemas) await api.delete(`${API}/schemas/${id}`)
		await api.dispose()
	})

	/**
	 * @e2e register-i18n::add-a-language-to-a-register
	 * @e2e register-i18n::add-a-language-to-an-existing-register
	 */
	test('adding de stores nl, en, de and leaves the objects alone', async ({
		page,
	}) => {
		const id = await seedRegister(['nl', 'en'], [Number(schemas[0])])
		const created = await api.post(`${API}/objects/${id}/${schemas[0]}`, {
			data: { title: `Bankje ${RUN}` },
		})
		expect(created.status(), await created.text()).toBe(201)
		const before = await created.json()

		const dialog = await openEdit(page, id)
		expect(await rows(dialog)).toEqual(['NL', 'EN'])
		await dialog
			.getByRole('combobox', { name: 'BCP 47 tag (e.g. nl, en, ar-SA)' })
			.fill('de')
		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		expect(await rows(dialog)).toEqual(['NL', 'EN', 'DE'])
		await dialog.getByRole('button', { name: 'Save' }).click()

		await expect
			.poll(() => languagesOf(id), { timeout: 30_000 })
			.toEqual(['nl', 'en', 'de'])
		const after = await (
			await api.get(`${API}/objects/${id}/${schemas[0]}/${before['@self'].id}`)
		).json()
		expect(after['@self'].updated).toBe(before['@self'].updated)
		expect(after.title).toBe(`Bankje ${RUN}`)
	})

	/**
	 * @e2e register-i18n::validate-language-codes
	 */
	test('a language code that is not BCP 47 is refused and never stored', async ({
		page,
	}) => {
		const id = await seedRegister(['nl', 'en'])

		const dialog = await openEdit(page, id)
		const tag = dialog.getByRole('combobox', {
			name: 'BCP 47 tag (e.g. nl, en, ar-SA)',
		})
		await tag.fill('invalid!!')
		await tag.press('Enter')
		await dialog
			.getByRole('button', { name: 'Add', exact: true })
			.click({ force: true })
			.catch(() => {})
		await expect(dialog.locator('.register-languages-editor__error')).toHaveText(
			'Not a valid BCP 47 tag (e.g. nl, en, ar-SA).',
		)
		expect(await rows(dialog)).toEqual(['NL', 'EN'])

		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect
			.poll(() => languagesOf(id), { timeout: 30_000 })
			.toEqual(['nl', 'en'])
	})

	/**
	 * @e2e register-i18n::reorder-languages-to-change-default
	 */
	test('moving en above nl makes en the default', async ({ page }) => {
		const id = await seedRegister(['nl', 'en'])

		let dialog = await openEdit(page, id)
		await expect(
			dialog
				.locator('.register-languages-editor__row')
				.first()
				.locator('.register-languages-editor__default'),
		).toBeVisible()
		await dialog
			.locator('.register-languages-editor__row')
			.nth(1)
			.getByRole('button', { name: 'Move up' })
			.click()
		expect(await rows(dialog)).toEqual(['EN', 'NL'])
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect
			.poll(() => languagesOf(id), { timeout: 30_000 })
			.toEqual(['en', 'nl'])

		await page.reload()
		dialog = await openEdit(page, id)
		const first = dialog.locator('.register-languages-editor__row').first()
		await expect(first).toContainText('EN')
		await expect(
			first.locator('.register-languages-editor__default'),
		).toHaveText('default')
	})

	/**
	 * @e2e register-i18n::remove-a-language-from-a-register
	 */
	test('removing de warns first, stores nl, en and keeps the German text', async ({
		page,
	}) => {
		const id = await seedRegister(['nl', 'en', 'de'], [Number(schemas[0])])
		const created = await api.post(`${API}/objects/${id}/${schemas[0]}`, {
			data: {
				title: `Bankje ${RUN}`,
				omschrijving: {
					nl: 'Een bank in het park',
					de: 'Eine Bank im Park',
				},
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const objectId = (await created.json())['@self'].id

		const dialog = await openEdit(page, id)
		expect(await rows(dialog)).toEqual(['NL', 'EN', 'DE'])
		await dialog
			.locator('.register-languages-editor__row')
			.nth(2)
			.getByRole('button', { name: 'Remove' })
			.click()

		// Nothing is removed until the admin confirms the warning.
		const confirm = dialog.getByRole('alertdialog')
		await expect(confirm).toContainText('DE')
		await expect(confirm).toContainText(
			'Removing a language does not delete existing translations. They will be hidden but preserved.',
		)
		expect(await rows(dialog)).toEqual(['NL', 'EN', 'DE'])
		await confirm.getByRole('button', { name: 'Remove' }).click()
		await expect(confirm).toBeHidden()
		expect(await rows(dialog)).toEqual(['NL', 'EN'])
		await dialog.getByRole('button', { name: 'Save' }).click()

		await expect
			.poll(() => languagesOf(id), { timeout: 30_000 })
			.toEqual(['nl', 'en'])
		const stored = await api.get(
			`${API}/objects/${id}/${schemas[0]}/${objectId}?_translations=all`,
		)
		expect(stored.status(), await stored.text()).toBe(200)
		expect((await stored.json()).omschrijving).toMatchObject({
			nl: 'Een bank in het park',
			de: 'Eine Bank im Park',
		})
	})

	/**
	 * @e2e register-i18n::cannot-remove-the-default-language
	 */
	test('removing the default language is refused with the reason', async ({
		page,
	}) => {
		const id = await seedRegister(['nl', 'en'])

		const dialog = await openEdit(page, id)
		await dialog
			.locator('.register-languages-editor__row')
			.first()
			.getByRole('button', { name: 'Remove' })
			.click()
		await expect(dialog.locator('.register-languages-editor__error')).toHaveText(
			'The default language cannot be removed. Change the default language first.',
		)
		await expect(dialog.getByRole('alertdialog')).toHaveCount(0)
		expect(await rows(dialog)).toEqual(['NL', 'EN'])

		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect
			.poll(() => languagesOf(id), { timeout: 30_000 })
			.toEqual(['nl', 'en'])
	})

	/**
	 * @e2e register-i18n::language-selector-shows-native-names
	 */
	test('languages are named in themselves, and the add field offers every ISO 639-1 language', async ({
		page,
	}) => {
		const id = await seedRegister(['nl', 'en'])

		const dialog = await openEdit(page, id)
		const rowsNative = dialog.locator(
			'.register-languages-editor__row .register-languages-editor__native',
		)
		await expect(rowsNative).toHaveText(['Nederlands', 'English'])

		const input = dialog.getByRole('combobox', {
			name: 'BCP 47 tag (e.g. nl, en, ar-SA)',
		})
		const listId = await input.getAttribute('list')
		expect(listId).toBeTruthy()
		const options = page.locator(`datalist[id="${listId}"] option`)
		// 183 ISO 639-1 languages, less the two the register already has.
		await expect(options).toHaveCount(181)
		const labels = await options.evaluateAll((nodes) =>
			nodes.map((node) => (node as HTMLOptionElement).label),
		)
		expect(labels).toEqual(
			expect.arrayContaining([
				'Deutsch (de)',
				'français (fr)',
				'español (es)',
			]),
		)
		expect(labels).not.toContain('Nederlands (nl)')

		// Picking a suggestion adds its code.
		await input.fill('de')
		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		expect(await rows(dialog)).toEqual(['NL', 'EN', 'DE'])
		await expect(rowsNative.nth(2)).toHaveText('Deutsch')
	})

	/**
	 * @e2e register-i18n::admin-ui-for-register-language-configuration
	 */
	test('a Dutch administrator sees the language editor labelled in Dutch', async ({
		page,
	}) => {
		const id = await seedRegister(['nl', 'en'])
		const setLanguage = setUiLanguage

		await setLanguage('nl')
		try {
			await page.goto(`/index.php/apps/openregister/registers/${id}`, {
				waitUntil: 'domcontentloaded',
			})
			const sidebar = page
				.locator('aside')
				.filter({ hasText: 'Registergegevens' })
			await expect(sidebar).toBeVisible({ timeout: 30_000 })
			await sidebar.getByRole('button', { name: 'Acties' }).first().click()
			await page
				.getByRole('menuitem', { name: 'Register bewerken' })
				.click()
			const dialog = page
				.getByRole('dialog')
				.filter({ has: page.locator('.register-languages-editor') })
			await expect(dialog).toBeVisible({ timeout: 15_000 })

			const editor = dialog.locator('.register-languages-editor')
			await expect(
				editor.locator('.register-languages-editor__label'),
			).toHaveText('Talen')
			await expect(editor.getByText('Standaard').first()).toBeVisible()
			await expect(
				editor.getByRole('button', { name: 'Toevoegen', exact: true }),
			).toBeVisible()
			// The language names stay in themselves, whatever the UI language.
			await expect(
				editor.locator('.register-languages-editor__native'),
			).toHaveText(['Nederlands', 'English'])
		} finally {
			await setLanguage('en')
		}
	})

	/**
	 * @e2e register-i18n::ui-labels-use-il10n
	 */
	test('the interface follows the user language, not the register languages', async ({
		page,
	}) => {
		// A register with no Dutch in it, read by a Dutch-speaking administrator.
		const id = await seedRegister(['en', 'de'])

		await setUiLanguage('nl')
		try {
			await page.goto(`/index.php/apps/openregister/registers/${id}`, {
				waitUntil: 'domcontentloaded',
			})
			const sidebar = page
				.locator('aside')
				.filter({ hasText: 'Registergegevens' })
			await expect(sidebar).toBeVisible({ timeout: 30_000 })
			await sidebar.getByRole('button', { name: 'Acties' }).first().click()
			await page
				.getByRole('menuitem', { name: 'Register bewerken' })
				.click()
			const dialog = page
				.getByRole('dialog')
				.filter({ has: page.locator('.register-languages-editor') })
			await expect(dialog).toBeVisible({ timeout: 15_000 })

			// The UI is Dutch although the register's languages are en and de.
			await expect(
				dialog.locator('.register-languages-editor__label'),
			).toHaveText('Talen')
			await expect(
				dialog.locator('.register-languages-editor__native'),
			).toHaveText(['English', 'Deutsch'])
			await expect(
				dialog.getByRole('button', { name: 'Opslaan' }),
			).toBeVisible()
		} finally {
			await setUiLanguage('en')
		}
	})
})
