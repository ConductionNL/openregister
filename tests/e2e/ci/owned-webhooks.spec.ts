/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Webhooks a person owns (webhooks-for-owners 4.2).
 *
 * The administrator grants `webhook.own` to a group. A member of that group
 * creates a webhook on a register and schema they can read and sees it in
 * their own list; another member of the same group gets 404 on it; a user
 * outside the group gets 403 on the webhook list.
 *
 * What the spec does not do: assert the delivered body. An owned webhook is
 * never allowed to reach the instance's own network (WebhookService::
 * sendRequest() forces the SSRF guard on for every owned hook), so a local
 * receiver is refused by design and CI has no public one. That a delivered
 * body lacks a property its owner cannot read is proved by
 * WebhookDeliveryJobTest and OwnedWebhookViewTest.
 *
 * Hermetic: it creates its own group, users, register, schema and hooks, and
 * restores the action-rights matrix it changed.
 *
 * @e2e webhooks::a-user-with-the-right-manages-their-own-webhooks
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { randomBytes } from 'crypto'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = randomBytes(4).toString('hex')
const GROUP = `hook-owners-${RUN}`
const PASS = 'E2e-Owned-Hooks-123'
const OWNER = `hook-owner-${RUN}`
const OTHER = `hook-other-${RUN}`
const OUTSIDER = `hook-outsider-${RUN}`

/** An API context signed in as one user, with no session cookie. */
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

test.describe('owned webhooks', () => {
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let previousGroups: Record<string, string[]> = {}
	let registerId = ''
	let schemaId = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		expect(
			(
				await admin.post('/ocs/v2.php/cloud/groups', {
					form: { groupid: GROUP },
				})
			).status(),
		).toBe(200)
		for (const user of [OWNER, OTHER, OUTSIDER]) {
			const groups = user === OUTSIDER ? [] : [GROUP]
			const created = await admin.post('/ocs/v2.php/cloud/users', {
				data: { userid: user, password: PASS, groups },
			})
			expect(created.status(), `user ${user} is created`).toBe(200)
		}

		const rights = await (
			await admin.get(`${API}/settings/action-rights`)
		).json()
		previousGroups = Object.fromEntries(
			(rights.actions ?? []).map((a: { action: string; groups: string[] }) => [
				a.action,
				a.groups,
			]),
		)
		const granted = {
			...previousGroups,
			'webhook.own': [...(previousGroups['webhook.own'] ?? ['admin']), GROUP],
		}
		expect(
			(
				await admin.put(`${API}/settings/action-rights`, {
					data: { groups: granted },
				})
			).status(),
			'the right is granted',
		).toBe(200)

		const register = await admin.post(`${API}/registers`, {
			data: { title: `Owned hooks ${RUN}`, slug: `owned-hooks-${RUN}` },
		})
		expect(register.ok(), 'the register is created').toBeTruthy()
		registerId = String((await register.json()).id)
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Meldingen ${RUN}`,
				slug: `meldingen-${RUN}`,
				properties: {
					title: { type: 'string' },
					internalNote: { type: 'string' },
				},
			},
		})
		expect(schema.ok(), 'the schema is created').toBeTruthy()
		schemaId = String((await schema.json()).id)
		await admin.put(`${API}/registers/${registerId}`, {
			data: {
				title: `Owned hooks ${RUN}`,
				slug: `owned-hooks-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
	})

	test.afterAll(async () => {
		await admin.put(`${API}/settings/action-rights`, {
			data: { groups: previousGroups },
		})
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const user of [OWNER, OTHER, OUTSIDER]) {
			await admin.delete(`/ocs/v2.php/cloud/users/${user}`)
		}
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}`)
		await admin.dispose()
	})

	test('a member owns a hook, another member cannot see it, an outsider has no list', async () => {
		const owner = await contextFor(OWNER, PASS)
		const created = await owner.post(`${API}/webhooks`, {
			data: {
				name: `Meldingen naar mijn systeem ${RUN}`,
				url: 'https://hooks.example.org/meldingen',
				method: 'POST',
				events: ['OCA\\OpenRegister\\Event\\ObjectCreatedEvent'],
				filters: { register: registerId, schema: [schemaId] },
			},
		})
		expect(
			created.status(),
			`the owner creates a hook: ${await created.text()}`,
		).toBe(201)
		const hook = await created.json()
		expect(hook.owner).toBe(OWNER)

		const listed = await (await owner.get(`${API}/webhooks`)).json()
		const ids = (listed.results ?? listed).map((h: { id: number }) =>
			String(h.id),
		)
		expect(ids).toContain(String(hook.id))

		const other = await contextFor(OTHER, PASS)
		expect(
			(await other.get(`${API}/webhooks/${hook.id}`)).status(),
			'another member gets 404',
		).toBe(404)
		const otherList = await (await other.get(`${API}/webhooks`)).json()
		expect(
			(otherList.results ?? otherList).map((h: { id: number }) =>
				String(h.id),
			),
		).not.toContain(String(hook.id))

		const outsider = await contextFor(OUTSIDER, PASS)
		expect(
			(await outsider.get(`${API}/webhooks`)).status(),
			'a user without the right gets 403',
		).toBe(403)

		expect(
			(await owner.delete(`${API}/webhooks/${hook.id}`)).ok(),
			'the owner deletes the hook',
		).toBeTruthy()
		await Promise.all([owner.dispose(), other.dispose(), outsider.dispose()])
	})
})
