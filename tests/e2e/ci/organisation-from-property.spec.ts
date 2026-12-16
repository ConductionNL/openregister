import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN OBJECT MADE IN THE FORM BELONGS TO THE ORGANISATION ITS PROPERTY NAMES.
 *
 * Change `object-organisation-from-a-property`, task 1.3 (REQ-OOP-001): a
 * schema declares `x-openregister-organisation.fromProperty: organization`. A
 * member of two organisations opens the Add Object form, names the second
 * organisation in `organization` and creates the object. A user of only the
 * first organisation does not find it; a user of only the second does. The
 * Newman collection `openregister-organisation-from-property` covers the same
 * rule and its refusals through the API.
 *
 * HERMETIC BY CONSTRUCTION. The admin creates the three accounts (OCS
 * provisioning API), two organisations, the schema and the register, and
 * removes them afterwards. The form is reached through a seed object's deep
 * link, which primes the register and schema the form is for.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const PASS = `Oop-Pass-${RUN}-x`
const BOTH = `oop-both-${RUN}`
const ONLY_A = `oop-a-${RUN}`
const ONLY_B = `oop-b-${RUN}`
const TITLE = `Publicatie via het formulier ${RUN}`

/** Build an API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** Close the first-run dialogs that can cover the page. */
async function dismissDialogs(page: Page): Promise<void> {
	for (const name of ['Close', 'Cancel']) {
		const button = page
			.getByRole('dialog')
			.getByRole('button', { name, exact: true })
		if (await button.count()) {
			await button.first().click()
		}
	}
}

test.describe('object-organisation-from-a-property: the form names the organisation', () => {
	let admin: APIRequestContext
	const orgs: Record<'a' | 'b', string> = { a: '', b: '' }
	let registerId = ''
	let schemaId = ''
	let seedId = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		for (const user of [BOTH, ONLY_A, ONLY_B]) {
			const res = await admin.post('/ocs/v1.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(
				(await res.json()).ocs.meta.statuscode,
				`account ${user} not created`,
			).toBe(100)
		}

		for (const key of ['a', 'b'] as const) {
			const res = await admin.post(`${API}/organisations`, {
				data: { name: `Organisatie ${key.toUpperCase()} ${RUN}` },
			})
			expect(
				res.ok(),
				`organisation create failed: ${await res.text()}`,
			).toBeTruthy()
			orgs[key] = (await res.json()).organisation.uuid
		}

		for (const [user, key] of [
			[BOTH, 'a'],
			[BOTH, 'b'],
			[ONLY_A, 'a'],
			[ONLY_B, 'b'],
		] as const) {
			const res = await admin.post(`${API}/organisations/${orgs[key]}/join`, {
				data: { userId: user },
			})
			expect(res.ok(), `join failed: ${await res.text()}`).toBeTruthy()
		}

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `Organisatie uit een eigenschap ${RUN}`,
				slug: `oop-${RUN}`,
				properties: {
					title: { type: 'string' },
					organization: { type: 'string' },
				},
				configuration: {
					'x-openregister-organisation': { fromProperty: 'organization' },
				},
				authorization: {
					create: [`user:${BOTH}`],
					read: [`user:${BOTH}`, `user:${ONLY_A}`, `user:${ONLY_B}`],
					update: [`user:${BOTH}`],
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `Organisatie uit een eigenschap ${RUN}`,
				slug: `oop-reg-${RUN}`,
			},
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)
		const own = await admin.patch(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schemaId)] },
		})
		expect(
			own.ok(),
			`attaching the schema failed: ${await own.text()}`,
		).toBeTruthy()

		// A seed object in the first organisation: its deep link opens the list the form belongs to.
		const both = await contextFor(BOTH, PASS)
		const seed = await both.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Startpunt ${RUN}`, organization: orgs.a },
		})
		expect(seed.ok(), `seed create failed: ${await seed.text()}`).toBeTruthy()
		seedId = String((await seed.json()).id)
	})

	test.afterAll(async () => {
		if (registerId && schemaId) {
			const list = await admin.get(
				`${API}/objects/${registerId}/${schemaId}`,
				{ params: { _limit: '50' } },
			)
			for (const row of ((await list.json()).results ?? []) as Array<{
				id: string
			}>) {
				await admin.delete(
					`${API}/objects/${registerId}/${schemaId}/${row.id}`,
				)
			}
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		for (const user of [BOTH, ONLY_A, ONLY_B]) {
			await admin.delete(`/ocs/v1.php/cloud/users/${user}?format=json`)
		}
	})

	test('created in the form, it is found by a user of the second organisation only', async ({
		browser,
	}) => {
		test.setTimeout(120000)
		// The config's admin Authorization header would ride on this context too: replace it with the member's.
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${BOTH}:${PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})
		const page = await context.newPage()

		await page.goto(
			`${BASE}/index.php/apps/openregister/objects/${registerId}/${schemaId}/${seedId}`,
		)
		await expect(page.getByRole('heading', { name: seedId })).toBeVisible({
			timeout: 30000,
		})
		await dismissDialogs(page)

		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Add Object' }).click()
		const form = page.getByRole('dialog', { name: 'Add Object' })
		await expect(form.getByText('organization', { exact: true })).toBeVisible()

		for (const [property, value] of [
			['title', TITLE],
			['organization', orgs.b],
		] as const) {
			await form.getByText(property, { exact: true }).click()
			const input = form.locator('input:visible, textarea:visible').first()
			await input.fill(value)
			await input.press('Tab')
		}

		const created = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& res.url().includes(`/objects/${registerId}/${schemaId}`),
		)
		await form.getByRole('button', { name: 'Create' }).click()
		const response = await created
		expect(response.status(), await response.text()).toBeLessThan(300)
		const body = await response.json()
		const objectId = String(body.id)
		expect(body['@self'].organisation).toBe(orgs.b)
		await context.close()

		const onlyA = await contextFor(ONLY_A, PASS)
		expect(
			(
				await onlyA.get(
					`${API}/objects/${registerId}/${schemaId}/${objectId}`,
				)
			).status(),
		).toBe(404)
		const listA = await onlyA.get(`${API}/objects/${registerId}/${schemaId}`)
		expect(listA.status(), await listA.text()).toBe(200)
		expect(
			((await listA.json()).results ?? []).map((r: { id: string }) => r.id),
		).not.toContain(objectId)

		const onlyB = await contextFor(ONLY_B, PASS)
		const readB = await onlyB.get(
			`${API}/objects/${registerId}/${schemaId}/${objectId}`,
		)
		expect(readB.status(), await readB.text()).toBe(200)
		expect((await readB.json()).title).toBe(TITLE)
	})
})
