/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PLATFORM SEARCH PROVIDER: one search identity per claiming app.
 *
 * Task 2.1 of openspec/changes/archive/2026-12-05-platform-search-provider: two apps, one search
 * narrowed to the first.
 *
 * Needs the two test-only apps in `tests/e2e/ci/search-claim-first-stand-in/`
 * and `tests/e2e/ci/search-claim-second-stand-in/` installed as
 * `search_claim_first_stand_in` and `search_claim_second_stand_in` (copy each
 * folder into the server's apps directory and `occ app:enable` it). Each claims
 * one register and schema pair through its manifest, the way a fleet app does.
 * Without them the spec skips.
 *
 * It creates the two claimed pairs (the slugs are fixed by the manifests) with
 * one object each carrying the same search word, then asks Nextcloud's unified
 * search through OCS: without a provider both come back, with the first app's
 * identity only the first, with the second only the second, and an identity no
 * app owns finds nothing. The capability offers one identity per app.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const WORD = `zebracorn${RUN}`

const APPS = ['first', 'second'] as const
const appId = (n: string): string => `search_claim_${n}_stand_in`

test.describe.configure({ mode: 'serial' })

test.describe('each claiming app is its own search identity', () => {
	let admin: APIRequestContext
	const made: Array<{ kind: 'registers' | 'schemas'; id: string }> = []
	const objects: Array<[string, string, string]> = []

	async function search(provider?: string): Promise<string[]> {
		const params = new URLSearchParams({
			term: WORD,
			format: 'json',
			limit: '50',
		})
		if (provider !== undefined) {
			params.set('provider', provider)
		}
		const res = await admin.get(
			`/ocs/v2.php/search/providers/openregister_objects/search?${params}`,
		)
		expect(res.ok(), await res.text()).toBeTruthy()

		return ((await res.json()).ocs.data.entries as Array<{ title: string }>).map(
			(entry) => entry.title,
		)
	}

	/** The id of the register or schema with this slug, created when absent. */
	async function ensure(
		kind: 'registers' | 'schemas',
		slug: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const list = await admin.get(`${API}/${kind}?_limit=500`)
		const rows = ((await list.json()).results ?? []) as Array<{
			id: number
			slug: string
		}>
		const found = rows.find((row) => row.slug === slug)
		if (found !== undefined) {
			return String(found.id)
		}

		const res = await admin.post(`${API}/${kind}`, { data: { ...data, slug } })
		expect(res.ok(), `${kind} create failed: ${await res.text()}`).toBeTruthy()
		const id = String((await res.json()).id)
		made.push({ kind, id })

		return id
	}

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const apps = await admin.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		const enabled = apps.ok()
			? (((await apps.json()).ocs?.data?.apps ?? []) as string[])
			: []
		const missing = APPS.map(appId).filter((id) => !enabled.includes(id))
		test.skip(
			missing.length > 0,
			`${missing.join(', ')} not enabled; see tests/e2e/ci/search-claim-*-stand-in/`,
		)

		for (const n of APPS) {
			const schemaId = await ensure('schemas', `e2e-search-${n}-record`, {
				title: `e2e search ${n} record`,
				properties: { title: { type: 'string', title: 'Title' } },
			})
			const registerId = await ensure('registers', `e2e-search-${n}`, {
				title: `e2e search ${n}`,
				schemas: [Number(schemaId)],
			})
			const res = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { title: `${WORD} ${n}` } },
			)
			expect(
				res.ok(),
				`object create failed: ${await res.text()}`,
			).toBeTruthy()
			const body = await res.json()
			objects.push([
				registerId,
				schemaId,
				String(body['@self']?.id ?? body.id),
			])
		}
	})

	test.afterAll(async () => {
		for (const [registerId, schemaId, uuid] of objects) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		for (const { kind, id } of made.reverse()) {
			await admin.delete(`${API}/${kind}/${id}`)
		}
	})

	test('the capability offers one identity per claiming app', async () => {
		const res = await admin.get('/ocs/v2.php/cloud/capabilities?format=json')
		const search = (await res.json()).ocs.data.capabilities.openregister.search
		expect(search.providerFilter).toBe('provider')
		const ids = (search.providers as Array<{ id: string }>).map(
			(provider) => provider.id,
		)
		expect(ids).toEqual(
			expect.arrayContaining([
				'openregister',
				appId('first'),
				appId('second'),
			]),
		)
	})

	test('without a provider the search finds both apps', async () => {
		expect((await search()).sort()).toEqual([`${WORD} first`, `${WORD} second`])
	})

	test('narrowed to the first app the search finds only its record', async () => {
		expect(await search(appId('first'))).toEqual([`${WORD} first`])
		expect(await search(appId('second'))).toEqual([`${WORD} second`])
	})

	test('an identity no app owns finds nothing', async () => {
		expect(await search(`nobody_${RUN}`)).toEqual([])
	})
})
