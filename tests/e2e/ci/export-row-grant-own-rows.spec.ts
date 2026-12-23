/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A LIST EXPORT BY A ROW-GRANT HOLDER HOLDS ONLY THE ROWS THE GRANT SELECTS.
 *
 * @e2e authorization-rbac::an-employee-exports-their-own-expense-claims
 *
 * A schema of expense claims declares no export grant, and its read grant
 * admits a signed-in user to the claims whose userId is theirs. Two claims are
 * an employee's, a third is a colleague's. The employee opens the registers
 * page, picks Export on the schema's row, chooses CSV and exports: the export
 * is not refused, and the downloaded file holds the employee's two claims and
 * not the colleague's.
 *
 * HERMETIC. Seeds its own register, schema, claims and employee over the API
 * and removes them in afterAll. No request is answered by `page.route()`.
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'
import type { SeededTarget } from '../_fixtures.ts'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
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
const SCHEMA_TITLE = `Declaraties ${DIGITS}`
const EMPLOYEE = `e2e-medewerker-${DIGITS}`
const COLLEAGUE = `e2e-collega-${DIGITS}`
const PASSWORD = `Wachtwoord-${DIGITS}-x9!`

let admin: APIRequestContext
let target: SeededTarget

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

	const register = await createRegister(admin, RUN, 'reg', {
		title: `Register ${DIGITS}`,
	})
	const schema = await createSchema(
		admin,
		RUN,
		'decl',
		{
			title: { type: 'string', title: 'Title' },
			userId: { type: 'string', title: 'User' },
			amount: { type: 'number', title: 'Amount' },
		},
		{
			title: SCHEMA_TITLE,
			authorization: {
				read: [{ group: 'authenticated', match: { userId: '$userId' } }],
			},
		},
	)
	await linkSchemaToRegister(admin, register, [schema.id])
	target = { register, schema }

	await createObject(admin, register.id, schema.id, {
		title: `Treinkaartje ${DIGITS}`,
		userId: EMPLOYEE,
		amount: 23.4,
	})
	await createObject(admin, register.id, schema.id, {
		title: `Parkeren ${DIGITS}`,
		userId: EMPLOYEE,
		amount: 7.5,
	})
	await createObject(admin, register.id, schema.id, {
		title: `Lunch collega ${DIGITS}`,
		userId: COLLEAGUE,
		amount: 12,
	})
})

test.afterAll(async () => {
	if (target) {
		await teardownTarget(admin, target)
	}
	for (const user of [EMPLOYEE, COLLEAGUE]) {
		await admin.delete(`/ocs/v2.php/cloud/users/${user}`)
	}
	await admin.dispose()
})

test("an employee exports the schema as CSV and gets their own two claims, not the colleague's", async ({
	browser,
}) => {
	const page = await signedIn(browser, EMPLOYEE, PASSWORD)

	await page.goto(`${APP}/registers`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByText(/Showing \d+ of \d+/).first(),
		'the register cards have loaded',
	).toBeVisible({ timeout: 60_000 })
	const row = page.locator('tr').filter({ hasText: SCHEMA_TITLE }).first()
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

	const answered = page.waitForResponse((r) => EXPORT_API.test(r.url()))
	const downloaded = page.waitForEvent('download')
	await dialog.getByRole('button', { name: 'Export', exact: true }).click()

	// Not refused.
	const response = await answered
	expect(new URL(response.url()).searchParams.get('type')).toBe('csv')
	expect(response.status()).toBe(200)

	// The file holds the employee's two claims and not the colleague's.
	const file = await (await downloaded).path()
	const csv = fs.readFileSync(file, 'utf8')
	expect(csv).toContain(`Treinkaartje ${DIGITS}`)
	expect(csv).toContain(`Parkeren ${DIGITS}`)
	expect(csv).not.toContain(`Lunch collega ${DIGITS}`)
	expect(csv).not.toContain(COLLEAGUE)

	await page.context().close()
})
