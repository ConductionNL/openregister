/**
 * The limits of one run: what the request asks, capped by the runner's own ceiling.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/** Defaults when the request names no limit, the same as the code node's. */
export const DEFAULTS = Object.freeze({ timeoutMs: 5000, memoryMb: 64 })

/** The smallest heap an isolate can be given. */
export const MIN_MEMORY_MB = 8

/**
 * The runner's own ceiling, from its environment.
 *
 * @param {object} env The process environment
 * @return {{timeoutMs: number, memoryMb: number}} The ceiling
 */
export function ceilingFrom(env = process.env) {
	return {
		timeoutMs: positiveInt(env.RUNNER_MAX_TIMEOUT_MS, 30000),
		memoryMb: positiveInt(env.RUNNER_MAX_MEMORY_MB, 256),
	}
}

/**
 * The limits a run gets. A limit above the ceiling is refused, never cut
 * silently, so the runner bounds a call the same way OpenRegister does.
 *
 * @param {object} asked The request's `limits`
 * @param {{timeoutMs: number, memoryMb: number}} ceiling The runner's ceiling
 * @return {{timeoutMs: number, memoryMb: number, egress: string[]}} The limits
 * @throws {RangeError} When a limit is not a positive whole number or is above the ceiling
 */
export function limitsOf(asked, ceiling) {
	const source = asked && typeof asked === 'object' ? asked : {}
	const timeoutMs = whole(source.timeoutMs ?? DEFAULTS.timeoutMs, 'timeoutMs')
	const memoryMb = whole(source.memoryMb ?? DEFAULTS.memoryMb, 'memoryMb')
	refuseAboveCeiling({ timeoutMs, memoryMb }, ceiling)
	return {
		timeoutMs,
		memoryMb: Math.max(memoryMb, MIN_MEMORY_MB),
		egress: hostsOf(source.egress),
	}
}

/**
 * Refuse the first limit above the runner's ceiling, the timeout before the memory.
 *
 * @param {{timeoutMs: number, memoryMb: number}} limits The limits asked
 * @param {{timeoutMs: number, memoryMb: number}} ceiling The runner's ceiling
 * @return {void}
 * @throws {RangeError} When a limit is above the ceiling
 */
function refuseAboveCeiling(limits, ceiling) {
	for (const name of ['timeoutMs', 'memoryMb']) {
		if (limits[name] > ceiling[name]) {
			throw new RangeError(
				`${name} ${limits[name]} is above this runner's ceiling of ${ceiling[name]}`,
			)
		}
	}
}

/**
 * The egress host names, lower-cased; anything that is not a bare host name is refused.
 *
 * @param {unknown} egress The request's egress list
 * @return {string[]} The hosts
 * @throws {RangeError} When an entry is not a host name
 */
function hostsOf(egress) {
	if (egress === undefined || egress === null) {
		return []
	}
	if (!Array.isArray(egress)) {
		throw new RangeError('egress must be a list of host names')
	}
	return egress.map((host) => {
		if (
			typeof host !== 'string'
			|| !/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i.test(
				host,
			)
		) {
			throw new RangeError(`"${String(host)}" is not a host name`)
		}
		return host.toLowerCase()
	})
}

/**
 * A positive whole number, or a refusal naming the limit.
 *
 * @param {unknown} value The value
 * @param {string} name The limit's name
 * @return {number} The number
 */
function whole(value, name) {
	if (!Number.isInteger(value) || value < 1) {
		throw new RangeError(`${name} must be a positive whole number`)
	}
	return value
}

/**
 * An environment value as a positive integer, or the fallback.
 *
 * @param {string|undefined} value The value
 * @param {number} fallback The fallback
 * @return {number} The number
 */
function positiveInt(value, fallback) {
	const parsed = Number.parseInt(value ?? '', 10)
	return Number.isInteger(parsed) && parsed > 0 ? parsed : fallback
}
