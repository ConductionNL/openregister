/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A RESIDENT CORRECTS THEIR OWN REQUEST THROUGH A LINK — end to end.
 *
 * @e2e form-and-journey-registry::a-resident-corrects-their-own-request-through-a-link
 *
 * openspec/changes/or-form-and-journey-registry task 6.3. An access link with
 * the `edit` capability names a journey whose `mode` is `update`. Somebody
 * without an account opens the link's public page, sees the journey's field
 * prefilled with the record's value, changes it and saves. The record then
 * holds the new value, and its audit trail records the change with the link,
 * not a person, as the actor. A field the journey does not declare is refused
 * and keeps its value (REQ-FJR-008).
 *
 * The anonymous browser context and the anonymous API context carry no
 * credentials: if either borrowed the admin's, the spec would prove nothing.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema, record,
 * journey and link, and removes them. It needs no `occ` and no docker.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)
const OLD_PHONE = '0612345678'
const NEW_PHONE = '0687654321'

/** Seven days out: a link needs an end date. */
function inSevenDays(): string {
	return new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString()
}

/** The id an object create answers with. */
function idOf(body: Record<string, unknown>): string {
	const self = (body['@self'] ?? {}) as Record<string, unknown>
	return String(self.id ?? body.id ?? body.uuid ?? '')
}

test.describe.configure({ mode: 'serial' })

test.describe('a form link opens an existing record for change (or-form-and-journey-registry 6.3)', () => {
	let admin: APIRequestContext
	let anon: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectUuid = ''
	let formsRegister = ''
	let journeySchema = ''
	let journeyUuid = ''
	let linkId = 0
	let linkUuid = ''
	let anchor = ''
	let pageUrl = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		anon = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: { Accept: 'application/json' },
		})

		const register = await admin.post(`${API}/registers`, {
			data: { title: `e2e update link ${RUN}`, description: 'e2e' },
		})
		expect(
			register.ok(),
			`register create failed: ${await register.text()}`,
		).toBeTruthy()
		registerId = String((await register.json()).id)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e update link schema ${RUN}`,
				description: 'e2e',
				properties: {
					naam: { type: 'string', title: 'Naam' },
					telefoon: { type: 'string', title: 'Telefoon' },
					status: { type: 'string', title: 'Status' },
				},
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
					delete: ['authenticated'],
				},
			},
		})
		expect(
			schema.ok(),
			`schema create failed: ${await schema.text()}`,
		).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { naam: `Jan ${RUN}`, telefoon: OLD_PHONE, status: 'open' },
		})
		expect(
			object.ok(),
			`object create failed: ${await object.text()}`,
		).toBeTruthy()
		objectUuid = idOf(await object.json())
		expect(objectUuid).not.toBe('')

		// The journey lives in the forms register OpenRegister installs itself.
		const registers = await (
			await admin.get(`${API}/registers?_limit=500`)
		).json()
		const forms = (
			(registers.results ?? registers) as Array<Record<string, unknown>>
		).find((r) => r.slug === 'forms')
		expect(forms, 'the forms register is not installed').toBeTruthy()
		formsRegister = String(forms?.id)
		const schemas = await (await admin.get(`${API}/schemas?_limit=1000`)).json()
		const journey = (
			(schemas.results ?? schemas) as Array<Record<string, unknown>>
		).find((s) => s.slug === 'journey')
		expect(journey, 'the journey schema is not installed').toBeTruthy()
		journeySchema = String(journey?.id)
	})

	test.afterAll(async () => {
		if (linkId > 0) {
			await admin.delete(`${API}/access-links/${linkId}`)
		}
		if (journeyUuid !== '') {
			await admin.delete(
				`${API}/objects/${formsRegister}/${journeySchema}/${journeyUuid}`,
			)
			await admin.delete(`${API}/deleted/${journeyUuid}`)
		}
		if (objectUuid !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			)
			await admin.delete(`${API}/deleted/${objectUuid}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		await anon.dispose()
		await admin.dispose()
	})

	test('the administrator mints an edit link that names an update journey', async () => {
		const journey = await admin.post(
			`${API}/objects/${formsRegister}/${journeySchema}`,
			{
				data: {
					title: `e2e change the phone number ${RUN}`,
					mode: 'update',
					access: 'anonymous',
					status: 'published',
					steps: [
						{
							id: 'wijzig',
							type: 'form',
							fields: ['telefoon'],
							writes: [
								{
									register: registerId,
									schema: schemaId,
									mapping: {
										fields: [
											{
												field: 'telefoon',
												property: 'telefoon',
											},
										],
									},
								},
							],
						},
					],
				},
			},
		)
		expect(
			journey.ok(),
			`journey create failed: ${await journey.text()}`,
		).toBeTruthy()
		journeyUuid = idOf(await journey.json())

		const minted = await admin.post(`${API}/access-links`, {
			data: {
				subjectType: 'object',
				subjectId: objectUuid,
				expiresAt: inSevenDays(),
				capabilities: ['read', 'edit'],
				journey: journeyUuid,
				label: `e2e update link ${RUN}`,
			},
		})
		expect(
			minted.status(),
			`the edit link was not minted: ${await minted.text()}`,
		).toBe(201)
		const link = await minted.json()
		expect(link.capabilities).toEqual(expect.arrayContaining(['edit']))
		expect(link.journey).toBe(journeyUuid)
		linkId = Number(link.id)
		linkUuid = String(link.uuid)
		anchor = String(link.anchor)
		pageUrl = new URL(String(link.pageUrl)).pathname
	})

	test('somebody without an account changes the field on the link page', async ({
		browser,
	}) => {
		// A fresh context: no storage state, no credentials.
		const context = await browser.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		try {
			await page.goto(pageUrl, { waitUntil: 'domcontentloaded' })

			const field = page.getByLabel('telefoon')
			await expect(
				field,
				'the link page does not render the journey field',
			).toBeVisible({ timeout: 30_000 })
			await expect(
				field,
				"the field is not prefilled with the record's value",
			).toHaveValue(OLD_PHONE)

			await field.fill(NEW_PHONE)
			const saved = page.waitForResponse(
				(response) =>
					response.request().method() === 'POST'
					&& new URL(response.url()).pathname.endsWith(
						`/public/links/${anchor}/journey`,
					),
				{ timeout: 15_000 },
			)
			await page.getByRole('button', { name: 'Save changes' }).click()
			const response = await saved
			expect(
				response.status(),
				`the change was refused: ${await response.text()}`,
			).toBe(200)
			expect((await response.json()).changed).toEqual(['telefoon'])
			await expect(page.getByText('Updated')).toBeVisible()
		} finally {
			await context.close()
		}

		const stored = await (
			await admin.get(`${API}/objects/${registerId}/${schemaId}/${objectUuid}`)
		).json()
		expect(stored.telefoon, 'the record does not hold the new value').toBe(
			NEW_PHONE,
		)
	})

	test('the audit trail records the change with the link as the actor', async () => {
		const trail = await (
			await admin.get(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}/audit-trails`,
			)
		).json()
		const rows = (trail.results ?? trail) as Array<Record<string, unknown>>
		const edit = rows.find((row) => row.action === 'accesslink.edit')
		expect(
			edit,
			`no accesslink.edit entry: ${JSON.stringify(rows.map((row) => row.action))}`,
		).toBeTruthy()
		expect(edit?.user, 'the change is not attributed to the link').toBe(
			`link:${linkUuid}`,
		)
		const changed = (edit?.changed ?? {}) as Record<string, unknown>
		expect(changed.changed).toEqual(['telefoon'])
		expect(changed.journey).toBe(journeyUuid)

		const update = rows.find((row) => row.action === 'update')
		const diff = (update?.changed ?? {}) as Record<
			string,
			{ old?: unknown; new?: unknown }
		>
		expect(diff.telefoon).toEqual({ old: OLD_PHONE, new: NEW_PHONE })
	})

	test('a field outside the journey is refused and keeps its value', async () => {
		const refused = await anon.post(`${API}/public/links/${anchor}/journey`, {
			data: { answers: { status: 'afgehandeld' } },
		})
		expect(refused.status(), await refused.text()).toBe(422)
		const body = await refused.json()
		expect((body.findings as Array<Record<string, unknown>>)[0]).toMatchObject({
			field: 'status',
			code: 'out-of-journey',
		})

		const stored = await (
			await admin.get(`${API}/objects/${registerId}/${schemaId}/${objectUuid}`)
		).json()
		expect(stored.status).toBe('open')
		expect(stored.telefoon).toBe(NEW_PHONE)
	})
})
