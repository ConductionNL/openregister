/**
 * The only network a code step gets: a fetch to the hosts its egress lists,
 * never to a private or loopback address.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { lookup as dnsLookup } from 'node:dns/promises'
import { isIP } from 'node:net'

/** The largest response body handed to the code, in bytes. */
export const MAX_BODY_BYTES = 5 * 1024 * 1024

/**
 * Whether an address is one a code step may never reach: loopback, private,
 * link-local, carrier-grade NAT, unique-local, multicast or unspecified.
 *
 * @param {string} address An IPv4 or IPv6 address
 * @return {boolean} Whether it is refused
 */
export function isPrivateAddress(address) {
	if (isIP(address) === 4) {
		const [a, b] = address.split('.').map(Number)
		return a === 0 || a === 10 || a === 127 || a >= 224
			|| (a === 100 && b >= 64 && b <= 127)
			|| (a === 169 && b === 254)
			|| (a === 172 && b >= 16 && b <= 31)
			|| (a === 192 && b === 168)
			|| (a === 192 && b === 0)
			|| (a === 198 && (b === 18 || b === 19))
	}
	const lower = address.toLowerCase()
	if (lower.startsWith('::ffff:')) {
		const mapped = lower.slice(7)
		return isIP(mapped) === 4 ? isPrivateAddress(mapped) : true
	}
	return lower === '::' || lower === '::1'
		|| /^f[cd]/.test(lower) // unique local fc00::/7
		|| /^fe[89ab]/.test(lower) // link local fe80::/10
		|| lower.startsWith('ff') // multicast
}

/**
 * A fetch bound to the declared hosts.
 *
 * @param {object} options The bindings
 * @param {string[]} options.hosts The egress host names
 * @param {Function} [options.lookup] Resolves a host to `[{address}]`
 * @param {Function} [options.fetchImpl] The fetch that sends the request
 * @return {Function} `(url, init, signal) => Promise<{status, headers, body}>`
 */
export function boundFetch({ hosts, lookup = (host) => dnsLookup(host, { all: true }), fetchImpl = fetch }) {
	const allowed = new Set(hosts)
	return async (rawUrl, init = {}, signal) => {
		let url
		try {
			url = new URL(String(rawUrl))
		} catch {
			throw new Error(`fetch refused: "${String(rawUrl)}" is not a URL`)
		}
		if (url.protocol !== 'https:' && url.protocol !== 'http:') {
			throw new Error(`fetch refused: ${url.protocol} is not http or https`)
		}
		const host = url.hostname.toLowerCase()
		if (!allowed.has(host)) {
			throw new Error(`fetch refused: ${host} is not in this step's egress`)
		}
		const addresses = await lookup(host)
		if (addresses.length === 0 || addresses.some(({ address }) => isPrivateAddress(address))) {
			throw new Error(`fetch refused: ${host} resolves to a private or loopback address`)
		}
		const response = await fetchImpl(url, {
			method: typeof init.method === 'string' ? init.method : 'GET',
			headers: init.headers && typeof init.headers === 'object' ? init.headers : undefined,
			body: typeof init.body === 'string' ? init.body : undefined,
			// A redirect could lead anywhere; the code sees it and decides.
			redirect: 'manual',
			signal,
		})
		const body = await response.text()
		if (Buffer.byteLength(body) > MAX_BODY_BYTES) {
			throw new Error(`fetch refused: the response from ${host} is larger than ${MAX_BODY_BYTES} bytes`)
		}
		return { status: response.status, headers: Object.fromEntries(response.headers), body }
	}
}
