/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * INTEGRATION-REGISTRY: A NOTE CAN ONLY BE EDITED BY ITS AUTHOR.
 *
 * Two ordinary accounts, `alice` and `bob` (created for this run, neither an
 * administrator nor the object's manager), may both read and update one
 * object, so both see its internal notes. Alice
 * puts a note on it. Bob's edit of that note is refused and leaves the text
 * as Alice wrote it; Alice's own edit is saved and read back. The code's
 * refusal also lets "someone who manages this object" edit, which is why
 * neither account here is the administrator.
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
const ALICE = `alice${RUN}`
const BOB = `bob${RUN}`
const PASS = `Rd-${RUN}-4711-xQ`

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
let alice: APIRequestContext
let bob: APIRequestContext
let registerId = ''
let schemaId = ''
let objectId = ''

test.describe('integration-registry: a note can only be edited by its author', () => {
	test.setTimeout(90_000)

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Dossier ${RUN}`,
				slug: `dossier-${RUN}`,
				properties: { titel: { type: 'string', title: 'Titel' } },
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = String((await schema.json()).id)
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Dossiers ${RUN}`,
				slug: `dossiers-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)
		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Bouwvergunning' },
		})
		expect(object.status(), await object.text()).toBeLessThan(300)
		const body = await object.json()
		objectId = String(body?.['@self']?.id ?? body?.id)

		for (const user of [ALICE, BOB]) {
			const made = await admin.post('/ocs/v1.php/cloud/users', {
				form: { userid: user, password: PASS },
			})
			expect(made.status(), await made.text()).toBe(200)
		}
		alice = await contextFor(ALICE, PASS)
		bob = await contextFor(BOB, PASS)
	})

	test.afterAll(async () => {
		await alice?.dispose()
		await bob?.dispose()
		if (admin === undefined) {
			return
		}
		if (objectId !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		for (const user of [ALICE, BOB]) {
			await admin.delete(`/ocs/v1.php/cloud/users/${user}`)
		}
		await admin.dispose()
	})

	/**
	 * @e2e integration-registry::a-note-can-only-be-edited-by-its-author
	 */
	test("bob's edit is refused and alice's own edit is saved", async () => {
		const notes = `${API}/objects/${registerId}/${schemaId}/${objectId}/notes`
		const created = await alice.post(notes, {
			data: { message: 'Aanvrager gebeld' },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const note = await created.json()
		expect(note.actorId).toBe(ALICE)

		const refused = await bob.put(`${notes}/${note.id}`, {
			data: { message: 'Overschreven door bob' },
		})
		expect(refused.status(), await refused.text()).toBe(403)

		const afterBob = await alice.get(notes)
		expect(afterBob.status(), await afterBob.text()).toBe(200)
		const unchanged = ((await afterBob.json()).results ?? []).find(
			(row: Record<string, unknown>) => String(row.id) === String(note.id),
		)
		expect(unchanged?.message, 'bob changed nothing').toBe('Aanvrager gebeld')

		const edited = await alice.put(`${notes}/${note.id}`, {
			data: { message: 'Aanvrager teruggebeld' },
		})
		expect(edited.status(), await edited.text()).toBe(200)

		const afterAlice = await alice.get(notes)
		const saved = ((await afterAlice.json()).results ?? []).find(
			(row: Record<string, unknown>) => String(row.id) === String(note.id),
		)
		expect(saved?.message, "alice's edit is saved").toBe('Aanvrager teruggebeld')
	})
})
