import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * grants-that-follow-a-slot-a-relation-or-a-reason 6.5: break glass taken
 * with a reason, used, and expired.
 *
 * A schema whose read rule leaves an ordinary user out declares
 * `x-openregister-break-glass` (read, one minute, the administrator told).
 * The user is refused; a take without a reason is refused; a take with one
 * opens the record for reading only; the take and the read land on the
 * chained audit trail; after the minute the record is closed again.
 *
 * Takes a little over a minute, because the shortest period worth declaring
 * is one minute and the spec waits it out.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const USER = `bg-dienst-${RUN}`
const PASS = `Nood-${RUN}-wachtwoord!`

/** An API context for one account. */
async function as(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('break glass: taken with a reason, used, and expired', () => {
	test.setTimeout(180_000)

	let admin: APIRequestContext
	let user: APIRequestContext
	let registerId = 0
	let schemaId = 0
	let uuid = ''
	let object = ''

	test.beforeAll(async () => {
		admin = await as(ADMIN, ADMIN_PASS)
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: USER, password: PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
		user = await as(USER, PASS)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `bg dossier ${RUN}`,
				slug: `bg-dossier-${RUN}`,
				properties: { titel: { type: 'string' } },
				authorization: {
					read: ['admin'],
					create: ['admin'],
					update: ['admin'],
					delete: ['admin'],
				},
				configuration: {
					'x-openregister-break-glass': {
						verbs: ['read'],
						maxDuration: 'PT1M',
						notify: { users: [ADMIN] },
					},
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = Number((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: { title: `bg ${RUN}`, slug: `bg-${RUN}`, schemas: [schemaId] },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = Number((await register.json()).id)

		const created = await admin.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{ data: { titel: `Dossier ${RUN}` } },
		)
		expect(created.ok(), await created.text()).toBeTruthy()
		uuid = (await created.json()).id
		object = `${API}/objects/${registerId}/${schemaId}/${uuid}`
	})

	test.afterAll(async () => {
		await admin.delete(object).catch(() => undefined)
		await admin.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		await user.dispose()
		await admin
			.delete(`/ocs/v2.php/cloud/users/${USER}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	test('without break glass the user is refused', async () => {
		const res = await user.get(object)
		expect([403, 404], await res.text()).toContain(res.status())
	})

	test('a take without a reason is refused and grants nothing', async () => {
		const res = await user.post(`${object}/break-glass`, { data: {} })
		expect(res.status(), await res.text()).toBe(400)
		const read = await user.get(object)
		expect([403, 404]).toContain(read.status())
	})

	test('a take with a reason opens the record for reading only, on the audit trail', async () => {
		const take = await user.post(`${object}/break-glass`, {
			data: { reason: `Spoedverzoek ${RUN}` },
		})
		expect(take.status(), await take.text()).toBe(201)

		const read = await user.get(object)
		expect(read.status(), await read.text()).toBe(200)
		expect((await read.json()).titel).toBe(`Dossier ${RUN}`)

		const write = await user.put(object, { data: { titel: 'gewijzigd' } })
		expect([403, 404], await write.text()).toContain(write.status())

		const trail = await admin.get(`${object}/audit-trails?_limit=100`)
		expect(trail.ok(), await trail.text()).toBeTruthy()
		const body = JSON.stringify(await trail.json())
		expect(body, 'the take is on the audit trail').toContain('break_glass.taken')
		expect(body, 'the reason is on the audit trail').toContain(
			`Spoedverzoek ${RUN}`,
		)
		expect(body, 'the read made under it is on the audit trail').toContain(
			'break_glass.used',
		)
	})

	test('after its period the record is closed again', async () => {
		await new Promise((resolve) => setTimeout(resolve, 65_000))
		const res = await user.get(object)
		expect([403, 404], await res.text()).toContain(res.status())
	})
})
