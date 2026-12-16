import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SCHEMA THAT STILL HOLDS OBJECTS IS NOT DELETED FROM UNDER THEM.
 *
 * @e2e runtime-schema-api::delete-a-schema-with-objects-no-flag
 * @e2e runtime-schema-api::bulk-delete-every-object-of-a-schema
 * @e2e runtime-schema-api::schema-wide-object-delete-no-longer-returns-http-500
 * @e2e runtime-schema-api::delete-an-unused-schema
 *
 * An administrator opens a schema that holds three objects and asks to delete
 * it. The Delete schema dialog names the register that still holds the objects
 * and their number, and its Delete button stays disabled; the server refuses
 * the same delete with 409 `schema-has-objects` and the count, and the schema
 * and its three objects are still there.
 *
 * The administrator then empties the schema through the schema editor's Delete
 * objects dialog (the schema-wide bulk delete, on the legacy delete-schema
 * route that used to answer 500). The dialog reports three objects deleted, the
 * schema stays, and its object list is empty.
 *
 * With no objects left the same Delete schema dialog asks for confirmation,
 * the delete succeeds, and the schema is gone from the API and the Schemas page.
 *
 * WHAT THIS PROVES THAT THE UNIT SUITES CANNOT. SchemasDestroySafetyTest and
 * SchemaDeletionServiceTest stub the object count and the mapper; whether the
 * dialog's count, the server's guard and the bulk delete agree on one real
 * magic table is only visible here.
 *
 * HERMETIC. It creates its own register, schema and objects and removes them.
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
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const SCHEMA_TITLE = `e2e verwijderbeveiliging ${RUN}`
const REGISTER_TITLE = `e2e register verwijderbeveiliging ${RUN}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 180_000 })

let admin: APIRequestContext
let schemaId = 0
let registerId = 0

/**
 * Keep the first-use support dialog from covering the page.
 *
 * @param page The page.
 */
async function quietDialogs(page: Page): Promise<void> {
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
}

/**
 * The live objects of the schema, read straight from the API.
 */
async function liveObjects(): Promise<Array<Record<string, unknown>>> {
	const answer = await admin.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=50`,
	)
	expect(answer.ok(), await answer.text()).toBeTruthy()
	const body = await answer.json()
	return (body.results ?? []) as Array<Record<string, unknown>>
}

/**
 * Open the schema page and choose an entry of its Actions menu.
 *
 * @param page The page.
 * @param entry The menu entry.
 */
async function schemaAction(page: Page, entry: string): Promise<void> {
	await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByRole('heading', { name: SCHEMA_TITLE })).toBeVisible({
		timeout: 30_000,
	})
	await page.getByRole('button', { name: 'Actions' }).first().click()
	await page.getByRole('menuitem', { name: entry, exact: true }).click()
}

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
			title: SCHEMA_TITLE,
			slug: `e2e-verwijderbeveiliging-${RUN}`,
			properties: { naam: { type: 'string', title: 'Naam' } },
		},
	})
	expect(schema.status(), await schema.text()).toBeLessThan(300)
	schemaId = Number((await schema.json()).id)
	const register = await admin.post(`${API}/registers`, {
		data: {
			title: REGISTER_TITLE,
			slug: `e2e-register-verwijderbeveiliging-${RUN}`,
			schemas: [schemaId],
		},
	})
	expect(register.status(), await register.text()).toBeLessThan(300)
	registerId = Number((await register.json()).id)
	for (const naam of ['eerste', 'tweede', 'derde']) {
		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { naam },
		})
		expect(object.status(), await object.text()).toBeLessThan(300)
	}
	expect(await liveObjects()).toHaveLength(3)
})

test.afterAll(async () => {
	if (schemaId > 0) {
		await admin.delete(`${API}/schemas/${schemaId}?force=true`)
	}
	if (registerId > 0) {
		await admin.delete(`${API}/registers/${registerId}?force=true`)
	}
	await admin.dispose()
})

test('a schema that still holds objects cannot be deleted: the dialog names the register and the count, the server answers 409', async ({
	page,
}) => {
	await quietDialogs(page)
	await schemaAction(page, 'Delete')

	const dialog = page.getByRole('dialog', { name: 'Delete schema' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(dialog).toContainText(
		`This schema cannot be deleted while register ${REGISTER_TITLE} still holds its objects. Delete those objects first.`,
		{ timeout: 30_000 },
	)
	await expect(dialog).toContainText('Objects: 3')
	await expect(dialog).not.toContainText(
		'Are you sure you want to permanently delete',
	)
	await expect(
		dialog.getByRole('button', { name: 'Delete', exact: true }),
	).toBeDisabled()

	// The same delete from this signed-in browser is refused by the server.
	const refused = await page.request.delete(`${API}/schemas/${schemaId}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(refused.status(), await refused.text()).toBe(409)
	const body = await refused.json()
	expect(body.error).toBe('schema-has-objects')
	expect(body.objectCount).toBe(3)

	await dialog.getByRole('button', { name: 'Cancel' }).click()
	await expect(dialog).toBeHidden()

	// The schema and all three objects are still there.
	expect((await admin.get(`${API}/schemas/${schemaId}`)).status()).toBe(200)
	expect((await liveObjects()).map((o) => o.naam).sort()).toEqual([
		'derde',
		'eerste',
		'tweede',
	])
})

test("the schema editor's Delete objects empties the schema and keeps the schema itself", async ({
	page,
}) => {
	await quietDialogs(page)
	await schemaAction(page, 'Edit')
	await page.getByRole('button', { name: 'Delete objects', exact: true }).click()

	const dialog = page.getByRole('dialog', { name: 'Delete objects' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(dialog).toContainText(
		`Are you sure you want to delete all objects in the schema ${SCHEMA_TITLE}?`,
	)
	await expect(dialog).toContainText(
		'Objects will be soft-deleted (marked as deleted but kept in database).',
	)
	await expect(
		dialog.getByRole('heading', { name: 'Objects to be deleted' }),
	).toBeVisible()
	await expect(dialog).toContainText('Total:3')

	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& new URL(response.url()).pathname.endsWith(
				`/bulk/${registerId}/${schemaId}/delete-schema`,
			),
		{ timeout: 60_000 },
	)
	await dialog.getByRole('button', { name: 'Delete objects', exact: true }).click()
	const response = await answered

	// The schema-wide delete no longer answers 500: it succeeds and says how many it removed.
	expect(response.status(), await response.text()).toBeLessThan(300)
	await expect(dialog).toContainText('Deletion completed successfully', {
		timeout: 60_000,
	})
	await expect(dialog).toContainText('Objects deleted: 3')
	await expect(dialog).not.toContainText('Deletion failed')

	// Every object of the schema is gone; the schema itself remains.
	expect(await liveObjects()).toHaveLength(0)
	const schema = await admin.get(`${API}/schemas/${schemaId}`)
	expect(schema.status()).toBe(200)
	expect((await schema.json()).title).toBe(SCHEMA_TITLE)
})

test('a schema without objects is deleted after confirmation and leaves the Schemas page', async ({
	page,
}) => {
	await quietDialogs(page)
	await schemaAction(page, 'Delete')

	const dialog = page.getByRole('dialog', { name: 'Delete schema' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	await expect(dialog).toContainText(
		`Are you sure you want to permanently delete ${SCHEMA_TITLE}? This action cannot be undone.`,
		{ timeout: 30_000 },
	)
	await expect(dialog).not.toContainText('cannot be deleted while register')

	const confirm = dialog.getByRole('button', { name: 'Delete', exact: true })
	await expect(confirm).toBeEnabled()
	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'DELETE'
			&& new URL(response.url()).pathname.endsWith(`/schemas/${schemaId}`),
		{ timeout: 60_000 },
	)
	await confirm.click()
	const response = await answered
	expect(response.status(), await response.text()).toBeLessThan(300)

	// The schema is removed.
	expect((await admin.get(`${API}/schemas/${schemaId}`)).status()).toBe(404)
	await page.goto('/index.php/apps/openregister/schemas', {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.getByRole('heading', { name: 'Schemas' }).first()).toBeVisible(
		{ timeout: 30_000 },
	)
	await expect(page.getByText(SCHEMA_TITLE)).toHaveCount(0)
	schemaId = 0
})
