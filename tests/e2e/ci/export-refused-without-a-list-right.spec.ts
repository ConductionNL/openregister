/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A LIST EXPORT THE CALLER HAS NO RIGHT TO IS REFUSED IN THE EXPORT DIALOG, AND NOTHING IS DOWNLOADED.
 *
 * @e2e authorization-rbac::a-declared-conditional-export-grant-still-refuses-a-list-export
 * @e2e authorization-rbac::a-caller-outside-every-grant-is-refused
 *
 * Two schemas in one register. The first declares an export grant whose only
 * entry for a signed-in user carries a match condition (their own rows); the
 * second has no export grant and a read grant naming only a group the
 * employee is not in. For each, the employee picks Export on the schema's row
 * of the registers page, chooses CSV and exports: the server refuses with
 * rule export-right-missing, the dialog stays open and shows the server's
 * reason, and no file is downloaded.
 *
 * HERMETIC. Seeds its own register, schemas, rows, group and employee over the
 * API and removes them in afterAll. No request is answered by `page.route()`.
 */

import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'
import type { SeededTarget } from '../_fixtures.ts'

import { expect, request as pwRequest, test } from '@playwright/test'
import {
	createObject,
	createRegister,
	createSchema,
	linkSchemaToRegister,
	makeRunId,
	teardownTarget,
} from '../_fixtures.ts'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const APP = '/index.php/apps/openregister'
const EXPORT_API = /\/apps\/openregister\/api\/v1\/objects\/[^/]+\/[^/]+\/export/
const RUN = makeRunId()
const DIGITS = RUN.replace(/\D/g, '')
const OWN_ROWS_TITLE = `Declaraties eigen ${DIGITS}`
const CLOSED_TITLE = `Personeelsdossiers ${DIGITS}`
const EMPLOYEE = `e2e-medewerker-${DIGITS}`
const COLLEAGUE = `e2e-collega-${DIGITS}`
const PASSWORD = `Wachtwoord-${DIGITS}-x9!`

let admin: APIRequestContext
let targets: SeededTarget[] = []

/**
 * A page in its own browser context, signed in as a user.
 *
 * @param browser The browser.
 * @param user The user.
 * @param password The password.
 *
 * @return The page.
 */
async function signedIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		acceptDownloads: true,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	await context.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& (key.startsWith('cn-support-dialog-shown:')
					|| key.startsWith('cn-setup-wizard-dismissed:'))
			) {
				return '1'
			}
			if (key === 'cn-walkthrough-seen:openregister') {
				return '999.0.0'
			}
			return read.call(this, key)
		}
	})
	const page = await context.newPage()
	const me = await page.request.get('/ocs/v2.php/cloud/user?format=json')
	expect((await me.json()).ocs.data.id).toBe(user)
	return page
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

const KEEPERS = `e2e-dossierbeheer-${DIGITS}`

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
	for (const user of [EMPLOYEE, COLLEAGUE]) {
		const added = await admin.post('/ocs/v2.php/cloud/users', {
			form: { userid: user, password: PASSWORD },
		})
		expect(added.ok(), await added.text()).toBeTruthy()
	}
	expect(
		(
			await admin.post('/ocs/v2.php/cloud/groups', {
				form: { groupid: KEEPERS },
			})
		).ok(),
	).toBeTruthy()
	expect(
		(
			await admin.post(`/ocs/v2.php/cloud/users/${COLLEAGUE}/groups`, {
				form: { groupid: KEEPERS },
			})
		).ok(),
	).toBeTruthy()

	const register = await createRegister(admin, RUN, 'reg', {
		title: `Register ${DIGITS}`,
	})
	const properties = {
		title: { type: 'string', title: 'Title' },
		userId: { type: 'string', title: 'User' },
	}
	const ownRows = await createSchema(admin, RUN, 'own', properties, {
		title: OWN_ROWS_TITLE,
		authorization: {
			read: [{ group: 'authenticated', match: { userId: '$userId' } }],
			export: [{ group: 'authenticated', match: { userId: '$userId' } }],
		},
	})
	const closed = await createSchema(admin, RUN, 'closed', properties, {
		title: CLOSED_TITLE,
		authorization: { read: [KEEPERS] },
	})
	await linkSchemaToRegister(admin, register, [ownRows.id, closed.id])
	targets = [
		{ register, schema: ownRows },
		{ register, schema: closed },
	]

	await createObject(admin, register.id, ownRows.id, {
		title: `Eigen declaratie ${DIGITS}`,
		userId: EMPLOYEE,
	})
	await createObject(admin, register.id, closed.id, {
		title: `Dossier ${DIGITS}`,
		userId: COLLEAGUE,
	})
})

test.afterAll(async () => {
	for (const target of targets.reverse()) {
		await teardownTarget(admin, target).catch(() => undefined)
	}
	for (const user of [EMPLOYEE, COLLEAGUE]) {
		await admin.delete(`/ocs/v2.php/cloud/users/${user}`)
	}
	await admin.delete(`/ocs/v2.php/cloud/groups/${KEEPERS}`)
	await admin.dispose()
})

/**
 * As the employee, export a schema's list as CSV from the registers page.
 *
 * @param page The employee's page.
 * @param schemaTitle The schema's title on the registers page.
 *
 * @return The answer's status and body, the dialog, and how many files were downloaded.
 */
async function exportAsCsv(
	page: Page,
	schemaTitle: string,
): Promise<{
	status: number
	body: Record<string, unknown>
	dialog: Locator
	downloads: () => number
}> {
	await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByText(/Showing \d+ of \d+/).first(),
		'the register cards have loaded',
	).toBeVisible({ timeout: 60_000 })
	const row = page.locator('tr').filter({ hasText: schemaTitle }).first()
	for (let pageTurn = 0; pageTurn < 10 && (await row.count()) === 0; pageTurn++) {
		const next = page.getByRole('button', { name: 'Next' }).last()
		if ((await next.count()) === 0 || (await next.isDisabled())) {
			break
		}
		await next.scrollIntoViewIfNeeded()
		await next.click()
		await page.waitForTimeout(1000)
	}
	await expect(row, 'the schema row is on the registers page').toBeVisible({
		timeout: 15_000,
	})

	await row.getByRole('button').last().click()
	await page.getByRole('menuitem', { name: 'Export' }).click()
	const dialog = page.getByRole('dialog', { name: 'Export objects' })
	await expect(dialog).toBeVisible()
	await dialog.getByRole('combobox').click()
	await page.getByRole('option', { name: 'CSV' }).click()

	let downloads = 0
	page.on('download', () => {
		downloads++
	})
	const answered = page.waitForResponse((r) => EXPORT_API.test(r.url()))
	await dialog.getByRole('button', { name: 'Export', exact: true }).click()
	const response = await answered
	const body = await response.json().catch(() => ({}))
	// Give a download that should not happen the time to start.
	await page.waitForTimeout(1000)

	return { status: response.status(), body, dialog, downloads: () => downloads }
}

test("a declared export grant that only selects the employee's own rows still refuses their list export", async ({
	browser,
}) => {
	const page = await signedIn(browser, EMPLOYEE, PASSWORD)
	const { status, body, dialog, downloads } = await exportAsCsv(
		page,
		OWN_ROWS_TITLE,
	)

	// Refused with export-right-missing; the dialog stays open and says why; no file.
	expect(status).toBe(403)
	expect(body.rule).toBe('export-right-missing')
	await expect(dialog).toBeVisible()
	await expect(dialog.getByText(String(body.message))).toBeVisible({
		timeout: 15_000,
	})
	expect(downloads()).toBe(0)

	await page.context().close()
})

test('an employee outside every grant of the schema is refused the export', async ({
	browser,
}) => {
	const page = await signedIn(browser, EMPLOYEE, PASSWORD)
	const { status, body, dialog, downloads } = await exportAsCsv(page, CLOSED_TITLE)

	// Refused with export-right-missing; the dialog stays open and says why; no file.
	expect(status).toBe(403)
	expect(body.rule).toBe('export-right-missing')
	await expect(dialog).toBeVisible()
	await expect(dialog.getByText(String(body.message))).toBeVisible({
		timeout: 15_000,
	})
	expect(downloads()).toBe(0)

	await page.context().close()
})
