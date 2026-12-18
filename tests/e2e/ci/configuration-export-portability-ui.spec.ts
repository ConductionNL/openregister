import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A CONFIGURATION LEAVES THE INSTANCE AS ONE PORTABLE FILE, and comes back.
 *
 * Spec data-import-export, "Configuration portability": an administrator
 * exports a configuration from the Configurations page ("Include related
 * objects" ticked), reads an OpenAPI document whose registers, schemas,
 * mappings and objects are named by slug, not by this instance's ids, and
 * imports it again through the Import configuration dialog.
 *
 * @e2e data-import-export::export-configuration-with-objects
 * @e2e data-import-export::export-mappings
 * @e2e data-import-export::import-configuration-into-new-instance
 *
 * HERMETIC. Every slug carries a run suffix; the register, its schemas and
 * records, the mapping and the configuration are removed afterwards.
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
const REGISTER = `gemeente-${RUN}`
const ORGANISATIE = `organisatie-${RUN}`
const PERSOON = `persoon-${RUN}`
const MAPPING = `koppeling-${RUN}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 240_000 })

let admin: APIRequestContext
let configurationTitle = ''
let mappingId: string | null = null
let withObjects: Record<string, any> = {}
let withObjectsPath = ''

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

/** The schemas this run created, by slug. */
async function schemasBySlug(): Promise<Record<string, Array<Record<string, any>>>> {
	const res = await admin.get(`${API}/schemas?_limit=500`)
	expect(res.status()).toBe(200)
	const found: Record<string, Array<Record<string, any>>> = {}
	for (const schema of (await res.json()).results ?? []) {
		if ([ORGANISATIE, PERSOON].includes(schema.slug)) {
			;(found[schema.slug] ??= []).push(schema)
		}
	}
	return found
}

/** Remove the register, its records, its schemas and every configuration naming it. */
async function deleteRegister(slug: string): Promise<void> {
	const register = await registerBySlug(slug)
	if (register !== undefined) {
		for (const schemaId of (register.schemas ?? []).map(String)) {
			for (const row of await rows(String(register.id), schemaId)) {
				await admin.delete(
					`${API}/objects/${register.id}/${schemaId}/${idOf(row)}`,
				)
			}
		}
		await admin.delete(`${API}/registers/${register.id}`)
	}
	for (const list of Object.values(await schemasBySlug())) {
		for (const schema of list) {
			await admin.delete(`${API}/schemas/${schema.id}`)
		}
	}
	const configurations = await (
		await admin.get(`${API}/configurations?_limit=500`)
	).json()
	for (const configuration of configurations.results ?? configurations ?? []) {
		if (String(configuration.title ?? '') === configurationTitle) {
			await admin.delete(`${API}/configurations/${configuration.id}`)
		}
	}
}

/**
 * Export the run's configuration from its card on the Configurations page.
 *
 * @param page The page.
 * @param withRecords Whether to tick "Include related objects".
 * @param target Where the downloaded file is saved.
 *
 * @return The parsed OpenAPI document.
 */
async function exportConfiguration(
	page: Page,
	withRecords: boolean,
	target: string,
): Promise<Record<string, any>> {
	await open(page, 'configurations')
	const card = page
		.locator('article, .card, [class*=card]')
		.filter({
			has: page.getByRole('heading', { name: new RegExp(configurationTitle) }),
		})
		.last()
	await expect(card).toBeVisible({ timeout: 30_000 })
	await card.getByRole('button', { name: 'Actions' }).first().click()
	await page.getByRole('menuitem', { name: 'Export' }).click()
	const dialog = page.getByRole('dialog', { name: 'Export configuration' })
	await expect(dialog).toBeVisible()
	if (withRecords) {
		await dialog.getByText('Include related objects').click()
		await expect(
			dialog.getByRole('checkbox', { name: 'Include related objects' }),
		).toBeChecked()
	}
	const [download] = await Promise.all([
		page.waitForEvent('download'),
		dialog.getByRole('button', { name: 'Export' }).click(),
	])
	await expect(dialog).toBeHidden()
	await download.saveAs(target)
	return JSON.parse(fs.readFileSync(target, 'utf8'))
}

/**
 * Import a file through the Import configuration dialog.
 *
 * @param page The page.
 * @param file The file to upload.
 */
async function importFile(page: Page, file: string): Promise<void> {
	await open(page, 'configurations')
	await page.getByRole('button', { name: 'Import configuration' }).click()
	const dialog = page.getByRole('dialog', { name: 'Import configuration' })
	await expect(dialog).toBeVisible()
	await dialog.getByRole('tab', { name: 'Import from file' }).click()
	await dialog.locator('input[type=file]').first().setInputFiles(file)
	await expect(dialog.getByText(path.basename(file))).toBeVisible()
	const imported = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& /\/configurations\/import$/.test(new URL(response.url()).pathname),
		{ timeout: 120_000 },
	)
	await dialog.getByRole('button', { name: 'Import', exact: true }).click()
	expect((await imported).status(), 'the import was refused').toBe(200)
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

test.describe('data-import-export: a configuration is a portable file', () => {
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

		const organisatie = await admin.post(`${API}/schemas`, {
			data: {
				title: ORGANISATIE,
				slug: ORGANISATIE,
				properties: { naam: { type: 'string' } },
			},
		})
		expect(organisatie.ok(), await organisatie.text()).toBeTruthy()
		const organisatieId = String((await organisatie.json()).id)
		// The reference is written as this instance's numeric id: the file must carry the slug.
		const persoon = await admin.post(`${API}/schemas`, {
			data: {
				title: PERSOON,
				slug: PERSOON,
				properties: {
					naam: { type: 'string' },
					werkgever: { type: 'object', $ref: organisatieId },
				},
			},
		})
		expect(persoon.ok(), await persoon.text()).toBeTruthy()
		const persoonId = String((await persoon.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Gemeente ${RUN}`,
				slug: REGISTER,
				schemas: [Number(organisatieId), Number(persoonId)],
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		const registerId = String((await register.json()).id)
		for (const naam of ['Afdeling Burgerzaken', 'Afdeling Ruimte']) {
			const made = await admin.post(
				`${API}/objects/${registerId}/${organisatieId}`,
				{ data: { naam } },
			)
			expect(made.ok(), await made.text()).toBeTruthy()
		}
		for (const naam of ['Fatima Yilmaz', 'Daan de Vries', 'Sanne Bakker']) {
			const made = await admin.post(
				`${API}/objects/${registerId}/${persoonId}`,
				{ data: { naam } },
			)
			expect(made.ok(), await made.text()).toBeTruthy()
		}

		const mapping = await admin.post(`${API}/mappings`, {
			data: {
				name: `Koppeling ${RUN}`,
				slug: MAPPING,
				mapping: { naam: '{{ title }}' },
			},
		})
		expect(mapping.ok(), await mapping.text()).toBeTruthy()
		mappingId = String((await mapping.json()).id)

		configurationTitle = `Gemeente delen ${RUN}`
		const configuration = await admin.post(`${API}/configurations`, {
			data: {
				title: configurationTitle,
				registers: [Number(registerId)],
				schemas: [Number(organisatieId), Number(persoonId)],
				mappings: [Number(mappingId)],
			},
		})
		expect(configuration.ok(), await configuration.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		await deleteRegister(REGISTER).catch(() => undefined)
		if (mappingId !== null) {
			await admin.delete(`${API}/mappings/${mappingId}`).catch(() => undefined)
		}
		if (withObjectsPath !== '') {
			fs.rmSync(withObjectsPath, { force: true })
		}
		await admin.dispose()
	})

	test('exporting with objects writes the register, its schemas and its records, every reference as a slug', async ({
		page,
	}, testInfo) => {
		withObjectsPath = testInfo.outputPath('configuration-with-objects.json')
		withObjects = await exportConfiguration(page, true, withObjectsPath)

		expect(withObjects.openapi).toBe('3.0.0')
		expect(Object.keys(withObjects.components?.registers ?? {})).toEqual([
			REGISTER,
		])
		expect(Object.keys(withObjects.components?.schemas ?? {}).sort()).toEqual(
			[ORGANISATIE, PERSOON].sort(),
		)
		expect(
			(withObjects.components?.objects ?? []).length,
			'the file does not carry every record',
		).toBe(5)

		// A numeric schema id is portable nowhere: the reference names the target schema by slug.
		const reference = String(
			withObjects.components.schemas[PERSOON].properties.werkgever.$ref,
		)
		expect(reference.split('/').pop(), `the reference is ${reference}`).toBe(
			ORGANISATIE,
		)
		expect(
			withObjects.components.registers[REGISTER].schemas,
			'the register lists its schemas by slug',
		).toEqual(expect.arrayContaining([ORGANISATIE, PERSOON]))
	})

	test('a mapping is exported by its slug, without the fields that belong to this instance', async ({
		page,
	}, testInfo) => {
		const file = testInfo.outputPath('configuration-mappings.json')
		const document = await exportConfiguration(page, false, file)
		fs.rmSync(file, { force: true })

		expect(
			Object.keys(document.components?.mappings ?? {}),
			'the mapping is keyed by its slug',
		).toEqual([MAPPING])
		const mapping = document.components.mappings[MAPPING]
		expect(mapping.name).toBe(`Koppeling ${RUN}`)
		expect(mapping.mapping).toEqual({ naam: '{{ title }}' })
		for (const instanceField of [
			'id',
			'uuid',
			'organisation',
			'created',
			'updated',
		]) {
			expect(mapping, `${instanceField} must not travel`).not.toHaveProperty(
				instanceField,
			)
		}
		// Without the tick, no record leaves the instance.
		expect(document.components?.objects ?? []).toHaveLength(0)
	})

	test('imported where nothing exists, the file recreates the schemas first, then the references and the records; a second import adds nothing', async ({
		page,
	}) => {
		await deleteRegister(REGISTER)
		expect(
			await registerBySlug(REGISTER),
			'the register was not removed before the import',
		).toBeUndefined()
		expect(
			Object.keys(await schemasBySlug()),
			'the schemas were not removed before the import',
		).toHaveLength(0)

		await importFile(page, withObjectsPath)

		const register = await registerBySlug(REGISTER)
		expect(register, 'the import did not create the register').toBeTruthy()
		let schemas = await schemasBySlug()
		expect(Object.keys(schemas).sort()).toEqual([ORGANISATIE, PERSOON].sort())

		// The slug in the file was resolved to the id the schema has on THIS instance.
		const target = schemas[ORGANISATIE][0]
		const referenceNow = String(schemas[PERSOON][0].properties.werkgever.$ref)
			.split('/')
			.pop()
		expect(
			[String(target.id), ORGANISATIE],
			`the reference now reads ${referenceNow}`,
		).toContain(referenceNow)

		const organisaties = await rows(String(register?.id), String(target.id))
		const personen = await rows(
			String(register?.id),
			String(schemas[PERSOON][0].id),
		)
		expect(organisaties.map((row) => row.naam).sort()).toEqual([
			'Afdeling Burgerzaken',
			'Afdeling Ruimte',
		])
		expect(personen.map((row) => row.naam).sort()).toEqual([
			'Daan de Vries',
			'Fatima Yilmaz',
			'Sanne Bakker',
		])

		// Idempotent: the same file again updates what is there.
		await importFile(page, withObjectsPath)
		schemas = await schemasBySlug()
		expect(schemas[ORGANISATIE], 'a second schema was created').toHaveLength(1)
		expect(schemas[PERSOON], 'a second schema was created').toHaveLength(1)
		const again = await registerBySlug(REGISTER)
		expect(again?.id, 'a second register was created').toBe(register?.id)
		expect(
			await rows(String(register?.id), String(schemas[ORGANISATIE][0].id)),
			'the records were duplicated',
		).toHaveLength(2)
		expect(
			await rows(String(register?.id), String(schemas[PERSOON][0].id)),
			'the records were duplicated',
		).toHaveLength(3)
	})
})
