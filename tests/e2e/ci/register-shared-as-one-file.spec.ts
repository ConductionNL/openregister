import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A REGISTER IS SHARED AS ONE FILE.
 *
 * Spec data-import-export, "A register groups record types and moves as one
 * unit": a register `meldingen` with the schemas `melding` and `melder` and
 * 40 records is exported by an administrator, with its records, from the
 * Configurations page; the file is imported on an instance that does not
 * have the register; that instance then has the register, both schemas and
 * the 40 records.
 *
 * "Another instance" is this instance after the register, its schemas, its
 * records and its configuration are deleted: what the import must recreate
 * is then exactly what the file carries, nothing is left to find.
 *
 * HERMETIC. Slugs carry a run suffix; everything is removed afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const REGISTER = `meldingen-${RUN}`
const MELDING = `melding-${RUN}`
const MELDER = `melder-${RUN}`
const MELDINGEN = 30
const MELDERS = 10

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 240_000 })

let admin: APIRequestContext

/** An id from either the `@self` envelope or a flat body. */
function idOf(body: Record<string, any>): string {
	return String(body?.['@self']?.id ?? body?.id ?? body?.uuid ?? '')
}

/**
 * Open an OpenRegister page with the first-visit dialogs out of the way.
 *
 * @param page The page.
 * @param route The route under the app.
 */
async function open(page: Page, route: string): Promise<void> {
	await page.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& key.startsWith('cn-support-dialog-shown:')
			) {
				return '1'
			}
			return read.call(this, key)
		}
	})
	await page.goto(`${APP}/${route}`, { waitUntil: 'domcontentloaded' })
	const wizard = page.locator('[data-testid="cn-modal"]')
	await wizard
		.first()
		.waitFor({ state: 'visible', timeout: 5_000 })
		.catch(() => undefined)
	for (const dialog of await wizard.all()) {
		await dialog
			.getByRole('button', { name: 'Close' })
			.first()
			.click()
			.catch(() => undefined)
	}
	await expect(wizard).toHaveCount(0)
}

/** Every row of a schema in a register, as the list returns them. */
async function rows(
	registerId: string,
	schemaId: string,
): Promise<Array<Record<string, any>>> {
	const res = await admin.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=100`,
	)
	expect(res.status(), await res.text()).toBe(200)
	return (await res.json()).results ?? []
}

/** The register with a slug, or undefined. */
async function registerBySlug(
	slug: string,
): Promise<Record<string, any> | undefined> {
	const res = await admin.get(`${API}/registers?_limit=500`)
	expect(res.status()).toBe(200)
	return ((await res.json()).results ?? []).find(
		(row: Record<string, any>) => row.slug === slug,
	)
}

/**
 * Delete a register and everything it holds: records, schemas, and the configurations naming it.
 *
 * @param slug The register's slug.
 */
async function deleteRegister(slug: string): Promise<void> {
	const register = await registerBySlug(slug)
	if (register === undefined) {
		return
	}
	for (const schemaId of (register.schemas ?? []).map(String)) {
		for (const row of await rows(String(register.id), schemaId)) {
			await admin.delete(
				`${API}/objects/${register.id}/${schemaId}/${idOf(row)}`,
			)
		}
	}
	await admin.delete(`${API}/registers/${register.id}`)
	for (const schemaId of (register.schemas ?? []).map(String)) {
		await admin.delete(`${API}/schemas/${schemaId}`)
	}
	const configurations = await (
		await admin.get(`${API}/configurations?_limit=500`)
	).json()
	for (const configuration of configurations.results ?? configurations ?? []) {
		if (
			(configuration.registers ?? []).map(String).includes(String(register.id))
		) {
			await admin.delete(`${API}/configurations/${configuration.id}`)
		}
	}
}

test.describe('data-import-export: a register moves as one file', () => {
	let configurationTitle = ''
	let exported = ''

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

		const schemaIds: Record<string, string> = {}
		for (const [slug, properties] of [
			[MELDING, { omschrijving: { type: 'string' } }],
			[MELDER, { naam: { type: 'string' } }],
		] as const) {
			const made = await admin.post(`${API}/schemas`, {
				data: { title: slug, slug, properties },
			})
			expect(made.ok(), `schema ${slug}: ${await made.text()}`).toBeTruthy()
			schemaIds[slug] = String((await made.json()).id)
		}
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: REGISTER,
				schemas: Object.values(schemaIds).map(Number),
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		const registerId = String((await register.json()).id)

		for (let index = 1; index <= MELDINGEN; index++) {
			const made = await admin.post(
				`${API}/objects/${registerId}/${schemaIds[MELDING]}`,
				{ data: { omschrijving: `Losliggende stoeptegel ${index}` } },
			)
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		for (let index = 1; index <= MELDERS; index++) {
			const made = await admin.post(
				`${API}/objects/${registerId}/${schemaIds[MELDER]}`,
				{ data: { naam: `Melder ${index}` } },
			)
			expect(made.ok(), await made.text()).toBeTruthy()
		}

		configurationTitle = `Meldingen delen ${RUN}`
		const configuration = await admin.post(`${API}/configurations`, {
			data: {
				title: configurationTitle,
				registers: [Number(registerId)],
				schemas: Object.values(schemaIds).map(Number),
			},
		})
		expect(configuration.ok(), await configuration.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		await deleteRegister(REGISTER).catch(() => undefined)
		if (exported !== '') {
			fs.rmSync(exported, { force: true })
		}
		await admin.dispose()
	})

	// @e2e data-import-export::a-register-is-shared-as-one-file
	test('an administrator exports a register with its records and imports it where it does not exist', async ({
		page,
	}, testInfo) => {
		// Export, with the records, from the configuration's card.
		await open(page, 'configurations')
		const card = page
			.locator('article, .card, [class*=card]')
			.filter({
				has: page.getByRole('heading', {
					name: new RegExp(configurationTitle),
				}),
			})
			.last()
		await expect(card).toBeVisible({ timeout: 30_000 })
		await card.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Export' }).click()
		const exportDialog = page.getByRole('dialog', {
			name: 'Export configuration',
		})
		await expect(exportDialog).toBeVisible()
		await exportDialog.getByText('Include related objects').click()
		await expect(
			exportDialog.getByRole('checkbox', { name: 'Include related objects' }),
		).toBeChecked()
		const [download] = await Promise.all([
			page.waitForEvent('download'),
			exportDialog.getByRole('button', { name: 'Export' }).click(),
		])
		await expect(exportDialog).toBeHidden()
		exported = testInfo.outputPath('register-export.json')
		await download.saveAs(exported)

		// One file: the register, both schemas and every record.
		const file = JSON.parse(fs.readFileSync(exported, 'utf8'))
		expect(Object.keys(file.components?.registers ?? {})).toEqual([REGISTER])
		expect(Object.keys(file.components?.schemas ?? {}).sort()).toEqual(
			[MELDER, MELDING].sort(),
		)
		expect(
			(file.components?.objects ?? []).length,
			'the file does not carry every record',
		).toBe(MELDINGEN + MELDERS)

		// The receiving side does not have the register.
		await deleteRegister(REGISTER)
		expect(
			await registerBySlug(REGISTER),
			'the register was not removed before the import',
		).toBeUndefined()

		// Import the file.
		await open(page, 'configurations')
		await page.getByRole('button', { name: 'Import configuration' }).click()
		const importDialog = page.getByRole('dialog', {
			name: 'Import configuration',
		})
		await expect(importDialog).toBeVisible()
		await importDialog.getByRole('tab', { name: 'Import from file' }).click()
		await importDialog
			.locator('input[type=file]')
			.first()
			.setInputFiles(exported)
		await expect(importDialog.getByText('register-export.json')).toBeVisible()
		const imported = page.waitForResponse(
			(response) =>
				response.request().method() === 'POST'
				&& /\/configurations\/import$/.test(
					new URL(response.url()).pathname,
				),
			{ timeout: 120_000 },
		)
		await importDialog
			.getByRole('button', { name: 'Import', exact: true })
			.click()
		expect((await imported).status(), 'the import was refused').toBe(200)
		await expect(importDialog).toBeHidden({ timeout: 30_000 })

		// The register is there again: its own page names it and both schemas.
		const register = await registerBySlug(REGISTER)
		expect(register, 'the import did not create the register').toBeTruthy()
		await open(page, `registers/${register?.id}`)
		await expect(
			page.getByRole('heading', { name: `Meldingen ${RUN}` }).first(),
			'the imported register has no page',
		).toBeVisible({ timeout: 30_000 })
		const statistics = page
			.locator('table')
			.filter({ hasText: 'Register statistics' })
			.or(
				page.locator('table').filter({
					has: page.getByRole('cell', {
						name: 'Objects',
						exact: true,
					}),
				}),
			)
			.first()
		await expect(
			statistics
				.getByRole('row')
				.filter({
					has: page.getByRole('cell', { name: 'Objects', exact: true }),
				})
				.getByRole('cell')
				.nth(1),
		).toHaveText(String(MELDINGEN + MELDERS), { timeout: 30_000 })
		await expect(
			statistics
				.getByRole('row')
				.filter({
					has: page.getByRole('cell', { name: 'Schemas', exact: true }),
				})
				.getByRole('cell')
				.nth(1),
		).toHaveText('2')

		// And it holds both schemas and all 40 records.
		const schemas: Record<string, string> = {}
		for (const schemaId of (register?.schemas ?? []).map(String)) {
			schemas[
				(await (await admin.get(`${API}/schemas/${schemaId}`)).json()).slug
			] = schemaId
		}
		expect(Object.keys(schemas).sort()).toEqual([MELDER, MELDING].sort())
		const meldingen = await rows(String(register?.id), schemas[MELDING])
		const melders = await rows(String(register?.id), schemas[MELDER])
		expect(meldingen.length + melders.length, 'not every record arrived').toBe(
			MELDINGEN + MELDERS,
		)
		expect(meldingen.map((row) => row.omschrijving).sort()).toEqual(
			Array.from(
				{ length: MELDINGEN },
				(_, index) => `Losliggende stoeptegel ${index + 1}`,
			).sort(),
		)
		expect(melders.map((row) => row.naam).sort()).toEqual(
			Array.from(
				{ length: MELDERS },
				(_, index) => `Melder ${index + 1}`,
			).sort(),
		)
	})
})
