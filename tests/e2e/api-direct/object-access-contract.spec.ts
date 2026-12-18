import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * an-app-declares-object-access-rather-than-guarding-it 5.2: the declared
 * object access contract (design D-1) over HTTP, probed with ordinary
 * authenticated users.
 *
 *   read:   the assignee, or a member of `assignees`
 *   update: the assignee only
 *
 * A stranger is authenticated and still refused, on the single read AND on
 * the list (the two layers must agree), and nobody but the assignee may write.
 * The app writes no guard: the schema's authorization block is the whole of it.
 *
 * Run: npx playwright test --config playwright.flow.config.ts object-access-contract
 *
 * @spec openspec/specs/object-access-contract/spec.md#requirement-additional-object-access-control-is-declared-on-the-schema-not-guarded-in-an-app
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.NEXTCLOUD_ADMIN_USER || 'admin'
const ADMIN_PASS = process.env.NEXTCLOUD_ADMIN_PASSWORD || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const PASS = `Toegang-${RUN}-wachtwoord!`
const ASSIGNEE = `oac-toegewezen-${RUN}`
const MEMBER = `oac-lid-${RUN}`
const STRANGER = `oac-vreemde-${RUN}`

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

test.describe('object access is declared on the schema, not guarded in the app', () => {
	let admin: APIRequestContext
	const users: Record<string, APIRequestContext> = {}
	let registerId = 0
	let schemaId = 0
	let uuid = ''

	test.beforeAll(async () => {
		admin = await as(ADMIN, ADMIN_PASS)
		for (const user of [ASSIGNEE, MEMBER, STRANGER]) {
			const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				data: { userid: user, password: PASS },
			})
			expect(made.ok(), `user ${user}: ${await made.text()}`).toBeTruthy()
			users[user] = await as(user, PASS)
		}

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `oac zaak ${RUN}`,
				slug: `oac-zaak-${RUN}`,
				properties: {
					titel: { type: 'string' },
					assignee: { type: 'string' },
					assignees: { type: 'array', items: { type: 'string' } },
				},
				authorization: {
					read: [
						{ group: 'authenticated', match: { assignee: '$userId' } },
						{
							group: 'authenticated',
							match: { assignees: { $contains: '$userId' } },
						},
					],
					update: [
						{ group: 'authenticated', match: { assignee: '$userId' } },
					],
				},
			},
		})
		expect(schema.ok(), await schema.text()).toBeTruthy()
		schemaId = Number((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: { title: `oac ${RUN}`, slug: `oac-${RUN}`, schemas: [schemaId] },
		})
		expect(register.ok(), await register.text()).toBeTruthy()
		registerId = Number((await register.json()).id)

		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: `Zaak ${RUN}`, assignee: ASSIGNEE, assignees: [MEMBER] },
		})
		expect(object.ok(), await object.text()).toBeTruthy()
		uuid = (await object.json()).id
	})

	test.afterAll(async () => {
		await admin
			.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
			.catch(() => undefined)
		await admin.delete(`${API}/registers/${registerId}`).catch(() => undefined)
		await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
		for (const [user, ctx] of Object.entries(users)) {
			await ctx.dispose()
			await admin
				.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
				.catch(() => undefined)
		}
		await admin.dispose()
	})

	/** Whether one user sees the object in the schema's list. */
	async function listed(user: string): Promise<boolean> {
		const res = await users[user].get(
			`${API}/objects/${registerId}/${schemaId}?_limit=100`,
		)
		if (res.ok() === false) {
			return false
		}
		return ((await res.json()).results ?? []).some(
			(row: { id?: string }) => row.id === uuid,
		)
	}

	test('the assignee reads it, on the single read and in the list', async () => {
		const res = await users[ASSIGNEE].get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		expect(await listed(ASSIGNEE)).toBe(true)
	})

	test('a member of assignees reads it, on the single read and in the list', async () => {
		const res = await users[MEMBER].get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		expect(await listed(MEMBER)).toBe(true)
	})

	test('an ordinary authenticated stranger is refused on both layers', async () => {
		const res = await users[STRANGER].get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect([403, 404], await res.text()).toContain(res.status())
		expect(await listed(STRANGER), 'the list agrees with the single read').toBe(
			false,
		)
	})

	test('only the assignee may change it', async () => {
		const stranger = await users[STRANGER].put(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ data: { titel: 'gewijzigd door vreemde' } },
		)
		expect([403, 404], await stranger.text()).toContain(stranger.status())

		const member = await users[MEMBER].put(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ data: { titel: 'gewijzigd door lid' } },
		)
		expect([403, 404], await member.text()).toContain(member.status())

		const assignee = await users[ASSIGNEE].put(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{
				data: {
					titel: `Bijgewerkt ${RUN}`,
					assignee: ASSIGNEE,
					assignees: [MEMBER],
				},
			},
		)
		expect(assignee.status(), await assignee.text()).toBe(200)

		const read = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect((await read.json()).titel).toBe(`Bijgewerkt ${RUN}`)
	})
})
