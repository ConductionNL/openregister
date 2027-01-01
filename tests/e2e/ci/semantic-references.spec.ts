import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CROSS-APP SEMANTIC REFERENCES: the two discovery surfaces, over HTTP.
 *
 * @e2e cross-app-semantic-references::a-consumer-finds-the-provider-of-a-semantic-type
 *
 * openspec/changes/cross-app-semantic-references task 4.3. A schema that
 * declares `configuration.implements: [<iri>]` is found by
 * `GET /api/schemas/resolve-by-implements?uri=<iri>` and is listed in the
 * capabilities under `openregister.integrations.semanticProviders`.
 *
 *   - present provider: both surfaces name the schema and its register;
 *   - absent provider: an IRI nobody implements answers `resolved: false` and
 *     is not listed, never an error;
 *   - RBAC: the provider sits in an organisation the second user is not a
 *     member of, so for that user both surfaces answer as if it did not exist.
 *
 * Hermetic: the administrator creates a fixture organisation, makes it active,
 * creates the provider there and hands the session back to the organisation it
 * had before. Needs the non-admin account `tests/e2e/ci/seed.sh` seeds.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const OTHER = 'e2e-other'
const PASS = 'E2e-Share-Pass-123'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const IRI = `https://example.org/e2e/ns#Supplier-${RUN}`
const ABSENT_IRI = `https://example.org/e2e/ns#Nobody-${RUN}`

/** An API context authenticated as one user. */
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

/** The resolve-by-implements answer for one IRI. */
async function resolve(
	ctx: APIRequestContext,
	uri: string,
): Promise<Record<string, unknown>> {
	const response = await ctx.get(
		`${API}/schemas/resolve-by-implements?uri=${encodeURIComponent(uri)}`,
	)
	expect(response.status(), await response.text()).toBe(200)
	return response.json()
}

/** The semantic provider rows the capabilities list for one IRI. */
async function providersOf(
	ctx: APIRequestContext,
	uri: string,
): Promise<Array<Record<string, unknown>>> {
	const response = await ctx.get('/ocs/v2.php/cloud/capabilities?format=json')
	expect(response.status(), await response.text()).toBe(200)
	const body = await response.json()
	const rows =
		body.ocs?.data?.capabilities?.openregister?.integrations?.semanticProviders
	expect(
		Array.isArray(rows),
		'the capabilities carry a semanticProviders list',
	).toBe(true)
	return (rows as Array<Record<string, unknown>>).filter((row) => row.uri === uri)
}

/** The caller's active organisation uuid, or '' when they have none. */
async function activeOrganisation(ctx: APIRequestContext): Promise<string> {
	const active = await ctx.get(`${API}/organisations/active`)
	if (!active.ok()) {
		return ''
	}

	return String((await active.json()).activeOrganisation?.uuid ?? '')
}

test.describe.configure({ mode: 'serial' })

test.describe('semantic provider discovery', () => {
	let admin: APIRequestContext
	let other: APIRequestContext
	let previousOrganisation = ''
	let organisation = ''
	let registerId = ''
	let schemaId = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		other = await contextFor(OTHER, PASS)
		previousOrganisation = await activeOrganisation(admin)

		const created = await admin.post(`${API}/organisations`, {
			data: {
				name: `E2E semantic provider ${RUN}`,
				description: 'e2e semantic references fixture',
			},
		})
		expect(created.ok(), await created.text()).toBeTruthy()
		organisation = String((await created.json()).organisation?.uuid ?? '')
		expect(organisation, 'the organisation create returned no uuid').toBeTruthy()
		const activated = await admin.post(
			`${API}/organisations/${encodeURIComponent(organisation)}/set-active`,
		)
		expect(activated.ok(), await activated.text()).toBeTruthy()

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Supplier ${RUN}`,
				slug: `supplier-${RUN}`,
				properties: { name: { type: 'string', title: 'Name' } },
				configuration: { implements: [IRI] },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Suppliers ${RUN}`,
				slug: `suppliers-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (previousOrganisation) {
			await admin.post(
				`${API}/organisations/${encodeURIComponent(previousOrganisation)}/set-active`,
			)
		}
		if (organisation) {
			await admin.delete(
				`${API}/organisations/${encodeURIComponent(organisation)}`,
			)
		}
		await Promise.all([admin.dispose(), other.dispose()])
	})

	test('a present provider is found on both surfaces', async () => {
		const resolved = await resolve(admin, IRI)
		expect(resolved.resolved).toBe(true)
		expect(String(resolved.schema)).toBe(schemaId)
		expect(resolved.schemaSlug).toBe(`supplier-${RUN}`)
		expect(String(resolved.register)).toBe(registerId)

		const rows = await providersOf(admin, IRI)
		expect(rows, 'the provider is listed once').toHaveLength(1)
		expect(String(rows[0].schema)).toBe(schemaId)
		expect(String(rows[0].register)).toBe(registerId)
		expect(
			rows[0].available,
			'an OpenRegister-owned provider is available',
		).toBe(true)
	})

	test('an IRI nobody implements answers resolved false and is not listed', async () => {
		expect(await resolve(admin, ABSENT_IRI)).toEqual({ resolved: false })
		expect(await providersOf(admin, ABSENT_IRI)).toEqual([])
	})

	test('a provider in an organisation the caller is not in is invisible to them', async () => {
		const otherOrganisation = await activeOrganisation(other)
		expect(
			otherOrganisation,
			'the second user works in another organisation than the provider',
		).not.toBe(organisation)

		expect(await resolve(other, IRI)).toEqual({ resolved: false })
		expect(await providersOf(other, IRI)).toEqual([])
	})
})
