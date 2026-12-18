import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PLATFORM SHARE PROVIDER — an object share is a Nextcloud share.
 *
 * @e2e platform-share-provider::a-shared-case-appears-where-shares-appear
 * @e2e platform-share-provider::one-model-one-answer
 * @e2e platform-share-provider::an-opted-out-schema-is-not-offered
 * @e2e platform-share-provider::a-read-share-grants-reading-and-nothing-else
 * @e2e platform-share-provider::a-meaningless-bit-is-refused-loudly
 *
 * openspec/changes/archive/2026-12-05-platform-share-provider task 2.1. Through HTTP only:
 * OpenRegister's own share route, core's sharing API (the platform surface,
 * `/ocs/v2.php/apps/files_sharing/api/v1/shares`) and the object API.
 *
 * Two defects this file found on 5 Dec 2026, both invisible to the unit tests:
 * - a grant stayed PENDING for its recipient, so it was not in their shared
 *   with you, because the Activity app's listener throws on an object folder
 *   and core stops dispatching before its own auto-accept (GrantAcceptance);
 * - the gate never refused anything: core only honours a
 *   BeforeShareCreatedEvent error when propagation is stopped too.
 *
 * Hermetic: its own schemas, register and objects, removed at the end. Uses
 * the accounts tests/e2e/ci/seed.sh provisions (e2e-owner, e2e-other).
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OWNER = 'e2e-owner'
const OTHER = 'e2e-other'
const PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const OCS_SHARES = '/ocs/v2.php/apps/files_sharing/api/v1/shares'
const RUN = Math.random().toString(36).slice(2, 10)
const ADMINS_ONLY = {
	read: ['admin'],
	create: ['admin'],
	update: ['admin'],
	delete: ['admin'],
}

let admin: APIRequestContext
let other: APIRequestContext
let owner: APIRequestContext
let registerId = ''
let offeredSchema = ''
let plainSchema = ''
let offered = ''
let plain = ''

/** An API context signed in as one user. */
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

/** Create one object and return its uuid. */
async function createObject(schemaId: string, title: string): Promise<string> {
	const created = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: { title },
	})
	expect(created.status(), await created.text()).toBe(201)
	const body = await created.json()
	return String(body['@self']?.id ?? body.id)
}

/** Grant one user read access through OpenRegister's own share route. */
async function grantRead(
	schemaId: string,
	uuid: string,
	user: string,
): Promise<void> {
	const grant = await admin.post(
		`${API}/objects/${registerId}/${schemaId}/${uuid}/shares`,
		{
			data: { type: 'user', shareWith: user, permissions: 1 },
		},
	)
	expect(grant.ok(), `grant failed: ${await grant.text()}`).toBeTruthy()
}

/** The paths in one user's shared with you. */
async function sharedWithMe(ctx: APIRequestContext): Promise<string[]> {
	const res = await ctx.get(`${OCS_SHARES}?shared_with_me=true&format=json`)
	expect(res.ok(), await res.text()).toBeTruthy()
	return ((await res.json()).ocs.data as Array<{ path: string }>).map(
		(share) => share.path,
	)
}

/** Share the object folder through core's sharing API, as the administrator. */
function platformShare(uuid: string, user: string, permissions: number) {
	return admin.post(`${OCS_SHARES}?format=json`, {
		form: {
			path: `/${uuid}`,
			shareType: '0',
			shareWith: user,
			permissions: String(permissions),
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('an object share is a Nextcloud share', () => {
	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		other = await contextFor(OTHER, PASS)
		owner = await contextFor(OWNER, PASS)

		const offeredRes = await admin.post(`${API}/schemas`, {
			data: {
				title: `Shareable ${RUN}`,
				slug: `shareable-${RUN}`,
				properties: { title: { type: 'string' } },
				authorization: ADMINS_ONLY,
				configuration: { platformSharing: true },
			},
		})
		expect(offeredRes.status(), await offeredRes.text()).toBe(201)
		offeredSchema = String((await offeredRes.json()).id)

		const plainRes = await admin.post(`${API}/schemas`, {
			data: {
				title: `Not shareable ${RUN}`,
				slug: `not-shareable-${RUN}`,
				properties: { title: { type: 'string' } },
				authorization: ADMINS_ONLY,
			},
		})
		expect(plainRes.status(), await plainRes.text()).toBe(201)
		plainSchema = String((await plainRes.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Sharing ${RUN}`,
				slug: `sharing-${RUN}`,
				schemas: [Number(offeredSchema), Number(plainSchema)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		offered = await createObject(offeredSchema, `Shared case ${RUN}`)
		plain = await createObject(plainSchema, `Reference row ${RUN}`)
	})

	test.afterAll(async () => {
		for (const [schemaId, uuid] of [
			[offeredSchema, offered],
			[plainSchema, plain],
		]) {
			if (uuid !== '') {
				await admin.delete(
					`${API}/objects/${registerId}/${schemaId}/${uuid}`,
				)
			}
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		for (const schemaId of [offeredSchema, plainSchema]) {
			if (schemaId !== '') {
				await admin.delete(`${API}/schemas/${schemaId}`)
			}
		}
		await Promise.all([admin.dispose(), other.dispose(), owner.dispose()])
	})

	test("a granted object is in the colleague's shared with you", async () => {
		await grantRead(offeredSchema, offered, OTHER)
		expect(await sharedWithMe(other)).toContain(`/${offered}`)
	})

	test('a read share grants reading and nothing else', async () => {
		const read = await other.get(
			`${API}/objects/${registerId}/${offeredSchema}/${offered}`,
		)
		expect(read.status(), 'the read share lets the colleague read').toBe(200)

		const update = await other.put(
			`${API}/objects/${registerId}/${offeredSchema}/${offered}`,
			{
				data: { title: 'changed through a read share' },
			},
		)
		expect(update.status(), await update.text()).toBe(403)
	})

	test('a bit that maps to no object verb is refused through the platform surface', async () => {
		const refused = await platformShare(offered, OWNER, 4)
		expect(refused.status(), await refused.text()).toBe(403)
		expect(await sharedWithMe(owner)).not.toContain(`/${offered}`)
	})

	test("a read share made through the platform surface is the object's share, once", async () => {
		const made = await platformShare(offered, OWNER, 1)
		expect(made.ok(), await made.text()).toBeTruthy()
		expect(await sharedWithMe(owner)).toContain(`/${offered}`)

		const listed = await admin.get(
			`${API}/objects/${registerId}/${offeredSchema}/${offered}/shares`,
		)
		expect(listed.ok(), await listed.text()).toBeTruthy()
		const toOwner = (
			(await listed.json()).results as Array<{ sharedWith: string }>
		).filter((share) => share.sharedWith === OWNER)
		expect(
			toOwner,
			'the object lists the platform share exactly once',
		).toHaveLength(1)
	})

	test('an object of a schema that declares nothing is not offered', async () => {
		// The object's folder reaches the administrator once it has a share.
		await grantRead(plainSchema, plain, OTHER)

		const refused = await platformShare(plain, OWNER, 1)
		expect(refused.status(), await refused.text()).toBe(403)
		expect(await sharedWithMe(owner)).not.toContain(`/${plain}`)
	})
})
