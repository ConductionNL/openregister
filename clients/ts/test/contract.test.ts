// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

import { test } from 'node:test'
import assert from 'node:assert/strict'
import { objectId, runContractSuite } from '../src/contract.ts'

interface FakeOptions { brokenRoute?: RegExp }

// A small in-memory OpenRegister: registers, schemas and the object routes the suite calls.
function instance(options: FakeOptions = {}): { fetch: typeof fetch, deleted: string[] } {
	const objects = new Map<string, Record<string, unknown>>()
	const deleted: string[] = []
	let next = 1
	const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
	const handler = async (url: string, init: RequestInit) => {
		const path = new URL(url).pathname.replace('/index.php/apps/openregister', '')
		const method = String(init.method)
		const body = typeof init.body === 'string' ? JSON.parse(init.body) as Record<string, unknown> : {}
		if (options.brokenRoute?.test(path) === true) {
			return json({ message: 'not found' }, 404)
		}
		if (path === '/api/versions') return json({ versions: [{ version: '1', status: 'supported' }] })
		if (path === '/api/capabilities') return json({ contract: '1' })
		if (method === 'POST' && (path === '/api/registers' || path === '/api/schemas')) return json({ id: next++ }, 201)
		if (method === 'PUT' && path.startsWith('/api/registers/')) return json({})
		if (method === 'DELETE' && /^\/api\/(registers|schemas)\//.test(path)) {
			deleted.push(path)
			return json({})
		}
		if (path === '/api/objects') return json({ results: [...objects.values()], total: objects.size, page: 1, pages: 1 })
		const match = /^\/api\/objects\/[^/]+\/[^/]+(?:\/([^/]+))?(?:\/(audit-trails|files))?$/.exec(path)
		if (match === null) return json({ message: 'no route' }, 404)
		const [, id, sub] = match
		if (sub !== undefined) return json([])
		if (id === undefined) {
			if (method === 'POST') {
				const object = { ...body, id: `obj-${next++}` }
				objects.set(object.id, object)
				return json(object, 201)
			}
			return json({ results: [...objects.values()], total: objects.size, page: 1, pages: 1 })
		}
		const object = objects.get(id)
		if (object === undefined) return json({ message: 'not found' }, 404)
		if (method === 'PATCH') {
			Object.assign(object, body)
			return json(object)
		}
		if (method === 'DELETE') {
			objects.delete(id)
			return new Response(null, { status: 204 })
		}
		return json(object)
	}
	return { fetch: handler as unknown as typeof fetch, deleted }
}

test('the contract suite passes against an instance that serves the whole surface, and cleans up', async () => {
	const fake = instance()
	const checks = await runContractSuite({ baseUrl: 'https://cloud.example.nl', user: 'admin', password: 'p', fetch: fake.fetch })
	assert.deepEqual(checks.filter((c) => c.ok === false), [])
	assert.deepEqual(checks.map((c) => c.name), [
		'versions', 'capabilities', 'fixture', 'objects.create', 'objects.get', 'objects.list',
		'objects.patch', 'objects.search', 'audit.forObject', 'files.list', 'objects.delete',
	])
	assert.equal(fake.deleted.length, 2, 'the suite removes its register and schema')
})

test('a renamed audit route fails the suite on the audit check only', async () => {
	const fake = instance({ brokenRoute: /\/audit-trails$/ })
	const checks = await runContractSuite({ baseUrl: 'https://cloud.example.nl', user: 'admin', password: 'p', fetch: fake.fetch })
	assert.deepEqual(checks.filter((c) => c.ok === false).map((c) => c.name), ['audit.forObject'])
	assert.match(checks.find((c) => c.name === 'audit.forObject')?.detail ?? '', /404/)
})

test('a failing fixture skips the object checks and still reports', async () => {
	const fake = instance({ brokenRoute: /^\/api\/schemas$/ })
	const checks = await runContractSuite({ baseUrl: 'https://cloud.example.nl', user: 'admin', password: 'p', fetch: fake.fetch })
	assert.deepEqual(checks.map((c) => `${c.name}:${c.ok}`), ['versions:true', 'capabilities:true', 'fixture:false'])
	assert.equal(fake.deleted.length, 0)
})

test('objectId reads id, @self.id or uuid', () => {
	assert.equal(objectId({ id: 7 }), '7')
	assert.equal(objectId({ '@self': { id: 'abc' } }), 'abc')
	assert.equal(objectId({ uuid: 'u-1' }), 'u-1')
	assert.equal(objectId({}), null)
})
