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

/** The harness part that hands `console` to the code, its lines going to `__log`. */
const CONSOLE_SHIM = `
const __log = globalThis.__log; delete globalThis.__log;
const __fetch = globalThis.__fetch; delete globalThis.__fetch;
const __text = (args) => args.map((a) => typeof a === 'string' ? a : (() => { try { return JSON.stringify(a) } catch { return String(a) } })()).join(' ');
globalThis.console = Object.freeze({
	log: (...a) => __log.applySync(undefined, [__text(a)]),
	info: (...a) => __log.applySync(undefined, [__text(a)]),
	warn: (...a) => __log.applySync(undefined, ['warn: ' + __text(a)]),
	error: (...a) => __log.applySync(undefined, ['error: ' + __text(a)]),
});
`

/** The harness part that defines `fetch` over `__fetch`, for a step with egress hosts. */
const FETCH_SHIM = `globalThis.fetch = async (url, init) => {
	const answer = JSON.parse(await __fetch.apply(undefined, [String(url), JSON.stringify(init || {})], { result: { promise: true, copy: true } }));
	return { status: answer.status, ok: answer.status >= 200 && answer.status < 300, headers: answer.headers,
		text: async () => answer.body, json: async () => JSON.parse(answer.body) };
};`

/** The harness part that runs the code per item or on all items, JSON in and out. */
const RUN_SHIM = `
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

/**
 * The code that runs inside the isolate around the authored source.
 *
 * @param {string} source The authored source
 * @param {boolean} withFetch Whether to define fetch
 * @return {string} The harness
 */
function harnessOf(source, withFetch) {
	return `
'use strict';${CONSOLE_SHIM}${withFetch ? FETCH_SHIM : ''}
const __perItem = async function (item, itemIndex) {
${source}
};
const __allItems = async function (items) {
${source}
};${RUN_SHIM}`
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
	const run = startRun(jobOf(request, options))
	const started = Date.now()
	try {
		const output = await execute(run, options)
		return {
			items: itemsOf(output, run),
			logs: run.logs,
			durationMs: Date.now() - started,
		}
	} catch (error) {
		throw failureOf(error, run)
	} finally {
		disposeRun(run)
	}
}

/**
 * Stop a run's timer and fetches and free its isolate.
 *
 * @param {{timer: object, controller: AbortController, isolate: object}} run The run
 * @return {void}
 */
function disposeRun(run) {
	clearTimeout(run.timer)
	run.controller.abort()
	if (!run.isolate.isDisposed) {
		run.isolate.dispose()
	}
}

/**
 * A run of a job: its logs, a fresh isolate within its memory limit, the
 * controller that cancels its fetches and the timer of its deadline.
 *
 * @param {{limits: {memoryMb: number}}} job The job
 * @return {object} The run
 */
function startRun(job) {
	return {
		...job,
		logs: [],
		isolate: new ivm.Isolate({ memoryLimit: job.limits.memoryMb }),
		controller: new AbortController(),
		timer: undefined,
	}
}

/** The modes a code step runs in. */
const MODES = ['perItem', 'allItems']

/**
 * The request as a job the runner takes: its source, mode, items and limits.
 *
 * @param {object} request `{ source, mode, items, limits }`
 * @param {object} options The ceiling, under `ceiling`
 * @return {{source: string, mode: string, items: object[], limits: object}} The job
 * @throws {RunError} With status 400 when the request is not one the runner takes
 */
function jobOf(request, options) {
	const fields = fieldsOf(request)
	const refusal = refusalOf(fields)
	if (refusal !== null) {
		throw new RunError(refusal, [], 400)
	}
	return { ...fields, limits: limitsFor(request, options) }
}

/**
 * Why the runner does not take a request, or null when it does.
 *
 * @param {{source: unknown, mode: unknown, items: unknown}} fields The request's fields
 * @return {string|null} The reason
 */
function refusalOf(fields) {
	if (typeof fields.source !== 'string' || fields.source.trim() === '') {
		return 'a code step needs source code'
	}
	if (!MODES.includes(fields.mode)) {
		return 'mode must be perItem or allItems'
	}
	return Array.isArray(fields.items) ? null : 'items must be a list'
}

/**
 * The source, mode and items of a request, the mode `perItem` and the items
 * none when it names them not.
 *
 * @param {unknown} request The request
 * @return {{source: unknown, mode: unknown, items: unknown}} The fields
 */
function fieldsOf(request) {
	const {
		source,
		mode = 'perItem',
		items = [],
	} = request && typeof request === 'object' ? request : {}
	return { source, mode, items }
}

/**
 * The request's limits within the runner's ceiling.
 *
 * @param {object} request The request
 * @param {object} options The ceiling, under `ceiling`
 * @return {{timeoutMs: number, memoryMb: number, egress: string[]}} The limits
 * @throws {RunError} With status 400 when a limit is refused
 */
function limitsFor(request, options) {
	try {
		return limitsOf(request.limits, options.ceiling ?? ceilingFrom())
	} catch (error) {
		throw new RunError(error.message, [], 400)
	}
}

/**
 * Compile the harness in a fresh context and run the code on the items.
 *
 * @param {object} run The run: job, logs, isolate, abort controller and timer
 * @param {object} options The egress seams
 * @return {Promise<unknown>} What the code returned
 */
async function execute(run, options) {
	const { context, withFetch } = await contextFor(run, options)
	const script = await compile(run, withFetch)
	await script.run(context, { timeout: run.limits.timeoutMs })

	const entry = await context.global.get('__run', { reference: true })
	const answer = entry.apply(undefined, [run.mode, JSON.stringify(run.items)], {
		timeout: run.limits.timeoutMs,
		result: { promise: true, copy: true },
	})
	return JSON.parse(await Promise.race([answer, deadlineOf(run)]))
}

/**
 * A fresh context in the run's isolate holding what the harness takes:
 * `__log`, and `__fetch` when the step declares egress hosts.
 *
 * @param {object} run The run
 * @param {object} options The egress seams
 * @return {Promise<{context: ivm.Context, withFetch: boolean}>} The context, and whether it has fetch
 */
async function contextFor(run, options) {
	const context = await run.isolate.createContext()
	const jail = context.global
	await jail.set('globalThis', jail.derefInto())
	await jail.set('__log', new ivm.Reference((line) => keepLog(run.logs, line)))
	const withFetch = run.limits.egress.length > 0
	if (withFetch) {
		await jail.set('__fetch', fetchReference(run, options))
	}
	return { context, withFetch }
}

/**
 * Keep a log line, cut to MAX_LOG_LINE, while fewer than MAX_LOG_LINES are kept.
 *
 * @param {string[]} logs The log lines
 * @param {unknown} line The line
 * @return {void}
 */
function keepLog(logs, line) {
	if (logs.length < MAX_LOG_LINES) {
		logs.push(String(line).slice(0, MAX_LOG_LINE))
	}
}

/**
 * The `__fetch` the harness wraps: a fetch bound to the step's egress hosts,
 * cancelled when the run ends.
 *
 * @param {object} run The run
 * @param {object} options The `lookup` and `fetchImpl` seams
 * @return {ivm.Reference} The reference
 */
function fetchReference(run, options) {
	const send = boundFetch({
		hosts: run.limits.egress,
		lookup: options.lookup,
		fetchImpl: options.fetchImpl,
	})
	return new ivm.Reference(async (url, init) => {
		return JSON.stringify(
			await send(url, JSON.parse(init), run.controller.signal),
		)
	})
}

/**
 * The compiled harness around the run's source.
 *
 * @param {object} run The run
 * @param {boolean} withFetch Whether to define fetch
 * @return {Promise<ivm.Script>} The script
 * @throws {RunError} When the code does not compile
 */
async function compile(run, withFetch) {
	try {
		return await run.isolate.compileScript(harnessOf(run.source, withFetch))
	} catch (error) {
		throw new RunError(`the code does not compile: ${error.message}`, run.logs)
	}
}

/**
 * A promise that rejects at the run's timeout. The isolate's own timeout covers
 * synchronous work; awaiting a fetch is bounded here.
 *
 * @param {object} run The run; its timer is set so the run can clear it
 * @return {Promise<never>} The deadline
 */
function deadlineOf(run) {
	return new Promise((resolve, reject) => {
		run.timer = setTimeout(
			() =>
				reject(
					new RunError(
						`the code ran longer than ${run.limits.timeoutMs} ms`,
						run.logs,
					),
				),
			run.limits.timeoutMs,
		)
	})
}

/**
 * The returned items, refused when they are not a list of objects.
 *
 * @param {unknown} output What the code returned
 * @param {{mode: string, logs: string[]}} run The run
 * @return {object[]} The items
 */
function itemsOf(output, run) {
	if (!Array.isArray(output)) {
		throw new RunError(notAListReason(run), run.logs)
	}
	if (output.some(isNotAnObject)) {
		throw new RunError(
			'the code returned an item that is not an object',
			run.logs,
		)
	}
	return output
}

/**
 * Why a result that is not a list is refused.
 *
 * @param {{mode: string}} run The run
 * @return {string} The reason
 */
function notAListReason(run) {
	return run.mode === 'allItems'
		? 'the code must return a list of items'
		: 'the code returned no items'
}

/**
 * Whether a value is not a plain object.
 *
 * @param {unknown} item The value
 * @return {boolean} True when it is not an object
 */
function isNotAnObject(item) {
	return item === null || typeof item !== 'object' || Array.isArray(item)
}

/**
 * A failure as a RunError, naming a timeout or a memory overrun as such.
 *
 * @param {Error} error The error
 * @param {{limits: {timeoutMs: number, memoryMb: number}, logs: string[], isolate: ivm.Isolate}} run The run
 * @return {RunError} The failure
 */
function failureOf(error, run) {
	if (error instanceof RunError) {
		return error
	}
	return new RunError(reasonOf(String(error?.message ?? error), run), run.logs)
}

/**
 * The reason a run failed: a memory overrun (also a disposed isolate that did
 * not time out), a timeout, or the code's own error.
 *
 * @param {string} message The error's message
 * @param {{limits: {timeoutMs: number, memoryMb: number}, isolate: ivm.Isolate}} run The run
 * @return {string} The reason
 */
function reasonOf(message, run) {
	const timedOut = /timed out/i.test(message)
	if (/memory limit/i.test(message) || (run.isolate.isDisposed && !timedOut)) {
		return `the code used more than ${run.limits.memoryMb} MB of memory`
	}
	return timedOut
		? `the code ran longer than ${run.limits.timeoutMs} ms`
		: `the code failed: ${message}`
}
