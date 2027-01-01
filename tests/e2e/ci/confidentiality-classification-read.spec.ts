import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A CLASSIFIED RECORD IS ONLY LISTED TO THOSE CLEARED FOR IT, OR ONCE IT IS RELEASED.
 *
 * @e2e confidentiality-classification::read-denied-below-clearance-and-before-release
 * @e2e confidentiality-classification::read-allowed-with-sufficient-clearance
 * @e2e confidentiality-classification::read-allowed-once-the-release-condition-is-met-regardless-of-clearance
 * @e2e confidentiality-classification::an-unmet-future-release-condition-does-not-grant-access
 * @e2e confidentiality-classification::an-unset-or-unknown-tier-reads-as-the-least-restrictive-tier
 * @e2e confidentiality-classification::a-tier-absent-from-clearance-inherits-the-next-less-restrictive-requirement
 * @e2e confidentiality-classification::owner-and-admin-bypass-apply-unchanged
 * @e2e confidentiality-classification::listsearch-pagination-reflects-only-classification-accessible-objects
 * @e2e confidentiality-classification::groundproperty-content-is-opaque-to-openregister
 * @e2e confidentiality-classification::an-invalid-annotation-denies-read-rather-than-granting-it
 * @e2e confidentiality-classification::a-schema-with-no-confidentiality-annotation-is-unaffected
 *
 * A `besluit` schema declares `x-openregister-confidentiality` with the tiers
 * public, internal and confidential, clearance only for confidential (group
 * raadsleden), a legal-ground property and a release moment. Seven decisions:
 * confidential with a ground and no release (1), confidential released in the
 * past (2), confidential released in the future (3), no tier (4), internal (5),
 * an unknown tier (6), and a confidential one Pieter created himself (7).
 *
 * Pieter is not in raadsleden. In his object list he sees 2, 4, 5, 6 and his
 * own 7, and the list API's total says five; opening 1 or 3 by its link shows
 * nothing of it. Jan is in raadsleden and lists all seven; he opens 1 and
 * reads its ground as typed. The administrator lists all seven too.
 *
 * Two more schemas in the same register: `kapot` declares a clearance tier
 * that is not among its tiers (an invalid block), `open` declares no block at
 * all. Each holds a record with a tier value and one without. Pieter lists
 * only the untiered `kapot` record (the invalid block fails closed) and both
 * `open` records (no block, no change).
 *
 * WHAT THIS PROVES THAT THE UNIT SUITES CANNOT. MagicRbacConfidentialityTest
 * and ConfidentialityRuleTest check the SQL term and the rule on fixtures;
 * whether the object list a person actually sees, its count and the detail
 * pane honour clearance, release, owner and tier inheritance on one real
 * magic table is only visible here.
 *
 * HERMETIC. It creates its own users, group, register, schema and objects.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const PASSWORD = 'Vertrouwelijk-2026-raad'
const PIETER = `e2e-pieter-${RUN}`
const JAN = `e2e-jan-${RUN}`
const RAAD = `e2e-raadsleden-${RUN}`
const REGISTER = `e2e-raad-${RUN}`
const SCHEMA = `e2e-besluit-${RUN}`
const BROKEN = `e2e-kapot-${RUN}`
const PLAIN = `e2e-open-${RUN}`

test.use({ viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial', timeout: 240_000 })

let admin: APIRequestContext
let schemaId = 0
let registerId = 0
const schemaIds: Record<string, number> = {}
const ids: Record<string, string> = {}

/**
 * An API context signed in as a user.
 *
 * @param user The user.
 * @param password The password.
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
 * Create a decision and remember its id by title.
 *
 * @param as Who creates it.
 * @param data The decision.
 */
async function decision(
	as: APIRequestContext,
	data: Record<string, unknown>,
	schema = schemaId,
): Promise<void> {
	const answer = await as.post(`${API}/objects/${registerId}/${schema}`, { data })
	expect(answer.status(), await answer.text()).toBeLessThan(300)
	ids[String(data.titel)] = String((await answer.json())['@self'].id)
}

/**
 * A page signed in as a user. The suite's default context carries the
 * administrator's Basic credentials, so this one carries the user's own.
 *
 * @param browser The browser.
 * @param user The user.
 * @param password The password.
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
 * Open a decision by its link and return the object list beside it.
 *
 * @param page The page.
 * @param title The decision whose link is opened.
 */
async function openDecision(
	page: Page,
	title: string,
	schema = SCHEMA,
): Promise<void> {
	await page.goto(
		`/index.php/apps/openregister/objects/${REGISTER}/${schema}/${ids[title]}`,
		{ waitUntil: 'domcontentloaded' },
	)
}

/**
 * The decisions the object list beside the detail pane shows, by title.
 *
 * @param page The page.
 * @param expected How many rows to wait for.
 */
async function listedTitles(page: Page, expected: number): Promise<string[]> {
	const list = page
		.locator('.app-content-list, [class*="app-content-list"]')
		.first()
	const byId = Object.fromEntries(
		Object.entries(ids).map(([title, id]) => [id, title]),
	)
	await expect
		.poll(
			async () => {
				const text = await list.innerText().catch(() => '')
				return Object.keys(byId).filter((id) => text.includes(id)).length
			},
			{ timeout: 60_000 },
		)
		.toBe(expected)
	const text = await list.innerText()
	return Object.keys(byId)
		.filter((id) => text.includes(id))
		.map((id) => byId[id])
		.sort()
}

test.beforeAll(async () => {
	admin = await apiAs(ADMIN, ADMIN_PASS)
	expect(
		(
			await admin.post('/ocs/v2.php/cloud/groups', { form: { groupid: RAAD } })
		).ok(),
	).toBeTruthy()
	for (const user of [PIETER, JAN]) {
		const added = await admin.post('/ocs/v2.php/cloud/users', {
			form: { userid: user, password: PASSWORD },
		})
		expect(added.ok(), await added.text()).toBeTruthy()
	}
	expect(
		(
			await admin.post(`/ocs/v2.php/cloud/users/${JAN}/groups`, {
				form: { groupid: RAAD },
			})
		).ok(),
	).toBeTruthy()

	const schema = await admin.post(`${API}/schemas`, {
		data: {
			title: `e2e besluit ${RUN}`,
			slug: SCHEMA,
			properties: {
				titel: { type: 'string' },
				confidentialityTier: { type: 'string' },
				confidentialityGround: { type: 'string' },
				confidentialityReleaseUntil: { type: 'string', format: 'date-time' },
			},
			'x-openregister-confidentiality': {
				tiers: ['public', 'internal', 'confidential'],
				tierProperty: 'confidentialityTier',
				groundProperty: 'confidentialityGround',
				releaseAtProperty: 'confidentialityReleaseUntil',
				clearance: { confidential: RAAD },
			},
		},
	})
	expect(schema.status(), await schema.text()).toBeLessThan(300)
	schemaId = Number((await schema.json()).id)
	const tiered = {
		titel: { type: 'string' },
		confidentialityTier: { type: 'string' },
	}
	for (const [slug, block] of [
		[
			BROKEN,
			{
				tiers: ['public', 'confidential'],
				tierProperty: 'confidentialityTier',
				clearance: { geheim: RAAD },
			},
		],
		[PLAIN, null],
	] as Array<[string, Record<string, unknown> | null]>) {
		const other = await admin.post(`${API}/schemas`, {
			data: {
				title: slug,
				slug,
				properties: tiered,
				...(block ? { 'x-openregister-confidentiality': block } : {}),
			},
		})
		expect(other.status(), await other.text()).toBeLessThan(300)
		schemaIds[slug] = Number((await other.json()).id)
	}
	const register = await admin.post(`${API}/registers`, {
		data: {
			title: `e2e raad ${RUN}`,
			slug: REGISTER,
			schemas: [schemaId, schemaIds[BROKEN], schemaIds[PLAIN]],
		},
	})
	expect(register.status(), await register.text()).toBeLessThan(300)
	registerId = Number((await register.json()).id)

	const past = new Date(Date.now() - 30 * 86_400_000).toISOString()
	const future = new Date(Date.now() + 365 * 86_400_000).toISOString()
	await decision(admin, {
		titel: 'besluit-1',
		confidentialityTier: 'confidential',
		confidentialityGround: 'Gemeentewet art. 25 (geheimhouding)',
	})
	await decision(admin, {
		titel: 'besluit-2',
		confidentialityTier: 'confidential',
		confidentialityReleaseUntil: past,
	})
	await decision(admin, {
		titel: 'besluit-3',
		confidentialityTier: 'confidential',
		confidentialityReleaseUntil: future,
	})
	await decision(admin, { titel: 'besluit-4' })
	await decision(admin, { titel: 'besluit-5', confidentialityTier: 'internal' })
	await decision(admin, {
		titel: 'besluit-6',
		confidentialityTier: 'staatsgeheim',
	})
	const pieter = await apiAs(PIETER, PASSWORD)
	await decision(pieter, {
		titel: 'besluit-7',
		confidentialityTier: 'confidential',
	})
	await pieter.dispose()
	await decision(
		admin,
		{ titel: 'kapot-met', confidentialityTier: 'confidential' },
		schemaIds[BROKEN],
	)
	await decision(admin, { titel: 'kapot-zonder' }, schemaIds[BROKEN])
	await decision(
		admin,
		{ titel: 'open-met', confidentialityTier: 'confidential' },
		schemaIds[PLAIN],
	)
	await decision(admin, { titel: 'open-zonder' }, schemaIds[PLAIN])
})

test.afterAll(async () => {
	for (const id of [schemaId, ...Object.values(schemaIds)]) {
		if (id > 0) {
			await admin.delete(`${API}/schemas/${id}?force=true`)
		}
	}
	if (registerId > 0) {
		await admin.delete(`${API}/registers/${registerId}?force=true`)
	}
	for (const user of [PIETER, JAN]) {
		await admin.delete(`/ocs/v2.php/cloud/users/${user}`)
	}
	await admin.delete(`/ocs/v2.php/cloud/groups/${RAAD}`)
	await admin.dispose()
})

test('a user without clearance lists only the released, public, internal, unknown-tier and own decisions', async ({
	browser,
}) => {
	const page = await signedIn(browser, PIETER, PASSWORD)
	await openDecision(page, 'besluit-4')
	await expect(page.locator('#content').getByText('"besluit-4"')).toBeVisible({
		timeout: 60_000,
	})

	expect(await listedTitles(page, 5)).toEqual([
		'besluit-2',
		'besluit-4',
		'besluit-5',
		'besluit-6',
		'besluit-7',
	])

	// The list's count is taken in the query: five, not seven.
	const listed = await page.request.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=2`,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	expect(listed.ok(), await listed.text()).toBeTruthy()
	const body = await listed.json()
	expect(body.total).toBe(5)
	expect(body.results).toHaveLength(2)

	// Opening a confidential, unreleased decision by its link shows nothing of it.
	for (const hidden of ['besluit-1', 'besluit-3']) {
		const answered = page.waitForResponse(
			(response) => {
				const path = new URL(response.url()).pathname
				return path.includes('/api/') && path.endsWith(`/${ids[hidden]}`)
			},
			{ timeout: 60_000 },
		)
		await openDecision(page, hidden)
		expect((await answered).status()).toBe(404)
		await expect(page.getByText('No object selected')).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.locator('#content')).not.toContainText(`"${hidden}"`)
		await expect(page.locator('#content')).not.toContainText(
			'Gemeentewet art. 25',
		)
	}

	// The released one opens.
	await openDecision(page, 'besluit-2')
	await expect(page.locator('#content').getByText('"besluit-2"')).toBeVisible({
		timeout: 60_000,
	})
	await page.context().close()
})

test('a user in the clearance group lists every decision and reads the legal ground as typed', async ({
	browser,
}) => {
	const page = await signedIn(browser, JAN, PASSWORD)
	await openDecision(page, 'besluit-1')
	const detail = page.locator('#content')
	await expect(detail.getByText('"besluit-1"')).toBeVisible({ timeout: 60_000 })
	await expect(
		detail.getByText('"Gemeentewet art. 25 (geheimhouding)"'),
	).toBeVisible()

	expect(await listedTitles(page, 7)).toEqual([
		'besluit-1',
		'besluit-2',
		'besluit-3',
		'besluit-4',
		'besluit-5',
		'besluit-6',
		'besluit-7',
	])
	await page.context().close()
})

test('the administrator lists every decision regardless of clearance', async ({
	browser,
}) => {
	const page = await signedIn(browser, ADMIN, ADMIN_PASS)
	await openDecision(page, 'besluit-3')
	await expect(page.locator('#content').getByText('"besluit-3"')).toBeVisible({
		timeout: 60_000,
	})
	expect(await listedTitles(page, 7)).toHaveLength(7)
	await page.context().close()
})

test('an invalid block hides every tiered record, and a schema without a block is untouched', async ({
	browser,
}) => {
	const page = await signedIn(browser, PIETER, PASSWORD)

	// The invalid block fails closed: the tiered record is gone, the untiered one stays.
	await openDecision(page, 'kapot-zonder', BROKEN)
	await expect(page.locator('#content').getByText('"kapot-zonder"')).toBeVisible({
		timeout: 60_000,
	})
	expect(await listedTitles(page, 1)).toEqual(['kapot-zonder'])
	const answered = page.waitForResponse(
		(response) => {
			const path = new URL(response.url()).pathname
			return path.includes('/api/') && path.endsWith(`/${ids['kapot-met']}`)
		},
		{ timeout: 60_000 },
	)
	await openDecision(page, 'kapot-met', BROKEN)
	expect((await answered).status()).toBe(404)
	await expect(page.getByText('No object selected')).toBeVisible({
		timeout: 60_000,
	})

	// Without a block a tier value means nothing: both records are listed and open.
	await openDecision(page, 'open-met', PLAIN)
	await expect(page.locator('#content').getByText('"open-met"')).toBeVisible({
		timeout: 60_000,
	})
	expect(await listedTitles(page, 2)).toEqual(['open-met', 'open-zonder'])
	await page.context().close()
})
