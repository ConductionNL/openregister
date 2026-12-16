import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN ORGANISATION A PERSON DOES NOT BELONG TO LOOKS EXACTLY LIKE ONE THAT DOES NOT EXIST.
 *
 * @e2e organisation-projection::a-denied-organisation-is-reported-as-absent
 * @e2e organisation-projection::an-organisation-with-no-oin-omits-the-key
 *
 * An administrator creates an organisation through the directory register's
 * nc-organisation schema. A colleague who is not a member opens its link on
 * the objects page: the detail read answers 404 and the page shows
 * 'No object selected', with nothing of the organisation on it, and the list
 * beside it does not carry it. The colleague then opens the link of a uuid
 * that never existed and gets the same answer and the same page, so the two
 * cannot be told apart (the projection is not an enumeration oracle). The
 * administrator, for contrast, opens the same link and sees the organisation;
 * its Data tab has no "oin" key at all (it was created without one), rather
 * than an "oin": null that would read as "this projection carries no OINs".
 *
 * HERMETIC. It creates its own organisation and colleague; organisations
 * cannot be deleted, so the name carries the run id. The colleague is removed
 * afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const NAME = `e2e stichting Westerkwartier ${RUN}`
const STRANGER = `e2e-buitenstaander-${RUN}`
const PASSWORD = `Wachtwoord-${RUN}-x9!`
// A version-4 shaped uuid no organisation will ever carry.
const NEVER = `00000000-0000-4000-8000-${RUN.padStart(12, '0').slice(-12)}`

test.describe.configure({ mode: 'serial', timeout: 180_000 })

let admin: APIRequestContext
let uuid = ''

/**
 * An API context signed in as a user.
 *
 * @param user The user.
 * @param password The password.
 *
 * @return The context.
 */
async function apiAs(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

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
				&& key.startsWith('cn-support-dialog-shown:')
			) {
				return '1'
			}
			return read.call(this, key)
		}
	})
	const page = await context.newPage()
	// Who the page is signed in as, so a wrong identity fails here and not as a missing row.
	const me = await page.request.get('/ocs/v2.php/cloud/user?format=json')
	expect((await me.json()).ocs.data.id).toBe(user)
	return page
}

/**
 * Open an organisation's link on the objects page and return the detail read's status.
 *
 * @param page The page.
 * @param id The organisation uuid.
 *
 * @return The HTTP status of the detail read the page made.
 */
async function openLink(page: Page, id: string): Promise<number> {
	const answered = page.waitForResponse(
		(response) => {
			const path = new URL(response.url()).pathname
			return (
				path.includes('/api/')
				&& path.endsWith(`/${id}`)
				&& response.request().method() === 'GET'
			)
		},
		{ timeout: 60_000 },
	)
	await page.goto(
		`/index.php/apps/openregister/objects/directory/nc-organisation/${id}`,
		{ waitUntil: 'domcontentloaded' },
	)
	return (await answered).status()
}

test.beforeAll(async () => {
	admin = await apiAs(ADMIN, ADMIN_PASS)
	const created = await admin.post(`${API}/objects/directory/nc-organisation`, {
		data: { name: NAME, description: 'Aangemaakt door de e2e-test.' },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	uuid = String((await created.json()).id)
	expect(uuid).toMatch(/^[0-9a-f-]{36}$/)

	const added = await admin.post('/ocs/v2.php/cloud/users', {
		form: { userid: STRANGER, password: PASSWORD },
	})
	expect(added.ok(), await added.text()).toBeTruthy()
})

test.afterAll(async () => {
	await admin.delete(`/ocs/v2.php/cloud/users/${STRANGER}`)
	await admin.dispose()
})

test('a colleague outside the organisation gets the same 404 and empty page for it as for a uuid that never existed', async ({
	browser,
}) => {
	const page = await signedIn(browser, STRANGER, PASSWORD)

	// The organisation they do not belong to: 404, nothing of it on the page.
	expect(await openLink(page, uuid)).toBe(404)
	await expect(page.getByText('No object selected')).toBeVisible({
		timeout: 60_000,
	})
	const content = page.locator('#content')
	await expect(content).not.toContainText(NAME)
	await expect(content).not.toContainText('Aangemaakt door de e2e-test.')
	const list = page
		.locator('.app-content-list, [class*="app-content-list"]')
		.first()
	await expect(list).not.toContainText(uuid)
	const deniedPage = (await content.innerText()).replaceAll(uuid, '<id>')

	// A uuid that never existed: the same status and the same page.
	expect(await openLink(page, NEVER)).toBe(404)
	await expect(page.getByText('No object selected')).toBeVisible({
		timeout: 60_000,
	})
	await expect
		.poll(async () => (await content.innerText()).replaceAll(NEVER, '<id>'), {
			timeout: 30_000,
		})
		.toBe(deniedPage)

	await page.context().close()
})

test('the administrator opens the same link and sees the organisation, with no oin key since it has none', async ({
	browser,
}) => {
	const page = await signedIn(browser, ADMIN, ADMIN_PASS)

	expect(await openLink(page, uuid)).toBe(200)
	await expect(page.locator('#content').getByText(`"${NAME}"`)).toBeVisible({
		timeout: 60_000,
	})
	await expect(page.getByText('No object selected')).toHaveCount(0)

	// Created without an OIN: the key is absent from the Data tab and the object, not null.
	const detail = page.locator('#content')
	await expect(detail.getByText(`"id": "${uuid}"`)).toBeVisible()
	await expect(detail).not.toContainText('"oin"')
	const read = await admin.get(`${API}/objects/directory/nc-organisation/${uuid}`)
	expect(Object.keys(await read.json())).not.toContain('oin')

	await page.context().close()
})
