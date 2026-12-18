import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN ORGANISATION IS AN OBJECT OF THE nc-organisation SCHEMA, AND DELETING THAT OBJECT DOES NOT RETIRE IT.
 *
 * @e2e organisation-projection::an-organisation-is-readable-as-an-object
 * @e2e organisation-projection::tenancy-administration-is-absent
 * @e2e organisation-projection::a-delete-over-http-does-not-remove-the-organisation
 *
 * An administrator creates an organisation through the object API of the
 * directory register's nc-organisation schema, then opens it on the objects
 * page. The list beside it carries the organisations by their uuid, the
 * detail pane's Data tab shows the identity (id and name) and none of the
 * tenancy administration (quota, users, groups, authorization).
 *
 * The administrator then deletes the object from its Actions menu. The
 * organisation is still there afterwards, through the object API and on the
 * objects page, because merging, not deleting, retires an organisation.
 *
 * HERMETIC. It creates its own organisation; organisations cannot be deleted,
 * so its name carries the run id.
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
const NAME = `e2e gemeente Oosterwolde ${RUN}`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 180_000 })

let admin: APIRequestContext
let uuid = ''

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
 * Open the organisation on the objects page and wait for its detail pane.
 *
 * @param page The page.
 */
async function openOrganisation(page: Page): Promise<void> {
	await page.goto(
		`/index.php/apps/openregister/objects/directory/nc-organisation/${uuid}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(page.locator('#content').getByText(`"${NAME}"`)).toBeVisible({
		timeout: 60_000,
	})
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
	const created = await admin.post(`${API}/objects/directory/nc-organisation`, {
		data: { name: NAME, description: 'Aangemaakt door de e2e-test.' },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	uuid = String((await created.json()).id)
	expect(uuid).toMatch(/^[0-9a-f-]{36}$/)
})

test.afterAll(async () => {
	await admin.dispose()
})

test('an organisation is listed and opened as an object by its uuid, with its identity and no tenancy administration', async ({
	page,
}) => {
	await quietDialogs(page)
	await openOrganisation(page)

	// The object list carries the organisation by its uuid, beside the default organisation.
	const listed = await admin.get(
		`${API}/objects/directory/nc-organisation?_limit=200`,
	)
	const rows = (await listed.json()).results as Array<Record<string, unknown>>
	const mine = rows.find((row) => row.id === uuid)
	expect(mine?.name).toBe(NAME)
	const list = page
		.locator('.app-content-list, [class*="app-content-list"]')
		.first()
	await expect(list).toContainText(uuid, { timeout: 60_000 })

	// The Data tab shows the identity and none of the tenancy administration.
	const detail = page.locator('#content')
	await expect(detail.getByText(`"id": "${uuid}"`)).toBeVisible()
	await expect(detail.getByText('"type": "organisation"')).toBeVisible()
	for (const key of ['quota', 'users', 'groups', 'authorization']) {
		await expect(detail).not.toContainText(`"${key}":`)
		expect(Object.keys(mine ?? {})).not.toContain(key)
	}
})

test('deleting the organisation object from its Actions menu leaves the organisation in place', async ({
	page,
}) => {
	await quietDialogs(page)
	await openOrganisation(page)

	await page.getByRole('button', { name: 'Actions' }).last().click()
	await page.getByRole('menuitem', { name: 'Delete', exact: true }).click()
	const dialog = page
		.getByRole('dialog')
		.filter({ hasText: /delete/i })
		.last()
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'DELETE'
			&& new URL(response.url()).pathname.includes(uuid),
		{ timeout: 60_000 },
	)
	await dialog
		.getByRole('button', { name: /^Delete/ })
		.last()
		.click()

	// The server refuses, and the refusal names merging as what retires an organisation.
	const refused = await answered
	expect(refused.status()).toBe(403)
	expect((await refused.json()).error).toContain('Merge it instead.')
	// The dialog shows the refusal. (nextcloud-vue's error helper still replaces the server's reason with a generic 403 text.)
	await expect(dialog).toContainText(/Merge it instead\.|do not have permission/, {
		timeout: 30_000,
	})
	await dialog.getByRole('button', { name: 'Close' }).last().click()

	// The organisation is still there: through the object API and on the objects page.
	const still = await admin.get(`${API}/objects/directory/nc-organisation/${uuid}`)
	expect(still.status(), await still.text()).toBe(200)
	expect((await still.json()).name).toBe(NAME)
	await openOrganisation(page)
	await expect(
		page.locator('.app-content-list, [class*="app-content-list"]').first(),
	).toContainText(uuid, { timeout: 60_000 })
})
