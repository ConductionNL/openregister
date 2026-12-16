import assert from 'node:assert/strict'
/**
 * The runner's own suite: per item, all items, a timeout, a memory overrun,
 * and the egress rules.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { describe, it } from 'node:test'
import { isPrivateAddress } from '../lib/egress.js'
import { MAX_LOG_LINE, MAX_LOG_LINES, runCode, RunError } from '../lib/run.js'

const ceiling = { timeoutMs: 30000, memoryMb: 256 }
const run = (request, options = {}) => runCode(request, { ceiling, ...options })

describe('a code step', () => {
	it('runs per item: upper-cases a field on every item, with its logs', async () => {
		const answer = await run({
			source: 'console.log("item", itemIndex); item.json.naam = item.json.naam.toUpperCase(); return item;',
			mode: 'perItem',
			items: [{ json: { naam: 'jan' } }, { json: { naam: 'piet' } }],
		})
		assert.deepEqual(answer.items, [
			{ json: { naam: 'JAN' } },
			{ json: { naam: 'PIET' } },
		])
		assert.deepEqual(answer.logs, ['item 0', 'item 1'])
		assert.equal(typeof answer.durationMs, 'number')
	})

	it('keeps an item the code changed but did not return', async () => {
		const answer = await run({
			source: 'item.json.seen = true;',
			items: [{ json: {} }],
		})
		assert.deepEqual(answer.items, [{ json: { seen: true } }])
	})

	it('runs on all items at once and may change how many there are', async () => {
		const answer = await run({
			source: 'return [{ json: { total: items.reduce((sum, i) => sum + i.json.n, 0) } }];',
			mode: 'allItems',
			items: [{ json: { n: 2 } }, { json: { n: 3 } }],
		})
		assert.deepEqual(answer.items, [{ json: { total: 5 } }])
	})

	it('stops code that runs too long', async () => {
		const started = Date.now()
		await assert.rejects(
			run({
				source: 'while (true) {}',
				items: [{ json: {} }],
				limits: { timeoutMs: 300 },
			}),
			(error) => {
				assert.ok(error instanceof RunError)
				assert.equal(error.message, 'the code ran longer than 300 ms')
				return true
			},
		)
		assert.ok(Date.now() - started < 5000)
	})

	it('stops an awaited promise that never settles at the timeout', async () => {
		await assert.rejects(
			run({
				source: 'await new Promise(() => {});',
				items: [{ json: {} }],
				limits: { timeoutMs: 200 },
			}),
			/longer than 200 ms/,
		)
	})

	it('stops code that uses more memory than its limit', async () => {
		await assert.rejects(
			run({
				source: 'const a = []; while (true) { a.push("x".repeat(100000) + a.length) }',
				items: [{ json: {} }],
				limits: { memoryMb: 16, timeoutMs: 20000 },
			}),
			/more than 16 MB of memory/,
		)
	})

	it('reports an error thrown by the code with the logs before it', async () => {
		await assert.rejects(
			run({
				source: 'console.log("before"); throw new Error("boom");',
				items: [{ json: {} }],
			}),
			(error) => {
				assert.match(error.message, /boom/)
				assert.deepEqual(error.logs, ['before'])
				return true
			},
		)
	})

	it('refuses code that does not compile', async () => {
		await assert.rejects(
			run({ source: 'return (', items: [] }),
			/does not compile/,
		)
	})

	it('refuses an item that is not an object', async () => {
		await assert.rejects(
			run({ source: 'return 5;', items: [{ json: {} }] }),
			/not an object/,
		)
		await assert.rejects(
			run({ source: 'return 5;', mode: 'allItems', items: [] }),
			/return a list/,
		)
	})

	it('refuses a limit above the ceiling', async () => {
		await assert.rejects(
			run({ source: 'return item;', items: [], limits: { timeoutMs: 60000 } }),
			(error) => error.status === 400 && /ceiling/.test(error.message),
		)
	})

	it('has no file system, process or require', async () => {
		const answer = await run({
			source: 'return [{ json: { types: [typeof require, typeof process, typeof fetch] } }];',
			mode: 'allItems',
			items: [],
		})
		assert.deepEqual(answer.items, [
			{ json: { types: ['undefined', 'undefined', 'undefined'] } },
		])
	})
})

describe('a code step request', () => {
	it('refuses a request without source, with an unknown mode or without a list of items, as a bad request', async () => {
		for (const [request, reason] of [
			[null, 'a code step needs source code'],
			[{ source: '   ' }, 'a code step needs source code'],
			[
				{ source: 'return item;', mode: 'each' },
				'mode must be perItem or allItems',
			],
			[{ source: 'return item;', items: {} }, 'items must be a list'],
		]) {
			await assert.rejects(run(request), (error) => {
				assert.ok(error instanceof RunError)
				assert.equal(error.message, reason)
				assert.equal(error.status, 400)
				assert.deepEqual(error.logs, [])
				return true
			})
		}
	})

	it('runs per item by default, with no items when none are given', async () => {
		const answer = await run({ source: 'return item;' })
		assert.deepEqual(answer.items, [])
		assert.deepEqual(answer.logs, [])
		assert.ok(Number.isInteger(answer.durationMs))
	})

	it('marks warnings and errors in the logs and keeps objects as JSON', async () => {
		const answer = await run({
			source: 'console.info({ a: 1 }); console.warn("w", 2); console.error("e"); return item;',
			items: [{ json: {} }],
		})
		assert.deepEqual(answer.logs, ['{"a":1}', 'warn: w 2', 'error: e'])
	})

	it('keeps at most MAX_LOG_LINES log lines of at most MAX_LOG_LINE characters', async () => {
		const answer = await run({
			source: `for (let i = 0; i < ${MAX_LOG_LINES + 5}; i++) { console.log('x'.repeat(${MAX_LOG_LINE + 10})) } return item;`,
			items: [{ json: {} }],
		})
		assert.equal(answer.logs.length, MAX_LOG_LINES)
		assert.equal(answer.logs[0].length, MAX_LOG_LINE)
	})

	it('names a failed run with its status 422', async () => {
		await assert.rejects(
			run({ source: 'return 5;', items: [{ json: {} }] }),
			(error) =>
				error.status === 422
				&& error.message
					=== 'the code returned an item that is not an object',
		)
		await assert.rejects(
			run({ source: 'return [null];', mode: 'allItems', items: [] }),
			/not an object/,
		)
		await assert.rejects(
			run({ source: 'return [[1]];', mode: 'allItems', items: [] }),
			/not an object/,
		)
		await assert.rejects(
			run({ source: 'throw "plain";', items: [{ json: {} }] }),
			(error) =>
				error.status === 422 && /^the code failed: /.test(error.message),
		)
	})
})

describe('egress', () => {
	const lookup = async () => [{ address: '93.184.216.34' }]
	const fetchImpl = async (url) =>
		new Response(JSON.stringify({ host: url.hostname }), { status: 200 })

	it('refuses a fetch to a host the step does not declare', async () => {
		await assert.rejects(
			run(
				{
					source: 'await fetch("https://elsewhere.example/x"); return item;',
					items: [{ json: {} }],
					limits: { egress: ['api.example.org'] },
				},
				{ lookup, fetchImpl },
			),
			/elsewhere\.example is not in this step's egress/,
		)
	})

	it('lets the code fetch a declared host', async () => {
		const answer = await run(
			{
				source: 'const r = await fetch("https://api.example.org/v1"); item.json.answer = await r.json(); return item;',
				items: [{ json: {} }],
				limits: { egress: ['api.example.org'] },
			},
			{ lookup, fetchImpl },
		)
		assert.deepEqual(answer.items, [
			{ json: { answer: { host: 'api.example.org' } } },
		])
	})

	it('refuses a declared host that resolves to a private address', async () => {
		await assert.rejects(
			run(
				{
					source: 'await fetch("https://api.example.org/"); return item;',
					items: [{ json: {} }],
					limits: { egress: ['api.example.org'] },
				},
				{ lookup: async () => [{ address: '10.0.0.5' }], fetchImpl },
			),
			/private or loopback/,
		)
	})

	it('reads private, loopback and link-local addresses as private', () => {
		for (const address of [
			'127.0.0.1',
			'10.1.2.3',
			'172.20.0.1',
			'192.168.1.1',
			'169.254.169.254',
			'100.64.0.1',
			'0.0.0.0',
			'::1',
			'fd00::1',
			'fe80::1',
			'::ffff:127.0.0.1',
		]) {
			assert.equal(isPrivateAddress(address), true, address)
		}
		for (const address of ['93.184.216.34', '2606:2800:220:1::1']) {
			assert.equal(isPrivateAddress(address), false, address)
		}
	})
})
