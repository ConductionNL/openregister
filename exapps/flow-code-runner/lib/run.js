/**
 * One run of a code step: a fresh isolate per call, the source as a function
 * body, the items in as JSON and out as JSON, dropped after the call.
 *
 * In `perItem` mode the source sees `item` and `itemIndex` and returns the
 * item (returning nothing keeps the item as the code left it). In `allItems`
 * mode it sees `items` and returns a list. `console.log` lines come back as
 * the run's logs. `fetch` exists only when the step declares egress hosts.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import ivm from 'isolated-vm'
import { boundFetch } from './egress.js'
import { ceilingFrom, limitsOf } from './limits.js'

/** The most log lines a run keeps, and the longest line. */
export const MAX_LOG_LINES = 200
export const MAX_LOG_LINE = 2000

/** A run that failed: the reason and the log lines up to the failure. */
export class RunError extends Error {
	/**
	 * @param {string} message The reason
	 * @param {string[]} logs The log lines
	 * @param {number} status The HTTP status the server answers with
	 */
	constructor(message, logs = [], status = 422) {
		super(message)
		this.logs = logs
		this.status = status
	}
}

/**
 * The code that runs inside the isolate around the authored source.
 *
 * @param {string} source The authored source
 * @param {boolean} withFetch Whether to define fetch
 * @return {string} The harness
 */
function harnessOf(source, withFetch) {
	return `
'use strict';
const __log = globalThis.__log; delete globalThis.__log;
const __fetch = globalThis.__fetch; delete globalThis.__fetch;
const __text = (args) => args.map((a) => typeof a === 'string' ? a : (() => { try { return JSON.stringify(a) } catch { return String(a) } })()).join(' ');
globalThis.console = Object.freeze({
	log: (...a) => __log.applySync(undefined, [__text(a)]),
	info: (...a) => __log.applySync(undefined, [__text(a)]),
	warn: (...a) => __log.applySync(undefined, ['warn: ' + __text(a)]),
	error: (...a) => __log.applySync(undefined, ['error: ' + __text(a)]),
});
${withFetch ? `globalThis.fetch = async (url, init) => {
	const answer = JSON.parse(await __fetch.apply(undefined, [String(url), JSON.stringify(init || {})], { result: { promise: true, copy: true } }));
	return { status: answer.status, ok: answer.status >= 200 && answer.status < 300, headers: answer.headers,
		text: async () => answer.body, json: async () => JSON.parse(answer.body) };
};` : ''}
const __perItem = async function (item, itemIndex) {
${source}
};
const __allItems = async function (items) {
${source}
};
globalThis.__run = async function (mode, input) {
	const items = JSON.parse(input);
	if (mode === 'allItems') {
		return JSON.stringify(await __allItems(items));
	}
	const out = [];
	for (let i = 0; i < items.length; i++) {
		const result = await __perItem(items[i], i);
		out.push(result === undefined ? items[i] : result);
	}
	return JSON.stringify(out);
};
`
}

/**
 * Run a code step.
 *
 * @param {object} request `{ source, mode, items, limits }`
 * @param {object} [options] Test seams and the ceiling
 * @param {{timeoutMs: number, memoryMb: number}} [options.ceiling] The runner's ceiling
 * @param {Function} [options.lookup] DNS lookup for egress
 * @param {Function} [options.fetchImpl] fetch for egress
 * @return {Promise<{items: object[], logs: string[], durationMs: number}>} The items the code returned
 * @throws {RunError} When the request is not one the runner takes, or the code fails
 */
export async function runCode(request, options = {}) {
	const { source, mode = 'perItem', items = [] } = request && typeof request === 'object' ? request : {}
	if (typeof source !== 'string' || source.trim() === '') {
		throw new RunError('a code step needs source code', [], 400)
	}
	if (mode !== 'perItem' && mode !== 'allItems') {
		throw new RunError('mode must be perItem or allItems', [], 400)
	}
	if (!Array.isArray(items)) {
		throw new RunError('items must be a list', [], 400)
	}
	let limits
	try {
		limits = limitsOf(request.limits, options.ceiling ?? ceilingFrom())
	} catch (error) {
		throw new RunError(error.message, [], 400)
	}

	const logs = []
	const started = Date.now()
	const isolate = new ivm.Isolate({ memoryLimit: limits.memoryMb })
	const controller = new AbortController()
	let timer
	try {
		const context = await isolate.createContext()
		const jail = context.global
		await jail.set('globalThis', jail.derefInto())
		await jail.set('__log', new ivm.Reference((line) => {
			if (logs.length < MAX_LOG_LINES) {
				logs.push(String(line).slice(0, MAX_LOG_LINE))
			}
		}))
		const withFetch = limits.egress.length > 0
		if (withFetch) {
			const send = boundFetch({ hosts: limits.egress, lookup: options.lookup, fetchImpl: options.fetchImpl })
			await jail.set('__fetch', new ivm.Reference(async (url, init) => {
				return JSON.stringify(await send(url, JSON.parse(init), controller.signal))
			}))
		}

		let script
		try {
			script = await isolate.compileScript(harnessOf(source, withFetch))
		} catch (error) {
			throw new RunError(`the code does not compile: ${error.message}`, logs)
		}
		await script.run(context, { timeout: limits.timeoutMs })

		const run = await jail.get('__run', { reference: true })
		const answer = run.apply(undefined, [mode, JSON.stringify(items)], {
			timeout: limits.timeoutMs,
			result: { promise: true, copy: true },
		})
		// The isolate's own timeout covers synchronous work; awaiting a fetch is bounded here.
		const deadline = new Promise((resolve, reject) => {
			timer = setTimeout(() => reject(new RunError(`the code ran longer than ${limits.timeoutMs} ms`, logs)), limits.timeoutMs)
		})
		const output = JSON.parse(await Promise.race([answer, deadline]))

		return { items: itemsOf(output, mode, logs), logs, durationMs: Date.now() - started }
	} catch (error) {
		throw failureOf(error, limits, logs, isolate)
	} finally {
		clearTimeout(timer)
		controller.abort()
		if (!isolate.isDisposed) {
			isolate.dispose()
		}
	}
}

/**
 * The returned items, refused when they are not a list of objects.
 *
 * @param {unknown} output What the code returned
 * @param {string} mode The mode
 * @param {string[]} logs The log lines
 * @return {object[]} The items
 */
function itemsOf(output, mode, logs) {
	if (!Array.isArray(output)) {
		throw new RunError(mode === 'allItems' ? 'the code must return a list of items' : 'the code returned no items', logs)
	}
	for (const item of output) {
		if (item === null || typeof item !== 'object' || Array.isArray(item)) {
			throw new RunError('the code returned an item that is not an object', logs)
		}
	}
	return output
}

/**
 * A failure as a RunError, naming a timeout or a memory overrun as such.
 *
 * @param {Error} error The error
 * @param {{timeoutMs: number, memoryMb: number}} limits The limits
 * @param {string[]} logs The log lines
 * @param {ivm.Isolate} isolate The isolate
 * @return {RunError} The failure
 */
function failureOf(error, limits, logs, isolate) {
	if (error instanceof RunError) {
		return error
	}
	const message = String(error?.message ?? error)
	if (/memory limit/i.test(message) || (isolate.isDisposed && !/timed out/i.test(message))) {
		return new RunError(`the code used more than ${limits.memoryMb} MB of memory`, logs)
	}
	if (/timed out/i.test(message)) {
		return new RunError(`the code ran longer than ${limits.timeoutMs} ms`, logs)
	}
	return new RunError(`the code failed: ${message}`, logs)
}
