/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OBJECTS-CRUD: THE TWO REFUSALS OF THE REST COLLECTION.
 *
 * Every schema is served as a REST collection (objects-crud, REQ-RAT-001).
 * Two of that requirement's scenarios are refusals, and a refusal is only
 * proven when the store is read back afterwards: a 400 that still wrote the
 * row, or a 403 that still deleted it, would pass a status-only check.
 *
 *   - a create that leaves out a required field is answered 400, the message
 *     names the field, and the collection is still empty;
 *   - a delete by a caller outside the schema's `delete` group is answered
 *     403 and the object can still be read.
 *
 * The caller without rights is a real Nextcloud account created for this run
 * (not a mocked identity), so the refusal is the one RBAC gives an ordinary
 * signed-in user. Every entity carries the run id and is removed in afterAll.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Array.from(
	{ length: 8 },
	() => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)],
).join('')
const OUTSIDER = `outsider${RUN}`
const PASS = `Rd-${RUN}-4711-xQ`
const GROUP = `beheer${RUN}`

/**
 * A request context signed in as one account over Basic auth.
 *
 * @param {string} user     The login name.
 * @param {string} password The password.
 * @return {Promise<APIRequestContext>} The context.
 */
function contextFor(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

let admin: APIRequestContext
let outsider: APIRequestContext
let registerId = ''
const schemaIds: string[] = []

/**
 * Create a schema in the run's register and remember it for cleanup.
 *
 * @param {string}                  slug  The schema slug suffix.
 * @param {Record<string, unknown>} extra Extra schema fields.
 * @return {Promise<string>} The schema id.
 */
async function seedSchema(
	slug: string,
	extra: Record<string, unknown>,
): Promise<string> {
	const res = await admin.post(`${API}/schemas`, {
		data: {
			title: `${slug} ${RUN}`,
			slug: `${slug}-${RUN}`,
			...extra,
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const id = String((await res.json()).id)
	schemaIds.push(id)
	return id
}

test.describe.configure({ mode: 'serial' })

test.describe('objects-crud: the REST collection refuses and leaves the store as it was', () => {
	test.setTimeout(90_000)

	let meldingId = ''
	let guardedId = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		meldingId = await seedSchema('melding', {
			properties: {
				omschrijving: { type: 'string', title: 'Omschrijving' },
				locatie: { type: 'string', title: 'Locatie' },
			},
			required: ['omschrijving'],
		})
		guardedId = await seedSchema('boom', {
			properties: {
				soort: { type: 'string', title: 'Soort' },
			},
			authorization: {
				read: ['authenticated'],
				create: ['authenticated'],
				update: ['authenticated'],
				delete: [GROUP],
			},
		})

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: `meldingen-${RUN}`,
				schemas: [Number(meldingId), Number(guardedId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		const group = await admin.post('/ocs/v1.php/cloud/groups', {
			form: { groupid: GROUP },
		})
		expect(group.status(), await group.text()).toBe(200)
		const user = await admin.post('/ocs/v1.php/cloud/users', {
			form: { userid: OUTSIDER, password: PASS },
		})
		expect(user.status(), await user.text()).toBe(200)
		outsider = await contextFor(OUTSIDER, PASS)
	})

	test.afterAll(async () => {
		await outsider?.dispose()
		if (admin === undefined) {
			return
		}
		for (const schemaId of schemaIds) {
			const list = await admin.get(`${API}/objects/${registerId}/${schemaId}`)
			if (list.ok()) {
				for (const row of (await list.json()).results ?? []) {
					const id = row?.['@self']?.id ?? row?.id
					await admin.delete(
						`${API}/objects/${registerId}/${schemaId}/${id}`,
					)
				}
			}
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const schemaId of schemaIds) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.delete(`/ocs/v1.php/cloud/users/${OUTSIDER}`)
		await admin.delete(`/ocs/v1.php/cloud/groups/${GROUP}`)
		await admin.dispose()
	})

	/**
	 * @e2e objects-crud::a-required-field-is-missing
	 */
	test('a create without a required field is 400, names the field and stores nothing', async () => {
		const res = await admin.post(`${API}/objects/${registerId}/${meldingId}`, {
			data: { locatie: 'Marktplein 1' },
		})
		const text = await res.text()

		expect(res.status(), text).toBe(400)
		expect(text).toContain('omschrijving')
		expect(text.toLowerCase()).toContain('required')

		const list = await admin.get(`${API}/objects/${registerId}/${meldingId}`)
		expect(list.status(), await list.text()).toBe(200)
		const body = await list.json()
		expect(body.results ?? []).toHaveLength(0)
		expect(body.total ?? 0).toBe(0)
	})

	/**
	 * @e2e objects-crud::a-caller-without-rights-is-refused
	 */
	test('a delete by a caller outside the delete group is 403 and the object stays', async () => {
		const created = await admin.post(
			`${API}/objects/${registerId}/${guardedId}`,
			{
				data: { soort: 'eik' },
			},
		)
		expect(created.status(), await created.text()).toBeLessThan(300)
		const createdBody = await created.json()
		const objectId = String(createdBody?.['@self']?.id ?? createdBody?.id)

		const refused = await outsider.delete(
			`${API}/objects/${registerId}/${guardedId}/${objectId}`,
		)
		expect(refused.status(), await refused.text()).toBe(403)

		const after = await admin.get(
			`${API}/objects/${registerId}/${guardedId}/${objectId}`,
		)
		expect(after.status(), await after.text()).toBe(200)
		expect((await after.json()).soort).toBe('eik')
	})
})
