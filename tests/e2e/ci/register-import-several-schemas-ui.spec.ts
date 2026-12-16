import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A REGISTER'S OWN IMPORT takes an export of several of its schemas.
 *
 * Spec data-import-export: an administrator opens Import from the register's
 * card, picks a JSON export holding records of both of its schemas and chooses
 * no schema. Each record is saved into the schema its `@self.schema` names; a
 * record naming a schema the register lacks is reported as unassigned and
 * saved nowhere; a file naming none of the register's schemas is refused with
 * "JSON import requires a specific schema".
 *
 * @e2e data-import-export::a-register-s-own-import-takes-an-export-of-several-of-its-schemas
 *
 * HERMETIC. Slugs carry a run suffix; the register, schemas and records are
 * removed afterwards.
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
const REGISTER_TITLE = `Meldingen ${RUN}`
const MELDING = `melding-${RUN}`
const MELDER = `melder-${RUN}`
const ELSEWHERE = `ergens-anders-${RUN}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 180_000 })

let admin: APIRequestContext
let registerId = ''
const schemaIds: Record<string, string> = {}

/** An id from either the `@self` envelope or a flat body. */
function idOf(body: Record<string, any>): string {
	return String(body?.['@self']?.id ?? body?.id ?? body?.uuid ?? '')
}

/** Every row of a schema in the register. */
async function rows(schemaId: string): Promise<Array<Record<string, any>>> {
	const res = await admin.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=100`,
	)
	expect(res.status(), await res.text()).toBe(200)
	return (await res.json()).results ?? []
}

/** A register export as the Configurations page writes it, reduced to what the import reads. */
function exportOf(objects: Array<Record<string, any>>): Buffer {
	return Buffer.from(
		JSON.stringify({
			openapi: '3.0.0',
			info: { title: REGISTER_TITLE, version: '1.0.0' },
			components: {
				registers: { [REGISTER]: { slug: REGISTER, title: REGISTER_TITLE } },
				schemas: {},
				objects,
			},
		}),
		'utf8',
	)
}

/** One record as the export writes it: the register and schema by slug under `@self`. */
function record(
	schema: string,
	slug: string,
	values: Record<string, unknown>,
): Record<string, any> {
	return { '@self': { register: REGISTER, schema, slug }, ...values }
}

/**
 * Open the register's own Import dialog from its card and give it a file.
 *
 * @param page The page.
 * @param file The file to upload.
 *
 * @return The open dialog.
 */
async function openImport(
	page: Page,
	file: { name: string; mimeType: string; buffer: Buffer },
) {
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
	await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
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
	// The register's card: the nearest ancestor of its title that holds an Actions button.
	const card = page
		.getByRole('heading', { name: new RegExp(REGISTER_TITLE) })
		.locator(
			'xpath=ancestor::*[.//button[contains(normalize-space(.), "Actions")]][1]',
		)
	for (let turn = 0; turn < 10 && (await card.count()) === 0; turn++) {
		const next = page.getByRole('button', { name: 'Next' }).last()
		if ((await next.count()) === 0 || (await next.isDisabled())) {
			break
		}
		await next.scrollIntoViewIfNeeded()
		await next.click()
		await page.waitForTimeout(1000)
	}
	await expect(card, 'the register card is on the registers page').toBeVisible({
		timeout: 30_000,
	})
	await card.getByRole('button', { name: 'Actions' }).first().click()
	await page.getByRole('menuitem', { name: 'Import' }).click()
	const dialog = page.getByRole('dialog', { name: 'Import data into register' })
	await expect(dialog).toBeVisible()
	await dialog.locator('input[type="file"]').setInputFiles(file)
	return dialog
}

test.describe('data-import-export: a register imports an export of several of its schemas', () => {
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
				title: REGISTER_TITLE,
				slug: REGISTER,
				schemas: Object.values(schemaIds).map(Number),
			},
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		for (const schemaId of Object.values(schemaIds)) {
			for (const row of await rows(schemaId).catch(() => [])) {
				await admin
					.delete(`${API}/objects/${registerId}/${schemaId}/${idOf(row)}`)
					.catch(() => undefined)
			}
		}
		if (registerId !== '') {
			await admin
				.delete(`${API}/registers/${registerId}`)
				.catch(() => undefined)
		}
		for (const schemaId of Object.values(schemaIds)) {
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		}
		await admin.dispose()
	})

	test('each record lands in the schema it names, and a record naming a schema the register lacks is reported and saved nowhere', async ({
		page,
	}) => {
		const dialog = await openImport(page, {
			name: 'meldingen-export.json',
			mimeType: 'application/json',
			buffer: exportOf([
				record(MELDING, `m-1-${RUN}`, {
					omschrijving: 'Losliggende stoeptegel',
				}),
				record(MELDING, `m-2-${RUN}`, {
					omschrijving: 'Kapotte lantaarnpaal',
				}),
				record(MELDER, `p-1-${RUN}`, { naam: 'Fatima Yilmaz' }),
				record(ELSEWHERE, `x-1-${RUN}`, { naam: 'Verdwaald' }),
			]),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 90_000 })

		// One summary row per schema, named by its slug, and one for what no schema claimed.
		const summaryRow = (name: string) =>
			dialog
				.locator('.sheetSummaryTable tbody tr')
				.filter({ hasText: name })
				.first()
		await expect(summaryRow(MELDING).locator('td.found')).toHaveText('2')
		await expect(summaryRow(MELDING).locator('td.created')).toHaveText('2')
		await expect(summaryRow(MELDER).locator('td.found')).toHaveText('1')
		await expect(summaryRow(MELDER).locator('td.created')).toHaveText('1')
		const unassigned = summaryRow('unassigned')
		await expect(unassigned.locator('td.found')).toHaveText('1')
		await expect(unassigned.locator('td.errors')).toContainText('1')

		// The register holds each record in its own schema and nothing else.
		expect(
			(await rows(schemaIds[MELDING])).map((row) => row.omschrijving).sort(),
		).toEqual(['Kapotte lantaarnpaal', 'Losliggende stoeptegel'])
		expect((await rows(schemaIds[MELDER])).map((row) => row.naam)).toEqual([
			'Fatima Yilmaz',
		])
		const everything = await admin.get(
			`${API}/objects?_limit=200&_search=Verdwaald`,
		)
		expect(
			((await everything.json()).results ?? []).filter(
				(row: Record<string, any>) => row.naam === 'Verdwaald',
			),
			'the unassigned record was saved',
		).toHaveLength(0)
	})

	test("a file naming none of the register's schemas is refused, with the reason", async ({
		page,
	}) => {
		const dialog = await openImport(page, {
			name: 'onbekend.json',
			mimeType: 'application/json',
			buffer: exportOf([
				record(ELSEWHERE, `x-2-${RUN}`, { naam: 'Verdwaald' }),
			]),
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()
		await expect(
			dialog.getByText('JSON import requires a specific schema'),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toHaveCount(0)
		expect(await rows(schemaIds[MELDING])).toHaveLength(2)
		expect(await rows(schemaIds[MELDER])).toHaveLength(1)
	})
})
