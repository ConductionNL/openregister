/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SCOPED API TOKENS, end to end, over the HTTP API.
 *
 * Task 4.1 of openspec/changes/archive/2026-12-05-scoped-api-tokens: issue a scoped token, then
 * list and write with it. Also the instance half of 4.2b: the list is filtered
 * by the grant and `whoami` names the token the call came through.
 *
 * The token is a real Nextcloud app password (the token that authenticates),
 * fetched through core's `getapppassword`, resolved to its id with
 * `POST /api/tokens/grants/resolve` and narrowed with
 * `PUT /api/tokens/{id}/grant` from an interactive sign-in. Every request after
 * that is made with the app password itself.
 *
 * Before this spec ran, an administrator's list skipped the token ceiling (an
 * administrator's HTTP read carries `_rbac: false`), so a token its
 * administrator had scoped to one schema still listed every other schema.
 *
 * HERMETIC: it creates its own register, two schemas and objects, and removes
 * them and the app password at the end.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

/** An API context with basic auth for one user and password. */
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

/** The rows of a list answer, whatever envelope it uses. */
function rowsOf(body: Record<string, unknown>): Array<Record<string, unknown>> {
	return (body.results ?? body.objects ?? []) as Array<Record<string, unknown>>
}

test.describe.configure({ mode: 'serial' })

test.describe('a scoped app password reaches only what its grant names', () => {
	let admin: APIRequestContext
	let scoped: APIRequestContext
	let appPassword = ''
	let tokenId = ''
	let registerId = ''
	let registerSlug = ''
	const schema: Record<'in' | 'out', { id: string; slug: string }> = {
		in: { id: '', slug: '' },
		out: { id: '', slug: '' },
	}
	const created: Array<[string, string]> = []

	async function createSchema(
		title: string,
	): Promise<{ id: string; slug: string }> {
		const res = await admin.post(`${API}/schemas`, {
			data: {
				title: `${title} ${RUN}`,
				description: 'e2e',
				properties: {
					key: { type: 'string', title: 'Key', maxLength: 255 },
				},
			},
		})
		expect(res.ok(), `schema create failed: ${await res.text()}`).toBeTruthy()
		const body = await res.json()

		return { id: String(body.id), slug: String(body.slug) }
	}

	async function createObject(schemaId: string, key: string): Promise<string> {
		const res = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { key },
		})
		expect(res.ok(), `object create failed: ${await res.text()}`).toBeTruthy()
		const body = await res.json()
		const uuid = String(body['@self']?.id ?? body.id ?? body.uuid)
		created.push([schemaId, uuid])

		return uuid
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e scoped token register ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		const regBody = await reg.json()
		registerId = String(regBody.id)
		registerSlug = String(regBody.slug)

		schema.in = await createSchema('e2e scoped token reached')
		schema.out = await createSchema('e2e scoped token outside')

		// A grant scoped by register reaches a schema only through the register it belongs to.
		const link = await admin.patch(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schema.in.id), Number(schema.out.id)] },
		})
		expect(link.ok(), `register link failed: ${await link.text()}`).toBeTruthy()

		await createObject(schema.in.id, `in-${RUN}`)
		await createObject(schema.out.id, `out-${RUN}`)

		const ocs = await admin.get('/ocs/v2.php/core/getapppassword?format=json')
		expect(ocs.ok(), `app password failed: ${await ocs.text()}`).toBeTruthy()
		appPassword = String((await ocs.json()).ocs.data.apppassword)
		expect(appPassword.length).toBeGreaterThan(20)
		scoped = await contextFor(ADMIN, appPassword)
	})

	test.afterAll(async () => {
		if (tokenId !== '') {
			await admin.delete(`${API}/tokens/${tokenId}/grant`)
		}
		if (scoped !== undefined) {
			await scoped.delete('/ocs/v2.php/core/apppassword')
		}
		for (const [schemaId, uuid] of created) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		await admin.delete(`${API}/schemas/${schema.in.id}`)
		await admin.delete(`${API}/schemas/${schema.out.id}`)
		await admin.delete(`${API}/registers/${registerId}`)
	})

	test('the owner issues a grant on the token from an interactive sign-in', async () => {
		const resolved = await admin.post(`${API}/tokens/grants/resolve`, {
			data: { password: appPassword },
		})
		expect(resolved.status(), await resolved.text()).toBe(200)
		const body = await resolved.json()
		tokenId = String(body.tokenId)
		expect(body.grant).toBeNull()

		const expiresAt = new Date(Date.now() + 7 * 24 * 3600 * 1000).toISOString()
		const put = await admin.put(`${API}/tokens/${tokenId}/grant`, {
			data: {
				grant: {
					verbs: ['read', 'create'],
					registers: [registerSlug],
					schemas: [schema.in.slug],
					expiresAt,
				},
				label: `e2e ${RUN}`,
			},
		})
		expect(put.status(), await put.text()).toBe(200)

		const listed = await admin.get(`${API}/tokens/grants`)
		expect(listed.ok()).toBeTruthy()
		expect(JSON.stringify(await listed.json())).toContain(tokenId)
	})

	test('a grant without an end date is refused', async () => {
		const put = await admin.put(`${API}/tokens/${tokenId}/grant`, {
			data: { grant: { verbs: ['read'], schemas: [schema.in.slug] } },
		})
		expect(put.status(), await put.text()).toBe(422)
	})

	test('whoami names the token the call came through', async () => {
		const res = await scoped.get(`${API}/whoami`)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		expect(body.user).toBe(ADMIN)
		expect(String(body.actorVia)).toBe(`app-password:${tokenId}`)
		expect(body.grant.verbs).toEqual(['read', 'create'])
		expect(body.expired).toBe(false)
	})

	test('the token lists the schema it was granted', async () => {
		const res = await scoped.get(`${API}/objects/${registerId}/${schema.in.id}`)
		expect(res.status(), await res.text()).toBe(200)
		const keys = rowsOf(await res.json()).map((row) => row.key)
		expect(keys).toContain(`in-${RUN}`)
	})

	test('the token sees nothing of a schema outside its grant', async () => {
		const res = await scoped.get(`${API}/objects/${registerId}/${schema.out.id}`)
		if (res.status() === 200) {
			const keys = rowsOf(await res.json()).map((row) => row.key)
			expect(keys).not.toContain(`out-${RUN}`)
		} else {
			expect([403, 404]).toContain(res.status())
		}
	})

	test('the token writes in the granted schema', async () => {
		const res = await scoped.post(
			`${API}/objects/${registerId}/${schema.in.id}`,
			{
				data: { key: `written-${RUN}` },
			},
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = await res.json()
		created.push([
			schema.in.id,
			String(body['@self']?.id ?? body.id ?? body.uuid),
		])
	})

	test('the token cannot write outside its grant, nor a verb it lacks', async () => {
		const outside = await scoped.post(
			`${API}/objects/${registerId}/${schema.out.id}`,
			{
				data: { key: `refused-${RUN}` },
			},
		)
		expect(outside.status(), await outside.text()).toBeGreaterThanOrEqual(400)

		const [, uuid] = created.find(([id]) => id === schema.in.id) as [
			string,
			string,
		]
		const update = await scoped.put(
			`${API}/objects/${registerId}/${schema.in.id}/${uuid}`,
			{
				data: { key: `changed-${RUN}` },
			},
		)
		expect(update.status(), await update.text()).toBeGreaterThanOrEqual(400)
	})

	test('the token cannot lift its own grant', async () => {
		const res = await scoped.delete(`${API}/tokens/${tokenId}/grant`)
		expect(res.status(), await res.text()).toBe(403)
	})
})
