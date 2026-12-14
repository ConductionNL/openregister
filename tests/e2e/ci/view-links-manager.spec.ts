/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whoever may publish a saved view sees every link on it, including one a
 * member minted, and can end it.
 *
 * The admin owns a view shared with a group; a member of that group mints a
 * read link over the view through the API and the link is opened once by
 * somebody without an account. The admin then opens the view's "Share by
 * link" dialog on the Tables page: the member's link is listed with who made
 * it and how often it was used, and Revoke ends it, after which the link
 * answers 404.
 *
 * @e2e public-access-links::a-manager-sees-and-ends-a-members-link
 */
import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededTarget } from '../_fixtures.ts'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import * as fs from 'fs'
import * as path from 'path'
import { makeRunId, seedRegisterWithSchema, teardownTarget } from '../_fixtures.ts'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
// The test user's password is built from this: draw it from a secure source.
const RUN = randomBytes(4).toString('hex')
const GROUP = `links-${RUN}`
const MEMBER = `links-member-${RUN}`
const OUTSIDER = `links-outsider-${RUN}`
const PASS = `Fictief-${RUN}-2026!`
const VIEW = `Besluitenlijst ${RUN}`
const LABEL = `Advies ${RUN}`

/** An API context signed in as one user, or anonymous without a user. */
async function contextFor(user?: string, password?: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Accept: 'application/json',
			'OCS-APIRequest': 'true',
			...(user ? { Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}` } : {}),
		},
	})
}

/** Open the Tables page and load the view from the sidebar's Views tab. */
async function openView(page: Page, name: string): Promise<void> {
	await page.goto(`${API.replace('/api', '')}/tables`)
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.waitFor({ state: 'visible', timeout: 3_000 }).then(() => true, () => false)) {
		await support.getByRole('button', { name: 'Close' }).click()
		await support.waitFor({ state: 'hidden' })
	}
	await page.getByRole('tab', { name: 'Views' }).click()
	await page.locator('.viewRow', { hasText: name }).getByRole('button', { name: 'Load view' }).click()
}

let admin: APIRequestContext
let member: APIRequestContext
let anon: APIRequestContext
let viewId = ''
let target: SeededTarget
let anchor = ''
let linkId = 0
let outsider: APIRequestContext

test.describe('a manager sees and ends a member\'s link on a view', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(90_000)

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		anon = await contextFor()

		expect((await admin.post('/ocs/v2.php/cloud/groups?format=json', { data: { groupid: GROUP } })).ok()).toBeTruthy()
		expect((await admin.post('/ocs/v2.php/cloud/users?format=json', { data: { userid: MEMBER, password: PASS, groups: [GROUP] } })).ok()).toBeTruthy()
		member = await contextFor(MEMBER, PASS)
		// Not in the view's group: may not publish the view.
		expect((await admin.post('/ocs/v2.php/cloud/users?format=json', { data: { userid: OUTSIDER, password: PASS } })).ok()).toBeTruthy()
		outsider = await contextFor(OUTSIDER, PASS)

		// A view link needs a bound: a register and schema the view selects from.
		target = await seedRegisterWithSchema(admin, makeRunId())

		const view = await admin.post(`${API}/views`, {
			data: {
				name: VIEW,
				isPublic: false,
				isDefault: false,
				query: { registers: [target.register.id], schemas: [target.schema.id], searchTerms: [], facetFilters: {}, enabledFacets: {} },
				sharedWith: [{ group: GROUP, mode: 'read' }],
			},
		})
		expect(view.status(), await view.text()).toBeLessThan(300)
		const body = await view.json()
		viewId = String((body.view ?? body).id)

		// The member, who may read the view through the group, publishes it.
		const mint = await member.post(`${API}/access-links`, {
			data: {
				subjectType: 'view',
				subjectId: viewId,
				expiresAt: new Date(Date.now() + 7 * 86_400_000).toISOString(),
				label: LABEL,
			},
		})
		expect(mint.ok(), `member mint: ${await mint.text()}`).toBeTruthy()
		const minted = await mint.json()
		anchor = minted.anchor
		linkId = Number(minted.id)

		// Somebody without an account opens it once.
		const opened = await anon.get(`${API}/public/links/${anchor}`)
		expect(opened.ok(), `anonymous open: ${opened.status()} ${await opened.text()}`).toBeTruthy()
	})

	test.afterAll(async () => {
		await admin?.delete(`${API}/views/${viewId}`).catch(() => undefined)
		await admin?.delete(`/ocs/v2.php/cloud/users/${MEMBER}?format=json`).catch(() => undefined)
		await admin?.delete(`/ocs/v2.php/cloud/users/${OUTSIDER}?format=json`).catch(() => undefined)
		await admin?.delete(`/ocs/v2.php/cloud/groups/${GROUP}?format=json`).catch(() => undefined)
		if (target) await teardownTarget(admin, target)
	})

	// @e2e public-access-links::an-outsider-learns-nothing
	test('an outsider who may not publish the view gets 404 listing or revoking its links', async () => {
		const subject = `subjectType=view&subjectId=${encodeURIComponent(viewId)}`

		const listed = await outsider.get(`${API}/access-links?${subject}`)
		expect(listed.status(), `outsider listing: ${await listed.text()}`).toBe(404)
		expect(await listed.text()).not.toContain(LABEL)

		const revoked = await outsider.delete(`${API}/access-links/${linkId}?${subject}`)
		expect(revoked.status(), `outsider revoke: ${await revoked.text()}`).toBe(404)

		// The 404 was not a revoke that happened anyway: the member still has
		// the link. (Not opened here: the next test counts its uses.)
		const own = await member.get(`${API}/access-links`)
		expect(own.ok()).toBeTruthy()
		const row = ((await own.json()).results as Array<Record<string, unknown>>).find((r) => Number(r.id) === linkId)
		expect(row, 'the outsider\'s revoke must leave the link in place').toBeTruthy()
		expect(row?.revokedAt ?? null).toBeNull()
	})

	test('the owner lists the member\'s link with its maker and use, and revokes it', async ({ page }) => {
		await openView(page, VIEW)
		// The loaded view's own actions sit on the Search tab.
		await page.getByRole('tab', { name: 'Search' }).click()
		await page.getByRole('button', { name: 'Share by link' }).click()

		const dialog = page.getByRole('dialog', { name: 'Access links' })
		const item = dialog.locator('.object-access-links__item', { hasText: LABEL })
		await expect(item).toBeVisible({ timeout: 30_000 })
		await expect(item.locator('.object-access-links__creator')).toHaveText(`Created by: ${MEMBER}`)
		await expect(item.locator('.object-access-links__uses')).toHaveText('Uses: 1')
		// Not the owner's link: no address to copy and no switch.
		await expect(item.getByRole('button', { name: 'Copy link' })).toHaveCount(0)
		await expect(item.getByRole('button', { name: 'Disable' })).toHaveCount(0)

		await item.getByRole('button', { name: 'Revoke' }).click()
		await expect(item).toHaveCount(0)

		// The link is dead on its next use.
		await expect.poll(async () => (await anon.get(`${API}/public/links/${anchor}`)).status()).toBe(404)
	})
})
