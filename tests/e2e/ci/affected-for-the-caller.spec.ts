/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO ELSE IS AFFECTED IS ANSWERED FOR THE CALLER.
 *
 * relations-that-travel-and-what-they-expose task 1.4b. A `melding` points at an
 * `adres` (readable by administrators only) and at a follow-up `melding`
 * (readable by every signed-in user). `GET .../affected` on the melding lists
 * both for the administrator. For e2e-other the walk loads the address through
 * the object stack, it arrives unresolved, and the answer leaves it out: no node
 * and no path names it. The follow-up melding is still listed.
 *
 * Uses the seeded account e2e-other (tests/e2e/ci/seed.sh). SELF-CLEANING.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const SEEDED_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

/** An API context signed in as one user, without a session cookie that would override it. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe('the affected set is evaluated for the caller', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let other: APIRequestContext
	let registerId = ''
	const schemaIds: string[] = []
	const created: Array<[string, string]> = []
	let address = ''
	let followUp = ''
	let melding = ''

	/** Create a schema and remember it. */
	async function schema(data: Record<string, unknown>): Promise<string> {
		const res = await admin.post(`${API}/schemas`, { data })
		expect(res.ok(), await res.text()).toBe(true)
		const id = String((await res.json()).id)
		schemaIds.push(id)
		return id
	}

	/** Create an object and remember it for cleanup. */
	async function create(
		schemaId: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const res = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data,
		})
		expect(res.status(), await res.text()).toBe(201)
		const id = (await res.json())['@self'].id
		created.push([schemaId, id])
		return id
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		other = await contextFor('e2e-other', SEEDED_PASS)

		const adres = await schema({
			title: `Adres ${RUN}`,
			slug: `adres${RUN}`,
			properties: { straat: { type: 'string' } },
			authorization: { read: ['admin'] },
		})
		const meldingSchema = await schema({
			title: `Melding ${RUN}`,
			slug: `melding${RUN}`,
			properties: {
				titel: { type: 'string' },
				adres: { type: 'string', format: 'uuid', $ref: `adres${RUN}` },
				vervolg: { type: 'string', format: 'uuid', $ref: `melding${RUN}` },
			},
			authorization: { read: ['authenticated'] },
		})
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Affected ${RUN}`,
				slug: `affected${RUN}`,
				schemas: [Number(adres), Number(meldingSchema)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		address = await create(adres, { straat: 'Kerkstraat 1' })
		followUp = await create(meldingSchema, { titel: 'Vervolg' })
		melding = await create(meldingSchema, {
			titel: 'Stoeptegel',
			adres: address,
			vervolg: followUp,
		})
	})

	test.afterAll(async () => {
		for (const [schemaId, id] of created.reverse()) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${id}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const id of schemaIds) {
			await admin.delete(`${API}/schemas/${id}`)
		}
		await Promise.all([admin.dispose(), other.dispose()])
	})

	// @e2e relations-that-travel-and-what-they-expose::an-unreadable-node-is-left-out
	test('a node the caller may not read is left out, with every path through it', async () => {
		const meldingSchema = schemaIds[1]
		const url = `${API}/objects/${registerId}/${meldingSchema}/${melding}/affected`

		const asAdmin = await admin.get(url)
		expect(asAdmin.status(), await asAdmin.text()).toBe(200)
		const adminUuids = (await asAdmin.json()).objects.map(
			(node: { uuid: string }) => node.uuid,
		)
		expect(
			adminUuids,
			'the administrator is told about the address and the follow-up',
		).toEqual(expect.arrayContaining([address, followUp]))

		const asOther = await other.get(url)
		expect(asOther.status(), await asOther.text()).toBe(200)
		const body = await asOther.json()
		const otherUuids = body.objects.map((node: { uuid: string }) => node.uuid)
		expect(otherUuids, 'the follow-up is still listed').toContain(followUp)
		expect(otherUuids, 'the address is left out').not.toContain(address)
		expect(JSON.stringify(body), 'no path names the address').not.toContain(
			address,
		)
	})
})
