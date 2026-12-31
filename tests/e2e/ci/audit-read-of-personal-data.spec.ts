/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AUDIT TRAIL: A READ OF PERSONAL DATA IS LOGGED, BY UUID ONLY.
 *
 * audit-trail-immutable, "Sensitive data reads MUST be audited". OpenRegister
 * logs every user-facing read of an object as a `read` row (ReadHistoryService
 * ::registerAuditRead, written when the request ends), so a schema holding
 * personal data needs no extra marker to get one; this spec gives the schema a
 * BSN and a name anyway, so the row can be searched for them.
 *
 * An ordinary signed-in account (`medewerker`, created for this run) reads one
 * inwoner. The administrator then reads that object's audit trail and finds a
 * `read` row by the medewerker that names the object by UUID and carries none
 * of the inwoner's values: not the name, not the BSN.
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
const MEDEWERKER = `medewerker${RUN}`
const PASS = `Rd-${RUN}-4711-xQ`
const NAME = `Jansen-${RUN}`
const BSN = '999993653'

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
let medewerker: APIRequestContext
let registerId = ''
let schemaId = ''
let inwonerId = ''

test.describe('audit-trail-immutable: a read of personal data', () => {
	test.setTimeout(90_000)

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Inwoners ${RUN}`,
				slug: `inwoners-${RUN}`,
				properties: {
					naam: { type: 'string', title: 'Naam' },
					bsn: { type: 'string', title: 'BSN' },
				},
				authorization: { read: ['authenticated'] },
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Basisregistratie ${RUN}`,
				slug: `basisregistratie-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		const inwoner = await admin.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{
				data: { naam: NAME, bsn: BSN },
			},
		)
		expect(inwoner.status(), await inwoner.text()).toBeLessThan(300)
		const body = await inwoner.json()
		inwonerId = String(body?.['@self']?.id ?? body?.id)

		const user = await admin.post('/ocs/v1.php/cloud/users', {
			form: { userid: MEDEWERKER, password: PASS },
		})
		expect(user.status(), await user.text()).toBe(200)
		medewerker = await contextFor(MEDEWERKER, PASS)
	})

	test.afterAll(async () => {
		await medewerker?.dispose()
		if (admin === undefined) {
			return
		}
		if (inwonerId !== '') {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${inwonerId}`,
			)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.delete(`/ocs/v1.php/cloud/users/${MEDEWERKER}`)
		await admin.dispose()
	})

	/**
	 * @e2e audit-trail-immutable::log-read-of-personal-data
	 */
	test('the medewerker read is a read row naming the uuid and none of the values', async () => {
		const read = await medewerker.get(
			`${API}/objects/${registerId}/${schemaId}/${inwonerId}`,
		)
		expect(read.status(), await read.text()).toBe(200)
		expect(
			(await read.json()).bsn,
			'the medewerker really saw the inwoner',
		).toBe(BSN)

		const trail = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${inwonerId}/audit-trails?_limit=100`,
		)
		expect(trail.status(), await trail.text()).toBe(200)
		const body = await trail.json()
		const rows = (body.results ?? body) as Array<Record<string, unknown>>
		const reads = rows.filter(
			(row) => row.action === 'read' && row.user === MEDEWERKER,
		)
		expect(reads, 'one read row by the medewerker').toHaveLength(1)

		const row = reads[0]
		expect(row.objectUuid).toBe(inwonerId)
		const serialised = JSON.stringify(row)
		expect(serialised, 'the row holds no name').not.toContain(NAME)
		expect(serialised, 'the row holds no BSN').not.toContain(BSN)
	})
})
