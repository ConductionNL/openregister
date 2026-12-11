import { timingSafeEqual } from 'node:crypto'
/**
 * The flow-code-runner ExApp: `POST /run` and `GET /health` for OpenRegister,
 * plus the routes AppAPI calls on every ExApp.
 *
 * Every request must carry AppAPI's `AUTHORIZATION-APP-API` header signed with
 * this ExApp's `APP_SECRET`; only `GET /heartbeat` answers without it, as
 * AppAPI asks it before the app is registered.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { createServer } from 'node:http'
import { pathToFileURL } from 'node:url'
import { ceilingFrom } from './limits.js'
import { runCode, RunError } from './run.js'

/** The largest request body taken, in bytes. */
export const MAX_REQUEST_BYTES = 10 * 1024 * 1024

/**
 * Whether a request carries AppAPI's signature with this app's secret.
 *
 * @param {import('node:http').IncomingMessage} request The request
 * @param {string} secret The ExApp secret
 * @return {boolean} Whether it is signed
 */
export function isSigned(request, secret) {
	const header = request.headers['authorization-app-api']
	if (typeof header !== 'string' || secret === '') {
		return false
	}
	const decoded = Buffer.from(header, 'base64').toString('utf8')
	const given = Buffer.from(decoded.slice(decoded.indexOf(':') + 1))
	const expected = Buffer.from(secret)
	return decoded.includes(':') && given.length === expected.length && timingSafeEqual(given, expected)
}

/**
 * The request handler.
 *
 * @param {object} options The secret, the ceiling and the run seams
 * @param {string} options.secret The ExApp secret
 * @param {object} [options.runOptions] Passed to runCode
 * @return {Function} `(request, response) => void`
 */
export function handlerFor({ secret, runOptions = {} }) {
	return async (request, response) => {
		const path = new URL(request.url ?? '/', 'http://runner').pathname
		try {
			if (request.method === 'GET' && path === '/heartbeat') {
				return send(response, 200, { status: 'ok' })
			}
			if (!isSigned(request, secret)) {
				return send(response, 401, { error: 'unsigned request' })
			}
			if (request.method === 'GET' && path === '/health') {
				return send(response, 200, { status: 'ok' })
			}
			if (request.method === 'PUT' && path === '/enabled') {
				return send(response, 200, { error: '' })
			}
			if (request.method === 'POST' && path === '/init') {
				return send(response, 200, {})
			}
			if (request.method === 'POST' && path === '/run') {
				const body = await jsonBody(request)
				return send(response, 200, await runCode(body, runOptions))
			}
			return send(response, 404, { error: 'not found' })
		} catch (error) {
			if (error instanceof RunError) {
				return send(response, error.status, { error: error.message, logs: error.logs })
			}
			return send(response, 500, { error: 'the runner failed', logs: [] })
		}
	}
}

/**
 * The request body as JSON.
 *
 * @param {import('node:http').IncomingMessage} request The request
 * @return {Promise<object>} The body
 * @throws {RunError} When the body is too large or not JSON
 */
async function jsonBody(request) {
	const chunks = []
	let size = 0
	for await (const chunk of request) {
		size += chunk.length
		if (size > MAX_REQUEST_BYTES) {
			throw new RunError(`the request is larger than ${MAX_REQUEST_BYTES} bytes`, [], 413)
		}
		chunks.push(chunk)
	}
	try {
		return JSON.parse(Buffer.concat(chunks).toString('utf8'))
	} catch {
		throw new RunError('the request body is not JSON', [], 400)
	}
}

/**
 * Answer with JSON.
 *
 * @param {import('node:http').ServerResponse} response The response
 * @param {number} status The status
 * @param {object} data The body
 * @return {void}
 */
function send(response, status, data) {
	response.writeHead(status, { 'Content-Type': 'application/json' })
	response.end(JSON.stringify(data))
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
	const secret = process.env.APP_SECRET ?? ''
	if (secret === '') {
		console.error('APP_SECRET is not set; AppAPI sets it when it deploys the ExApp.')
		process.exit(1)
	}
	const port = Number.parseInt(process.env.APP_PORT ?? '23000', 10)
	const host = process.env.APP_HOST ?? '0.0.0.0'
	createServer(handlerFor({ secret, runOptions: { ceiling: ceilingFrom() } })).listen(port, host, () => {
		console.log(`flow-code-runner listening on ${host}:${port}`)
	})
}
