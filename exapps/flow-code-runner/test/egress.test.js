/**
 * The egress rules on their own: which addresses are private, and what a
 * bound fetch refuses or hands back.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { boundFetch, isPrivateAddress, MAX_BODY_BYTES } from '../lib/egress.js'

const response = (body, status = 200) => ({
	status,
	headers: new Map([['content-type', 'text/plain']]),
	text: async () => body,
})
const publicLookup = async () => [{ address: '93.184.216.34' }]

describe('isPrivateAddress', () => {
	it('refuses every reserved IPv4 range, including its edges', () => {
		for (const address of [
			'0.1.2.3',
			'10.0.0.0',
			'127.0.0.1',
			'224.0.0.1',
			'255.255.255.255',
			'100.64.0.0',
			'100.127.255.255',
			'169.254.0.1',
			'172.16.0.0',
			'172.31.255.255',
			'192.168.0.1',
			'192.0.2.1',
			'198.18.0.1',
			'198.19.255.255',
		]) {
			assert.equal(isPrivateAddress(address), true, address)
		}
	})

	it('allows the public IPv4 addresses just outside those ranges', () => {
		for (const address of [
			'1.1.1.1',
			'100.63.255.255',
			'100.128.0.0',
			'169.253.0.1',
			'172.15.255.255',
			'172.32.0.0',
			'192.169.0.1',
			'192.1.0.1',
			'198.17.0.1',
			'198.20.0.1',
			'223.255.255.255',
		]) {
			assert.equal(isPrivateAddress(address), false, address)
		}
	})

	it('refuses the reserved IPv6 ranges, in any case', () => {
		for (const address of [
			'::',
			'::1',
			'FC00::1',
			'fd12::1',
			'fe80::1',
			'FEBF::1',
			'ff02::1',
			'::ffff:10.0.0.1',
			'::FFFF:192.168.1.1',
			'::ffff:abcd:1',
		]) {
			assert.equal(isPrivateAddress(address), true, address)
		}
	})

	it('allows public IPv6 and IPv4-mapped public addresses', () => {
		for (const address of [
			'2606:2800:220:1::1',
			'fec0::1',
			'::ffff:93.184.216.34',
			'2001:db8::1',
		]) {
			assert.equal(isPrivateAddress(address), false, address)
		}
	})
})

describe('boundFetch', () => {
	it('refuses a value that is not a URL', async () => {
		const send = boundFetch({
			hosts: ['api.example.org'],
			lookup: publicLookup,
			fetchImpl: async () => response(''),
		})
		await assert.rejects(
			send('not a url'),
			/fetch refused: "not a url" is not a URL/,
		)
	})

	it('refuses a protocol other than http or https', async () => {
		const send = boundFetch({
			hosts: ['api.example.org'],
			lookup: publicLookup,
			fetchImpl: async () => response(''),
		})
		await assert.rejects(
			send('ftp://api.example.org/x'),
			/fetch refused: ftp: is not http or https/,
		)
	})

	it('refuses a host outside the egress, comparing in lower case', async () => {
		const send = boundFetch({
			hosts: ['api.example.org'],
			lookup: publicLookup,
			fetchImpl: async () => response(''),
		})
		await assert.rejects(
			send('https://other.example.org/'),
			/other\.example\.org is not in this step's egress/,
		)
		const answer = await send('https://API.Example.org/')
		assert.equal(answer.status, 200)
	})

	it('refuses a host that resolves to nothing or to any private address', async () => {
		const none = boundFetch({
			hosts: ['a.example'],
			lookup: async () => [],
			fetchImpl: async () => response(''),
		})
		await assert.rejects(
			none('https://a.example/'),
			/a\.example resolves to a private or loopback address/,
		)
		const mixed = boundFetch({
			hosts: ['a.example'],
			lookup: async () => [{ address: '93.184.216.34' }, { address: '::1' }],
			fetchImpl: async () => response(''),
		})
		await assert.rejects(mixed('http://a.example/'), /private or loopback/)
	})

	it('sends only a string method, an object of headers and a string body, never following redirects', async () => {
		const seen = []
		const signal = new AbortController().signal
		const send = boundFetch({
			hosts: ['a.example'],
			lookup: publicLookup,
			fetchImpl: async (url, init) => {
				seen.push([String(url), init])
				return response('ok', 201)
			},
		})
		const answer = await send(
			'https://a.example/p?q=1',
			{ method: 'POST', headers: { 'x-a': '1' }, body: '{}' },
			signal,
		)
		assert.deepEqual(answer, {
			status: 201,
			headers: { 'content-type': 'text/plain' },
			body: 'ok',
		})
		assert.deepEqual(seen[0], [
			'https://a.example/p?q=1',
			{
				method: 'POST',
				headers: { 'x-a': '1' },
				body: '{}',
				redirect: 'manual',
				signal,
			},
		])
		await send('https://a.example/', { method: 5, headers: 'x', body: { a: 1 } })
		assert.deepEqual(seen[1][1], {
			method: 'GET',
			headers: undefined,
			body: undefined,
			redirect: 'manual',
			signal: undefined,
		})
		await send('https://a.example/')
		assert.equal(seen[2][1].method, 'GET')
	})

	it('refuses a body larger than the limit, counted in bytes', async () => {
		const send = boundFetch({
			hosts: ['a.example'],
			lookup: publicLookup,
			fetchImpl: async () => response('é'.repeat(MAX_BODY_BYTES / 2 + 1)),
		})
		await assert.rejects(
			send('https://a.example/'),
			new RegExp(
				`the response from a\\.example is larger than ${MAX_BODY_BYTES} bytes`,
			),
		)
		const exact = boundFetch({
			hosts: ['a.example'],
			lookup: publicLookup,
			fetchImpl: async () => response('x'.repeat(MAX_BODY_BYTES)),
		})
		assert.equal((await exact('https://a.example/')).body.length, MAX_BODY_BYTES)
	})
})
