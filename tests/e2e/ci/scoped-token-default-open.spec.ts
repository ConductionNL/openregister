import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SCOPED TOKEN: a personal app password narrowed to `read`, over HTTP.
 *
 * @spec openspec/changes/scoped-api-tokens/tasks.md#4-1
 *
 * A non-admin user issues an app password, resolves it to its token id and
 * puts a grant on it: `read` only, on one schema, for thirty days. With the
 * token they list and read every record of a default-open schema, the
 * records an administrator created included, and are refused every write.
 * A schema outside the grant's reach is closed to the token entirely.
 *
 * The control is the same user with their password: they list the same
 * records, so a token that saw them all would not prove much on its own, and
 * a token that saw none would fail the first assertion.
 *
 * Regression (or-12, 5 Dec 2026): the grant marker made a default-open block
 * look configured, so the token listed only its holder's own records and got
 * 404 on anybody else's.
 *
 * Hermetic: it creates its own register, schemas, records and app password,
 * and removes them. It needs the non-admin user `tests/e2e/ci/seed.sh` seeds.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const HOLDER = 'e2e-owner'
const PASS = 'E2e-Share-Pass-123'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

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

/** The total of a list response. */
async function totalOf(ctx: APIRequestContext, path: string): Promise<number> {
	const response = await ctx.get(path)
	expect(response.status(), `listing failed: ${await response.text()}`).toBe(200)

	return Number((await response.json()).total)
}

test.describe.configure({ mode: 'serial' })

test.describe('a token scoped to read', () => {
	let admin: APIRequestContext
	let holder: APIRequestContext
	let token: APIRequestContext
	let appPassword: string
	let registerId: string
	let tokenId: string
	let ownRecord: string
	let inScope: string
	let outOfScope: string
	const adminRecords: string[] = []

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		holder = await contextFor(HOLDER, PASS)

		const schemaIds: string[] = []
		for (const name of ['levering', 'contract']) {
			const sch = await admin.post(`${API}/schemas`, {
				data: {
					title: `e2e ${name} ${RUN}`,
					slug: `e2e-${name}-${RUN}`,
					properties: { title: { type: 'string' } },
				},
			})
			expect(
				sch.ok(),
				`schema create failed: ${await sch.text()}`,
			).toBeTruthy()
			schemaIds.push(String((await sch.json()).id))
		}
		;[inScope, outOfScope] = schemaIds

		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e scoped token ${RUN}`,
				slug: `e2e-scoped-token-${RUN}`,
				schemas: schemaIds.map(Number),
			},
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		for (const title of ['eerste levering', 'tweede levering']) {
			const obj = await admin.post(`${API}/objects/${registerId}/${inScope}`, {
				data: { title },
			})
			expect(
				obj.ok(),
				`object create failed: ${await obj.text()}`,
			).toBeTruthy()
			adminRecords.push(String((await obj.json()).id))
		}
		const own = await holder.post(`${API}/objects/${registerId}/${inScope}`, {
			data: { title: 'eigen levering' },
		})
		expect(
			own.ok(),
			`${HOLDER} could not create a record: ${await own.text()}`,
		).toBeTruthy()
		ownRecord = String((await own.json()).id)
		const other = await admin.post(
			`${API}/objects/${registerId}/${outOfScope}`,
			{ data: { title: 'een contract' } },
		)
		expect(
			other.ok(),
			`object create failed: ${await other.text()}`,
		).toBeTruthy()

		// The app password: Nextcloud trades the login password for one.
		const issued = await holder.get(
			'/ocs/v2.php/core/getapppassword?format=json',
		)
		expect(
			issued.ok(),
			`app password not issued: ${await issued.text()}`,
		).toBeTruthy()
		appPassword = String((await issued.json()).ocs.data.apppassword)

		const resolved = await holder.post(`${API}/tokens/grants/resolve`, {
			data: { password: appPassword },
		})
		expect(
			resolved.ok(),
			`token not resolved: ${await resolved.text()}`,
		).toBeTruthy()
		tokenId = String((await resolved.json()).tokenId)

		await grant(['read'])

		token = await contextFor(HOLDER, appPassword)
	})

	/** Put a grant of these verbs on the token, on the in-scope schema, for thirty days. */
	async function grant(verbs: string[]): Promise<void> {
		const expiresAt = new Date(Date.now() + 30 * 24 * 3600 * 1000)
			.toISOString()
			.replace(/\.\d{3}Z$/, 'Z')
		const granted = await holder.put(`${API}/tokens/${tokenId}/grant`, {
			data: { grant: { verbs, schemas: [`e2e-levering-${RUN}`], expiresAt } },
		})
		expect(granted.ok(), `grant not set: ${await granted.text()}`).toBeTruthy()
		expect((await granted.json()).grant.verbs).toEqual(verbs)
	}

	test.afterAll(async () => {
		await token?.delete('/ocs/v2.php/core/apppassword')
		await admin?.delete(`${API}/registers/${registerId}`)
		await admin?.delete(`${API}/schemas/${inScope}`)
		await admin?.delete(`${API}/schemas/${outOfScope}`)
	})

	test("lists every record its holder can read, the administrator's included", async () => {
		const withPassword = await totalOf(
			holder,
			`${API}/objects/${registerId}/${inScope}`,
		)
		expect(withPassword).toBe(3)
		expect(await totalOf(token, `${API}/objects/${registerId}/${inScope}`)).toBe(
			withPassword,
		)

		const single = await token.get(
			`${API}/objects/${registerId}/${inScope}/${adminRecords[0]}`,
		)
		expect(single.status(), await single.text()).toBe(200)
	})

	test('is refused every write', async () => {
		const create = await token.post(`${API}/objects/${registerId}/${inScope}`, {
			data: { title: 'nieuwe levering' },
		})
		expect(create.status(), await create.text()).toBe(403)

		const update = await token.put(
			`${API}/objects/${registerId}/${inScope}/${adminRecords[0]}`,
			{ data: { title: 'gewijzigd' } },
		)
		expect(update.status(), await update.text()).toBe(403)

		const remove = await token.delete(
			`${API}/objects/${registerId}/${inScope}/${adminRecords[1]}`,
		)
		expect(remove.status(), await remove.text()).toBe(403)

		expect(
			await totalOf(holder, `${API}/objects/${registerId}/${inScope}`),
		).toBe(3)
	})

	test('reaches nothing on a schema outside its grant', async () => {
		expect(
			await totalOf(holder, `${API}/objects/${registerId}/${outOfScope}`),
		).toBe(1)

		const listed = await token.get(`${API}/objects/${registerId}/${outOfScope}`)
		if (listed.status() === 200) {
			expect(Number((await listed.json()).total)).toBe(0)
		} else {
			expect([403, 404]).toContain(listed.status())
		}
	})
	test('a write through the token names it on the audit trail', async () => {
		await grant(['read', 'update'])

		const whoami = await token.get(`${API}/whoami`)
		expect(whoami.status(), await whoami.text()).toBe(200)
		const actorVia = String((await whoami.json()).actorVia)
		expect(actorVia).not.toBe('')

		const update = await token.put(
			`${API}/objects/${registerId}/${inScope}/${ownRecord}`,
			{ data: { title: 'via de token' } },
		)
		expect(update.status(), await update.text()).toBe(200)

		const trail = await holder.get(
			`${API}/objects/${registerId}/${inScope}/${ownRecord}/audit-trails`,
		)
		expect(trail.status(), await trail.text()).toBe(200)
		const body = await trail.json()
		const rows = (Array.isArray(body) ? body : (body.results ?? [])) as Array<
			Record<string, any>
		>
		const updates = rows.filter((row) => row.action === 'update')
		expect(updates.length).toBeGreaterThan(0)
		expect(updates[0].user).toBe(HOLDER)
		expect(updates[0].resultSummary?.actorVia).toBe(actorVia)
	})
})
