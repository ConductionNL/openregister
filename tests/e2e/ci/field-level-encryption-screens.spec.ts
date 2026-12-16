import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHAT AN ENCRYPTED FIELD LOOKS LIKE ON SCREEN.
 *
 * @e2e field-level-encryption::authorized-caller-receives-decrypted-plaintext
 * @e2e field-level-encryption::unauthorized-caller-never-receives-ciphertext
 * @e2e field-level-encryption::mixed-rollout-unmigrated-plaintext-is-returned-unchanged
 *
 * A schema whose `bsn` is flagged `x-openregister-encrypted` and readable only
 * by a records group. The administrator opens a person and reads the BSN in
 * the clear; nowhere on the page is the `openregister:enc:v1:` envelope. A
 * colleague outside the group opens the same person: the name is there, the
 * BSN is not, neither in the clear nor as ciphertext. A person saved before
 * `bsn` was flagged still shows its BSN as it was written.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user, group, register, schema
 * and objects, and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const OCS = '/ocs/v1.php/cloud'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const COLLEAGUE = `medewerker${RUN}`
const RECORDS = `basisregistratie${RUN}`
const PASS = `Versleuteld-${RUN}-e2e!`
const ENVELOPE = 'openregister:enc:v1:'

const BSN = '123456782'
const OLD_BSN = '999990019'

test.describe.configure({ mode: 'serial', timeout: 120_000 })

let admin: APIRequestContext
let registerId = ''
let schemaId = ''
let person = ''
let oldPerson = ''

/** The schema's properties; `flagged` adds the encryption flag to `bsn`. */
function properties(flagged: boolean): Record<string, unknown> {
	return {
		name: { type: 'string' },
		bsn: {
			type: 'string',
			authorization: { read: [RECORDS] },
			...(flagged ? { 'x-openregister-encrypted': true } : {}),
		},
	}
}

/**
 * A browser page signed in as one user.
 *
 * @param browser The browser.
 * @param uid The user.
 */
async function signedInAs(browser: Browser, uid: string): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${uid}:${PASS}`).toString('base64')}`,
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
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('#user-menu, header [aria-label="Settings menu"]').first(),
	).toBeVisible({ timeout: 60_000 })

	return page
}

/**
 * Dismiss the first-run setup wizard if it is open.
 *
 * @param page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}

	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

/**
 * Open one person's page and wait until its name is on screen.
 *
 * @param page The page.
 * @param uuid The person.
 * @param name The person's name.
 */
async function openPerson(page: Page, uuid: string, name: string): Promise<void> {
	await page.goto(`${APP}/objects/${registerId}/${schemaId}/${uuid}`, {
		waitUntil: 'domcontentloaded',
	})
	await dismissSetupWizard(page)
	await expect(
		page.locator('#app-content-vue, .app-content').first(),
	).toContainText(name, { timeout: 30_000 })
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
	expect(
		(
			await admin.post(`${OCS}/users`, {
				form: { userid: COLLEAGUE, password: PASS },
			})
		).ok(),
	).toBe(true)
	expect(
		(await admin.post(`${OCS}/groups`, { form: { groupid: RECORDS } })).ok(),
	).toBe(true)
	expect(
		(
			await admin.post(`${OCS}/users/${ADMIN}/groups`, {
				form: { groupid: RECORDS },
			})
		).ok(),
	).toBe(true)

	// Not yet flagged: the first person is written in the clear, as before a rollout.
	const schema = await admin.post(`${API}/schemas`, {
		data: {
			title: `Encrypted person ${RUN}`,
			slug: `encrypted-person-${RUN}`,
			properties: properties(false),
			authorization: {
				read: ['authenticated'],
				create: ['admin'],
				update: ['admin'],
				delete: ['admin'],
			},
		},
	})
	expect(schema.status(), await schema.text()).toBeLessThan(300)
	schemaId = String((await schema.json()).id)
	const register = await admin.post(`${API}/registers`, {
		data: {
			title: `Encrypted ${RUN}`,
			slug: `encrypted-${RUN}`,
			schemas: [Number(schemaId)],
		},
	})
	expect(register.status(), await register.text()).toBeLessThan(300)
	registerId = String((await register.json()).id)

	const old = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: { name: `Oud ${RUN}`, bsn: OLD_BSN },
	})
	expect(old.status(), await old.text()).toBeLessThan(300)
	oldPerson = String((await old.json())['@self'].id)

	// Now flag bsn, and write a person whose bsn is encrypted on save.
	const flagged = await admin.put(`${API}/schemas/${schemaId}`, {
		data: {
			title: `Encrypted person ${RUN}`,
			slug: `encrypted-person-${RUN}`,
			properties: properties(true),
		},
	})
	expect(flagged.status(), await flagged.text()).toBeLessThan(300)
	const created = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: { name: `Nieuw ${RUN}`, bsn: BSN },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	person = String((await created.json())['@self'].id)
})

test.afterAll(async () => {
	if (!admin) {
		return
	}

	for (const uuid of [person, oldPerson]) {
		if (uuid) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
	}
	if (registerId) {
		await admin.delete(`${API}/registers/${registerId}`)
	}
	if (schemaId) {
		await admin.delete(`${API}/schemas/${schemaId}`)
	}
	await admin.delete(`${OCS}/users/${ADMIN}/groups`, {
		form: { groupid: RECORDS },
	})
	await admin.delete(`${OCS}/users/${COLLEAGUE}`)
	await admin.delete(`${OCS}/groups/${RECORDS}`)
	await admin.dispose()
})

test('the administrator reads the BSN in the clear, and the envelope is nowhere on the page', async ({
	page,
}) => {
	await openPerson(page, person, `Nieuw ${RUN}`)
	const content = page.locator('#app-content-vue, .app-content').first()
	await expect(content).toContainText(BSN, { timeout: 20_000 })
	expect(await page.content()).not.toContain(ENVELOPE)
})

test('a colleague outside the records group sees the person but not the BSN, in the clear or encrypted', async ({
	browser,
}) => {
	const colleague = await signedInAs(browser, COLLEAGUE)
	try {
		await openPerson(colleague, person, `Nieuw ${RUN}`)
		const html = await colleague.content()
		expect(html).not.toContain(BSN)
		expect(html).not.toContain(ENVELOPE)
	} finally {
		await colleague.context().close()
	}
})

test('a person saved before bsn was flagged still shows the BSN as it was written', async ({
	page,
}) => {
	await openPerson(page, oldPerson, `Oud ${RUN}`)
	await expect(
		page.locator('#app-content-vue, .app-content').first(),
	).toContainText(OLD_BSN, { timeout: 20_000 })
	expect(await page.content()).not.toContain(ENVELOPE)
})
