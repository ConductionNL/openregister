/**
 * The only network a code step gets: a fetch to the hosts its egress lists,
 * never to a private or loopback address.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { Buffer } from 'node:buffer'
import { lookup as dnsLookup } from 'node:dns/promises'
import { isIP } from 'node:net'

/** The largest response body handed to the code, in bytes. */
export const MAX_BODY_BYTES = 5 * 1024 * 1024

/**
 * The reserved IPv4 ranges below 224.0.0.0, as `[first octet, lowest second
 * octet, highest second octet]`: unspecified, private, loopback, carrier-grade
 * NAT, link-local, IETF protocol assignments and benchmarking.
 */
const PRIVATE_IPV4_RANGES = [
	[0, 0, 255],
	[10, 0, 255],
	[127, 0, 255],
	[100, 64, 127],
	[169, 254, 254],
	[172, 16, 31],
	[192, 168, 168],
	[192, 0, 0],
	[198, 18, 19],
]

/** The first octet from which IPv4 is multicast or reserved. */
const IPV4_MULTICAST_FROM = 224

/** The reserved IPv6 forms: unspecified, loopback, unique local fc00::/7, link local fe80::/10, multicast. */
const PRIVATE_IPV6_PATTERNS = [/^::1?$/, /^f[cd]/, /^fe[89ab]/, /^ff/]

/** The prefix of an IPv4-mapped IPv6 address. */
const IPV4_MAPPED_PREFIX = '::ffff:'

/**
 * Whether an IPv4 address lies in a reserved range.
 *
 * @param {string} address A dotted IPv4 address
 * @return {boolean} Whether it is refused
 */
function isPrivateIPv4(address) {
	const [a, b] = address.split('.').map(Number)
	return (
		a >= IPV4_MULTICAST_FROM
		|| PRIVATE_IPV4_RANGES.some(
			([first, low, high]) => a === first && b >= low && b <= high,
		)
	)
}

/**
 * Whether a lower-case address that is not IPv4 is refused. An IPv4-mapped
 * address is judged by its IPv4 part; a mapped part that is no IPv4 address
 * is refused.
 *
 * @param {string} lower The address in lower case
 * @return {boolean} Whether it is refused
 */
function isPrivateIPv6(lower) {
	if (lower.startsWith(IPV4_MAPPED_PREFIX)) {
		const mapped = lower.slice(IPV4_MAPPED_PREFIX.length)
		return isIP(mapped) === 4 ? isPrivateIPv4(mapped) : true
	}
	return PRIVATE_IPV6_PATTERNS.some((pattern) => pattern.test(lower))
}

/**
 * Whether an address is one a code step may never reach: loopback, private,
 * link-local, carrier-grade NAT, unique-local, multicast or unspecified.
 *
 * @param {string} address An IPv4 or IPv6 address
 * @return {boolean} Whether it is refused
 */
export function isPrivateAddress(address) {
	return isIP(address) === 4
		? isPrivateIPv4(address)
		: isPrivateIPv6(address.toLowerCase())
}

/**
 * The URL a code step asked for, refused unless it parses and is http or https.
 *
 * @param {unknown} rawUrl What the code passed
 * @return {URL} The parsed URL
 */
function parseEgressUrl(rawUrl) {
	let url
	try {
		url = new URL(String(rawUrl))
	} catch {
		throw new Error(`fetch refused: "${String(rawUrl)}" is not a URL`)
	}
	if (url.protocol !== 'https:' && url.protocol !== 'http:') {
		throw new Error(`fetch refused: ${url.protocol} is not http or https`)
	}
	return url
}

/**
 * The lower-case host of a URL, refused unless the egress lists it.
 *
 * @param {URL} url The parsed URL
 * @param {Set<string>} allowed The egress host names
 * @return {string} The host
 */
function allowedHost(url, allowed) {
	const host = url.hostname.toLowerCase()
	if (!allowed.has(host)) {
		throw new Error(`fetch refused: ${host} is not in this step's egress`)
	}
	return host
}

/**
 * Refuses a host that resolves to nothing or to any private address.
 *
 * @param {string} host The host name
 * @param {(host: string) => Promise<Array<{address: string}>>} lookup Resolves a host to `[{address}]`
 * @return {Promise<void>} Resolves when every address is public
 */
async function assertPublicHost(host, lookup) {
	const addresses = await lookup(host)
	if (
		addresses.length === 0
		|| addresses.some(({ address }) => isPrivateAddress(address))
	) {
		throw new Error(
			`fetch refused: ${host} resolves to a private or loopback address`,
		)
	}
}

/**
 * The init handed to the real fetch: only a string method, an object of
 * headers and a string body pass, and a redirect is never followed.
 *
 * @param {object} init What the code passed
 * @param {AbortSignal} [signal] The step's abort signal
 * @return {object} The fetch init
 */
function egressInit(init, signal) {
	return {
		method: typeof init.method === 'string' ? init.method : 'GET',
		headers:
			init.headers && typeof init.headers === 'object'
				? init.headers
				: undefined,
		body: typeof init.body === 'string' ? init.body : undefined,
		// A redirect could lead anywhere; the code sees it and decides.
		redirect: 'manual',
		signal,
	}
}

/**
 * The response as the code sees it, refused when its body is too large.
 *
 * @param {Response} response The fetch response
 * @param {string} host The host it came from
 * @return {Promise<{status: number, headers: object, body: string}>} The response
 */
async function readEgressResponse(response, host) {
	const body = await response.text()
	if (Buffer.byteLength(body) > MAX_BODY_BYTES) {
		throw new Error(
			`fetch refused: the response from ${host} is larger than ${MAX_BODY_BYTES} bytes`,
		)
	}
	return {
		status: response.status,
		headers: Object.fromEntries(response.headers),
		body,
	}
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
export function boundFetch({
	hosts,
	lookup = (host) => dnsLookup(host, { all: true }),
	fetchImpl = fetch,
}) {
	const allowed = new Set(hosts)
	return async (rawUrl, init = {}, signal) => {
		const url = parseEgressUrl(rawUrl)
		const host = allowedHost(url, allowed)
		await assertPublicHost(host, lookup)
		const response = await fetchImpl(url, egressInit(init, signal))
		return readEgressResponse(response, host)
	}
}
