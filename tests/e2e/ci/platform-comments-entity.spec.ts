import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * platform-comments-entity 2.1: a comment filed under the claiming app's own
 * collection, refused for an object outside that app's pairs.
 *
 * Needs the test-only app in `tests/e2e/ci/comments-claim-stand-in/`
 * installed as `comments_claim_stand_in` (copy the folder into the server's
 * apps directory and `occ app:enable comments_claim_stand_in`). It claims the
 * pair `e2e-comments-claimed` / `e2e-comments-target` through its manifest,
 * the way a fleet app claims its pairs, and registers no comments listener.
 * Without it the spec skips, saying why.
 *
 * @spec openspec/changes/platform-comments-entity/specs/object-interactions/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const COMMENTS = '/remote.php/dav/comments'
const APP = 'comments_claim_stand_in'
const CLAIMED_REGISTER = 'e2e-comments-claimed'
const CLAIMED_SCHEMA = 'e2e-comments-target'

/** An admin API context. */
async function adminContext(): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
		},
	})
}

/** The id of a register or schema with this slug, or 0. */
async function idBySlug(
	ctx: APIRequestContext,
	kind: 'registers' | 'schemas',
	slug: string,
): Promise<number> {
	const res = await ctx.get(`${API}/${kind}?_limit=500`)
	expect(res.ok(), `${kind} list failed: ${await res.text()}`).toBeTruthy()
	const found = ((await res.json()).results ?? []).find(
		(row: { slug?: string }) => row.slug === slug,
	)

	return found ? Number(found.id) : 0
}

/** A register holding one schema, created or reused; returns both ids. */
async function registerWithSchema(
	ctx: APIRequestContext,
	registerSlug: string,
	schemaSlug: string,
): Promise<[number, number]> {
	let schemaId = await idBySlug(ctx, 'schemas', schemaSlug)
	if (schemaId === 0) {
		const res = await ctx.post(`${API}/schemas`, {
			data: {
				title: schemaSlug,
				slug: schemaSlug,
				properties: { naam: { type: 'string' } },
			},
		})
		expect(res.ok(), `schema create failed: ${await res.text()}`).toBeTruthy()
		schemaId = Number((await res.json()).id)
	}

	let registerId = await idBySlug(ctx, 'registers', registerSlug)
	if (registerId === 0) {
		const res = await ctx.post(`${API}/registers`, {
			data: { title: registerSlug, slug: registerSlug },
		})
		expect(res.ok(), `register create failed: ${await res.text()}`).toBeTruthy()
		registerId = Number((await res.json()).id)
	}
	const put = await ctx.put(`${API}/registers/${registerId}`, {
		data: { title: registerSlug, slug: registerSlug, schemas: [schemaId] },
	})
	expect(put.ok(), `register update failed: ${await put.text()}`).toBeTruthy()

	return [registerId, schemaId]
}

/** Post a comment on an object through one collection; returns the status. */
async function comment(
	ctx: APIRequestContext,
	collection: string,
	uuid: string,
	message: string,
): Promise<number> {
	const res = await ctx.post(`${COMMENTS}/${collection}/${uuid}`, {
		headers: { 'Content-Type': 'application/json' },
		data: { actorType: 'users', verb: 'comment', message },
	})

	return res.status()
}

test.describe.configure({ mode: 'serial' })

test.describe("a comment under the claiming app's own collection", () => {
	let admin: APIRequestContext
	let claimed = ''
	let foreign = ''
	const cleanup: string[] = []

	test.beforeAll(async () => {
		admin = await adminContext()
		const apps = await admin.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		const enabled: string[] = apps.ok()
			? ((await apps.json())?.ocs?.data?.apps ?? [])
			: []
		test.skip(
			enabled.length > 0 && !enabled.includes(APP),
			`${APP} is not enabled; see tests/e2e/ci/comments-claim-stand-in/`,
		)

		const [claimedRegister, claimedSchema] = await registerWithSchema(
			admin,
			CLAIMED_REGISTER,
			CLAIMED_SCHEMA,
		)
		const [foreignRegister, foreignSchema] = await registerWithSchema(
			admin,
			`e2e-comments-foreign-${RUN}`,
			`e2e-comments-foreign-${RUN}`,
		)

		const a = await admin.post(
			`${API}/objects/${claimedRegister}/${claimedSchema}`,
			{ data: { naam: `Geclaimd ${RUN}` } },
		)
		expect(
			a.ok(),
			`claimed object create failed: ${await a.text()}`,
		).toBeTruthy()
		claimed = (await a.json()).id
		cleanup.push(`${API}/objects/${claimedRegister}/${claimedSchema}/${claimed}`)

		const b = await admin.post(
			`${API}/objects/${foreignRegister}/${foreignSchema}`,
			{ data: { naam: `Niet geclaimd ${RUN}` } },
		)
		expect(
			b.ok(),
			`foreign object create failed: ${await b.text()}`,
		).toBeTruthy()
		foreign = (await b.json()).id
		cleanup.push(`${API}/objects/${foreignRegister}/${foreignSchema}/${foreign}`)
		cleanup.push(
			`${API}/registers/${foreignRegister}`,
			`${API}/schemas/${foreignSchema}`,
		)
	})

	test.afterAll(async () => {
		for (const url of cleanup) {
			await admin.delete(url).catch(() => undefined)
		}
		await admin.dispose()
	})

	test("an object of a claimed pair takes a comment in the app's collection", async () => {
		expect(await comment(admin, APP, claimed, `Notitie ${RUN}`)).toBe(201)

		const list = await admin.fetch(`${COMMENTS}/${APP}/${claimed}`, {
			method: 'REPORT',
			headers: { 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><oc:filter-comments xmlns:oc="http://owncloud.org/ns"><oc:limit>20</oc:limit><oc:offset>0</oc:offset></oc:filter-comments>',
		})
		expect(list.status()).toBe(207)
		expect(await list.text()).toContain(`Notitie ${RUN}`)
	})

	test("an object outside the app's pairs is refused in the app's collection", async () => {
		expect(await comment(admin, APP, foreign, `Mag niet ${RUN}`)).toBe(404)
	})

	test('the openregister collection still takes a comment on either object', async () => {
		expect(await comment(admin, 'openregister', claimed, `Oud pad ${RUN}`)).toBe(
			201,
		)
		expect(await comment(admin, 'openregister', foreign, `Oud pad ${RUN}`)).toBe(
			201,
		)
	})

	test('an object that does not exist is refused', async () => {
		expect(
			await comment(
				admin,
				APP,
				'00000000-0000-4000-8000-000000000000',
				'Niets',
			),
		).toBe(404)
	})
})
