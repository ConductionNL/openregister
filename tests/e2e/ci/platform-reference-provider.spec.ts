import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN OBJECT URL IN A CONVERSATION — platform-reference-provider 2.1.
 *
 * Talk, Text and Mail turn a pasted URL into a card by asking Nextcloud's
 * reference API (`/ocs/v2.php/references/resolve`), which asks every reference
 * provider. OpenRegister's ObjectReferenceProvider answers an object URL with a
 * rich `openregister-object` card, read as the asking user:
 *
 *   a reader of the object      -> the card, with the object's title
 *   someone who may not read it -> no openregister card: the bare link
 *
 * The object's schema lets only the `admin` group read, so `e2e-other` is the
 * non-reader. The answer is cached per user (getCacheKey), so the two reads
 * cannot leak into each other.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OTHER = 'e2e-other'
const OTHER_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'

/** A short unique suffix so a re-run against the same instance never collides. */
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Melding Lindenlaan ${RUN}`

test.describe.configure({ mode: 'serial' })

/**
 * An API context for one account.
 *
 * @param user The user id.
 * @param password The password.
 */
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

/**
 * Resolve one URL through Nextcloud's reference API, as the context's user.
 *
 * @param ctx The caller.
 * @param url The URL pasted into the conversation.
 */
async function resolve(
	ctx: APIRequestContext,
	url: string,
): Promise<Record<string, unknown> | null> {
	const res = await ctx.get('/ocs/v2.php/references/resolve', {
		params: { reference: url, format: 'json' },
	})
	expect(
		res.ok(),
		`reference resolve failed: ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	const body = await res.json()
	const references = body?.ocs?.data?.references ?? {}

	return (references[url] ?? null) as Record<string, unknown> | null
}

test.describe('an object URL in a conversation', () => {
	let admin: APIRequestContext
	let other: APIRequestContext
	let url: string

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		other = await contextFor(OTHER, OTHER_PASS)

		const who = await other.get('/ocs/v2.php/cloud/user?format=json')
		expect(
			who.status(),
			`seeded account '${OTHER}' cannot authenticate; did the seed command run?`,
		).toBeLessThan(400)

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e reference register ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		const registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e reference schema ${RUN}`,
				description: 'e2e',
				properties: {
					title: { type: 'string', title: 'Title', maxLength: 255 },
				},
				// Only administrators: e2e-other may not read this object.
				authorization: {
					read: ['admin'],
					create: ['admin'],
					update: ['admin'],
					delete: ['admin'],
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		const schemaId = String((await sch.json()).id)

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: TITLE },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const body = await obj.json()
		const uuid = String(body['@self']?.id ?? body.id ?? body.uuid)

		url = `${BASE}/index.php/apps/openregister/objects/${registerId}/${schemaId}/${uuid}`

		const denied = await other.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect(
			denied.status(),
			'the fixture must be unreadable for the non-reader',
		).toBeGreaterThanOrEqual(400)
	})

	test.afterAll(async () => {
		await admin?.dispose()
		await other?.dispose()
	})

	test('renders a card for a reader', async () => {
		const reference = await resolve(admin, url)

		expect(reference, 'no reference for a readable object').not.toBeNull()
		expect(reference?.richObjectType).toBe('openregister-object')
		expect(JSON.stringify(reference?.richObject ?? {})).toContain(TITLE)
	})

	test('renders a bare link for someone who may not read the object', async () => {
		const reference = await resolve(other, url)

		expect(reference?.richObjectType ?? null).not.toBe('openregister-object')
		expect(JSON.stringify(reference ?? {})).not.toContain(TITLE)
	})
})
