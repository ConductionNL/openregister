import assert from 'node:assert/strict'
import { createServer } from 'node:http'
/**
 * The runner's HTTP surface: AppAPI's signature, /health and /run.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { after, before, describe, it } from 'node:test'
import { handlerFor, MAX_REQUEST_BYTES } from '../lib/server.js'

const secret = 'test-secret'
const signed = {
	'AUTHORIZATION-APP-API': Buffer.from(`admin:${secret}`).toString('base64'),
	'Content-Type': 'application/json',
}

describe('the runner server', () => {
	let server
	let base
	before(async () => {
		server = createServer(
			handlerFor({
				secret,
				runOptions: { ceiling: { timeoutMs: 30000, memoryMb: 256 } },
			}),
		)
		await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve))
		base = `http://127.0.0.1:${server.address().port}`
	})
	after(() => server.close())

	it('answers the heartbeat unsigned', async () => {
		assert.equal((await fetch(`${base}/heartbeat`)).status, 200)
	})

	it('refuses an unsigned or wrongly signed request', async () => {
		assert.equal((await fetch(`${base}/health`)).status, 401)
		const wrong = {
			'AUTHORIZATION-APP-API': Buffer.from('admin:other').toString('base64'),
		}
		assert.equal((await fetch(`${base}/health`, { headers: wrong })).status, 401)
	})

	it('answers its health check signed', async () => {
		assert.equal(
			(await fetch(`${base}/health`, { headers: signed })).status,
			200,
		)
	})

	it('runs code and answers items, logs and duration', async () => {
		const response = await fetch(`${base}/run`, {
			method: 'POST',
			headers: signed,
			body: JSON.stringify({
				source: 'item.json.naam = item.json.naam.toUpperCase(); return item;',
				mode: 'perItem',
				items: [{ json: { naam: 'jan' } }],
				limits: { timeoutMs: 1000, memoryMb: 32, egress: [] },
			}),
		})
		assert.equal(response.status, 200)
		const data = await response.json()
		assert.deepEqual(data.items, [{ json: { naam: 'JAN' } }])
		assert.deepEqual(data.logs, [])
	})

	it('answers a failing run with 422, the error and the logs', async () => {
		const response = await fetch(`${base}/run`, {
			method: 'POST',
			headers: signed,
			body: JSON.stringify({
				source: 'console.log("x"); throw new Error("nope")',
				items: [{ json: {} }],
			}),
		})
		assert.equal(response.status, 422)
		const data = await response.json()
		assert.match(data.error, /nope/)
		assert.deepEqual(data.logs, ['x'])
	})

	it('answers a request it cannot take with 400', async () => {
		const response = await fetch(`${base}/run`, {
			method: 'POST',
			headers: signed,
			body: '{',
		})
		assert.equal(response.status, 400)
	})

	it('answers the AppAPI enable and init calls signed', async () => {
		const enabled = await fetch(`${base}/enabled?enabled=1`, {
			method: 'PUT',
			headers: signed,
		})
		assert.equal(enabled.status, 200)
		assert.deepEqual(await enabled.json(), { error: '' })
		const init = await fetch(`${base}/init`, { method: 'POST', headers: signed })
		assert.equal(init.status, 200)
		assert.deepEqual(await init.json(), {})
	})

	it('answers an unknown route or method with 404 once signed, and 401 before', async () => {
		assert.equal(
			(await fetch(`${base}/elsewhere`, { headers: signed })).status,
			404,
		)
		assert.equal((await fetch(`${base}/run`, { headers: signed })).status, 404)
		assert.equal((await fetch(`${base}/elsewhere`)).status, 401)
	})

	it('refuses a body larger than the limit with 413', async () => {
		const response = await fetch(`${base}/run`, {
			method: 'POST',
			headers: signed,
			body: 'x'.repeat(MAX_REQUEST_BYTES + 1),
		})
		assert.equal(response.status, 413)
	})
})

describe('the request handler', () => {
	it('answers a failure that is not a run error with 500 and no logs', async () => {
		const request = {
			url: '/run',
			headers: {},
			get method() {
				throw new Error('broken')
			},
		}
		const response = {
			writeHead(status) {
				this.status = status
			},
			end(body) {
				this.body = body
			},
		}
		await handlerFor({ secret })(request, response)
		assert.equal(response.status, 500)
		assert.deepEqual(JSON.parse(response.body), {
			error: 'the runner failed',
			logs: [],
		})
	})
})
