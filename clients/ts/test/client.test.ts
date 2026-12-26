// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

import { test, beforeEach } from 'node:test'
import assert from 'node:assert/strict'
import {
	OpenRegisterClient, ContractWithdrawn, UnsupportedContractVersion, OpenRegisterError,
	resetDeprecationNotice, successorFromLink, CONTRACT_VERSION,
} from '../src/index.ts'

interface Seen { url: string, method: string, headers: Record<string, string>, body: unknown }

const VERSIONS = JSON.stringify({ versions: [{ version: '1', status: 'supported' }] })

function fake(answers: Array<{ status?: number, body?: string, headers?: Record<string, string> }>, seen: Seen[]): typeof fetch {
	return (async (url: string, init: RequestInit) => {
		seen.push({ url, method: String(init.method), headers: init.headers as Record<string, string>, body: init.body })
		const next = url.endsWith('/api/versions') ? { body: VERSIONS } : (answers.shift() ?? { body: '{}' })
		return new Response(next.body ?? '', { status: next.status ?? 200, headers: next.headers ?? {} })
	}) as unknown as typeof fetch
}

beforeEach(() => resetDeprecationNotice())

test('a developer lists the objects of a schema with API-Version on every call', async () => {
	const seen: Seen[] = []
	const client = new OpenRegisterClient({
		baseUrl: 'https://cloud.example.nl/',
		credentials: { user: 'dev', password: 'app-pass' },
		fetch: fake([{ body: JSON.stringify({ results: [{ id: 'a' }], total: 1, page: 1, pages: 1 }) }], seen),
	})
	const page = await client.objects.list('zaken', 'zaak', { _limit: 10 })
	assert.deepEqual(page, { results: [{ id: 'a' }], total: 1, page: 1, pages: 1 })
	const call = seen.at(-1) as Seen
	assert.equal(call.method, 'GET')
	assert.equal(call.url, 'https://cloud.example.nl/index.php/apps/openregister/api/objects/zaken/zaak?_limit=10')
	for (const s of seen) {
		assert.equal(s.headers['API-Version'], CONTRACT_VERSION)
		assert.match(s.headers['User-Agent'], /^openregister-client-ts\/\d+\.\d+\.\d+$/)
		assert.equal(s.headers.Authorization, 'Basic ' + btoa('dev:app-pass'))
	}
})

test('the audit log is read on its route and offers no write', async () => {
	const seen: Seen[] = []
	const client = new OpenRegisterClient({ baseUrl: 'https://x', credentials: { token: 't' }, fetch: fake([{ body: '[]' }], seen) })
	await client.audit.forObject('zaken', 'zaak', '00000000-0000-0000-0000-000000000000')
	assert.equal(seen.at(-1)?.url, 'https://x/index.php/apps/openregister/api/objects/zaken/zaak/00000000-0000-0000-0000-000000000000/audit-trails')
	assert.equal(seen.at(-1)?.headers.Authorization, 'Bearer t')
	assert.deepEqual(Object.keys(client.audit), ['forObject'])
	assert.equal(Object.isFrozen(client.audit), true)
})

test('three calls on a deprecated contract give one warning naming the sunset and successor', async () => {
	const notices: unknown[] = []
	const deprecated = { body: '{}', headers: { Deprecation: 'true', Sunset: '2027-06-30', Link: '</index.php/apps/openregister/api/versions/2>; rel="successor-version"' } }
	const client = new OpenRegisterClient({ baseUrl: 'https://x', onDeprecation: (n) => notices.push(n), fetch: fake([deprecated, deprecated, deprecated], []) })
	for (let i = 0; i < 3; i++) {
		await client.objects.get('zaken', 'zaak', 'id')
	}
	assert.deepEqual(notices, [{ version: '1', sunset: '2027-06-30', successorVersion: '2' }])
})

test('a withdrawn contract raises ContractWithdrawn with the successor', async () => {
	const client = new OpenRegisterClient({ baseUrl: 'https://x', fetch: fake([{ status: 410, body: JSON.stringify({ successorVersion: 2 }) }], []) })
	await assert.rejects(client.objects.get('zaken', 'zaak', 'id'), (err: unknown) => {
		assert.ok(err instanceof ContractWithdrawn)
		assert.equal(err.successorVersion, '2')
		return true
	})
})

test('an instance that does not serve the contract is refused before the call', async () => {
	const seen: Seen[] = []
	const fetcher = (async (url: string, init: RequestInit) => {
		seen.push({ url, method: String(init.method), headers: init.headers as Record<string, string>, body: init.body })
		return new Response(JSON.stringify({ versions: [{ version: '2', status: 'supported' }, { version: '1', status: 'withdrawn' }] }))
	}) as unknown as typeof fetch
	const client = new OpenRegisterClient({ baseUrl: 'https://x', fetch: fetcher })
	await assert.rejects(client.objects.list('zaken', 'zaak'), (err: unknown) => {
		assert.ok(err instanceof UnsupportedContractVersion)
		assert.deepEqual(err.served, ['2', '1'])
		return true
	})
	assert.equal(seen.length, 1)
})

test('an error never carries the Authorization header', async () => {
	const client = new OpenRegisterClient({ baseUrl: 'https://x', credentials: { user: 'u', password: 'secret-pass' }, fetch: fake([{ status: 403, body: '{"message":"no"}' }], []) })
	await assert.rejects(client.objects.delete('zaken', 'zaak', 'id'), (err: unknown) => {
		assert.ok(err instanceof OpenRegisterError)
		assert.equal(err.status, 403)
		assert.doesNotMatch(JSON.stringify(err) + err.message, /secret-pass|Basic /)
		return true
	})
})

test('create sends JSON and search reads the cross-schema route', async () => {
	const seen: Seen[] = []
	const client = new OpenRegisterClient({ baseUrl: 'https://x', fetch: fake([{ body: '{"id":"n"}' }, { body: '{"results":[],"total":0,"page":1,"pages":0}' }], seen) })
	assert.deepEqual(await client.objects.create('zaken', 'zaak', { omschrijving: 'a' }), { id: 'n' })
	assert.equal(seen.at(-1)?.body, '{"omschrijving":"a"}')
	assert.equal(seen.at(-1)?.headers['Content-Type'], 'application/json')
	await client.objects.search({ _search: 'boom', skip: undefined })
	assert.equal(seen.at(-1)?.url, 'https://x/index.php/apps/openregister/api/objects?_search=boom')
	assert.equal(client.graphqlUrl(), 'https://x/index.php/apps/openregister/api/graphql')
})

test('successorFromLink reads only the successor relation', () => {
	assert.equal(successorFromLink('</api/versions/3>; rel="alternate", </api/versions/2>; rel="successor-version"'), '2')
	assert.equal(successorFromLink('</api/versions/3>; rel="alternate"'), null)
	assert.equal(successorFromLink(null), null)
})
