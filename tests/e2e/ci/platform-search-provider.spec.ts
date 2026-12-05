import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ONE SEARCH PROVIDER, ONE IDENTITY PER CLAIMING APP, AND A SEARCH NARROWED TO ONE.
 *
 * Change `platform-search-provider`, task 2.1: two apps own records that
 * answer one word, and a search narrowed to the first app returns only that
 * app's record. Driven through Nextcloud's own unified search endpoint
 * (`/ocs/v2.php/search/providers/openregister_objects/search`), the endpoint
 * the header search box calls, with the built-in `provider` filter that names
 * an identity.
 *
 * The two apps are dossiq, which claims its register/schema pairs through the
 * `deepLinks` of its manifest, and OpenRegister itself, which keeps every pair
 * no app claimed. A dossiq case type and an object in a register this test
 * makes both carry the same word.
 *
 * NEEDS DOSSIQ. The identity comes from a real app's claim, not from a
 * declaration the test could make, so the stack must have dossiq enabled
 * with its register imported. Without it the first test fails and names
 * what is missing; it is not skipped.
 *
 * HERMETIC OTHERWISE. It creates its own register, schema and two objects and
 * removes them. It runs as the admin, who reads both.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const CLAIMING_APP = 'dossiq'
const CLAIMED_REGISTER = 'dossiq'
const CLAIMED_SCHEMA = 'caseType'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const SEARCH = '/ocs/v2.php/search/providers/openregister_objects/search'

// A word in both titles and nowhere else; the run id keeps two runs apart.
const WORD = `grutto${RUN}`
const CLAIMED_TITLE = `Kapvergunning ${WORD}`
const UNCLAIMED_TITLE = `Notitie ${WORD}`

/** One unified-search entry, as the OCS endpoint answers it. */
interface SearchEntry {
	title: string
	subline: string
	resourceUrl: string
	attributes: Record<string, string>
}

/** One provider identity, as the search capability lists it. */
interface Identity {
	id: string
	name: string
	order: number
}

/** Build an API context authenticated as one user. */
async function contextFor(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** Search through Nextcloud's unified search, and fail loudly on a refusal. */
async function search(ctx: APIRequestContext, params: Record<string, string>): Promise<SearchEntry[]> {
	const res = await ctx.get(SEARCH, { params: { format: 'json', limit: '50', ...params } })
	expect(res.status(), `unified search refused: ${await res.text()}`).toBe(200)
	const body = await res.json()
	return body.ocs.data.entries as SearchEntry[]
}

/** The titles of the hits for the word, sorted, so a comparison reads plainly. */
function titles(entries: SearchEntry[]): string[] {
	return entries.map((e) => e.title).filter((t) => t.includes(WORD)).sort()
}

/** The rows of a list endpoint, whichever envelope it answers with. */
function rowsOf(body: unknown): Array<Record<string, unknown>> {
	if (Array.isArray(body)) {
		return body as Array<Record<string, unknown>>
	}
	const results = (body as { results?: unknown }).results
	return Array.isArray(results) ? (results as Array<Record<string, unknown>>) : []
}

test.describe('platform-search-provider: a search narrowed to one app', () => {
	let admin: APIRequestContext
	let claimedRegisterId = ''
	let claimedSchemaId = ''
	let claimedObjectId = ''
	let registerId = ''
	let schemaId = ''
	let objectId = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		// The claimed pair: dossiq's register and its case type schema.
		const regs = await admin.get(`${API}/registers`, { params: { _limit: '500' } })
		expect(regs.ok(), `register list failed: ${await regs.text()}`).toBeTruthy()
		const claimedRegister = rowsOf(await regs.json()).find((r) => r.slug === CLAIMED_REGISTER)
		expect(claimedRegister, `no '${CLAIMED_REGISTER}' register: enable ${CLAIMING_APP} and import its register`).toBeTruthy()
		claimedRegisterId = String(claimedRegister!.id)

		const schemas = await admin.get(`${API}/schemas`, { params: { _limit: '1000' } })
		expect(schemas.ok(), `schema list failed: ${await schemas.text()}`).toBeTruthy()
		const claimedSchema = rowsOf(await schemas.json()).find((s) => s.slug === CLAIMED_SCHEMA)
		expect(claimedSchema, `no '${CLAIMED_SCHEMA}' schema in ${CLAIMING_APP}'s register`).toBeTruthy()
		claimedSchemaId = String(claimedSchema!.id)

		const claimed = await admin.post(`${API}/objects/${claimedRegisterId}/${claimedSchemaId}`, {
			data: { title: CLAIMED_TITLE },
		})
		expect(claimed.ok(), `case type create failed: ${await claimed.text()}`).toBeTruthy()
		const claimedBody = await claimed.json()
		claimedObjectId = String(claimedBody['@self']?.id ?? claimedBody.id)

		// The unclaimed pair: a register and schema no app claims.
		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e platform search ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e platform search schema ${RUN}`,
				description: 'e2e',
				properties: { title: { type: 'string', title: 'Title', maxLength: 255 } },
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		// The cross-table search skips a schema no register lists.
		const own = await admin.patch(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schemaId)] },
		})
		expect(own.ok(), `attaching the schema failed: ${await own.text()}`).toBeTruthy()

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: UNCLAIMED_TITLE },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const objBody = await obj.json()
		objectId = String(objBody['@self']?.id ?? objBody.id)
	})

	test.afterAll(async () => {
		if (claimedObjectId) {
			await admin.delete(`${API}/objects/${claimedRegisterId}/${claimedSchemaId}/${claimedObjectId}`)
		}
		if (objectId) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
	})

	test('the search capability lists both identities, the claiming app after OpenRegister', async () => {
		const res = await admin.get('/ocs/v2.php/cloud/capabilities', { params: { format: 'json' } })
		expect(res.status(), await res.text()).toBe(200)
		const search = (await res.json()).ocs.data.capabilities.openregister.search
		expect(search.providerFilter).toBe('provider')

		const identities = search.providers as Identity[]
		const ids = identities.map((i) => i.id)
		expect(ids, JSON.stringify(identities)).toContain('openregister')
		expect(ids, JSON.stringify(identities)).toContain(CLAIMING_APP)

		const app = identities.find((i) => i.id === CLAIMING_APP)!
		const base = identities.find((i) => i.id === 'openregister')!
		expect(app.order).toBeGreaterThan(base.order)
		expect(app.name).not.toBe('')
	})

	test('without a provider filter the word finds both apps\' records', async () => {
		expect(titles(await search(admin, { term: WORD }))).toEqual([CLAIMED_TITLE, UNCLAIMED_TITLE].sort())
	})

	test('narrowed to the claiming app, only its record comes back, linked into that app', async () => {
		const entries = await search(admin, { term: WORD, provider: CLAIMING_APP })
		expect(titles(entries), JSON.stringify(entries)).toEqual([CLAIMED_TITLE])

		const hit = entries.find((e) => e.title === CLAIMED_TITLE)!
		expect(hit.resourceUrl).toContain(`/apps/${CLAIMING_APP}/`)
	})

	test('narrowed to OpenRegister, only the record no app claimed comes back', async () => {
		const entries = await search(admin, { term: WORD, provider: 'openregister' })
		expect(titles(entries), JSON.stringify(entries)).toEqual([UNCLAIMED_TITLE])
	})

	test('an identity nobody has narrows to nothing rather than to everything', async () => {
		const entries = await search(admin, { term: WORD, provider: `nobody${RUN}` })
		expect(titles(entries), JSON.stringify(entries)).toEqual([])
	})
})
