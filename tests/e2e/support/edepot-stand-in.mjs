/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A stand-in e-Depot for the `rest_api` transport.
 *
 * `RestApiTransport` POSTs the package as a multipart part named `sip` to the
 * configured endpoint and reads `{reference}` (or `{id}`) from a 2xx answer;
 * a GET is its connection probe. This server does exactly that much: it keeps
 * every package it received, answers with an ingest reference, and can be told
 * to refuse (HTTP 503) so a test can play an e-Depot that is down.
 *
 * The transport uses its own Guzzle client, not Nextcloud's outbound client, so
 * a loopback endpoint is reachable from the instance when both run on one host.
 *
 * Used two ways:
 *   - imported by tests/e2e/workflows/archival-transfer-hardening-hermetic.spec.ts, which
 *     starts it in-process on a free port;
 *   - run by hand (the Newman collections send no package, so they do not need it):
 *       node tests/e2e/support/edepot-stand-in.mjs 8765
 */
import http from 'node:http'
import zlib from 'node:zlib'

/**
 * Read the entries of a zip archive (stored or deflated) into a name to bytes map.
 *
 * @param {Buffer} buf The archive bytes
 * @return {Map<string, Buffer>} Every file entry, by its path in the archive
 */
export function readZip(buf) {
	let eocd = -1
	for (let i = buf.length - 22; i >= Math.max(0, buf.length - 65557); i--) {
		if (buf.readUInt32LE(i) === 0x06054b50) {
			eocd = i
			break
		}
	}
	if (eocd < 0) {
		throw new Error('not a zip archive: no end-of-central-directory record')
	}
	const count = buf.readUInt16LE(eocd + 10)
	let p = buf.readUInt32LE(eocd + 16)
	const entries = new Map()
	for (let n = 0; n < count; n++) {
		if (buf.readUInt32LE(p) !== 0x02014b50) {
			throw new Error('corrupt zip central directory')
		}
		const method = buf.readUInt16LE(p + 10)
		const compressed = buf.readUInt32LE(p + 20)
		const nameLength = buf.readUInt16LE(p + 28)
		const extraLength = buf.readUInt16LE(p + 30)
		const commentLength = buf.readUInt16LE(p + 32)
		const local = buf.readUInt32LE(p + 42)
		const name = buf.toString('utf8', p + 46, p + 46 + nameLength)
		const dataStart = local + 30 + buf.readUInt16LE(local + 26) + buf.readUInt16LE(local + 28)
		const raw = buf.subarray(dataStart, dataStart + compressed)
		if (!name.endsWith('/')) {
			entries.set(name, method === 8 ? zlib.inflateRawSync(raw) : Buffer.from(raw))
		}
		p += 46 + nameLength + extraLength + commentLength
	}
	return entries
}

/**
 * Pull the file part named `sip` out of a multipart/form-data body.
 *
 * @param {Buffer} body The request body
 * @param {string} contentType The request's Content-Type header
 * @return {{filename: string, bytes: Buffer}|null} The package, or null when absent
 */
function sipPart(body, contentType) {
	const match = /boundary=(?:"([^"]+)"|([^;]+))/i.exec(contentType || '')
	if (!match) {
		return null
	}
	const boundary = Buffer.from(`--${match[1] || match[2]}`)
	let start = body.indexOf(boundary)
	while (start !== -1) {
		const next = body.indexOf(boundary, start + boundary.length)
		if (next === -1) {
			break
		}
		const part = body.subarray(start + boundary.length + 2, next - 2)
		const headerEnd = part.indexOf('\r\n\r\n')
		const headers = part.subarray(0, headerEnd).toString('utf8')
		if (/name="sip"/i.test(headers)) {
			const filename = (/filename="([^"]*)"/i.exec(headers) || [])[1] || ''
			return { filename, bytes: Buffer.from(part.subarray(headerEnd + 4)) }
		}
		start = next
	}
	return null
}

/**
 * Start a stand-in e-Depot.
 *
 * @param {{port?: number, host?: string}} [options] Where to listen; port 0 picks a free one
 * @return {Promise<{url: string, port: number, received: Array<object>, refuse: (on: boolean) => void, close: () => Promise<void>}>}
 * The running stand-in: its URL, every package it accepted or refused, a switch to refuse, and a close
 */
export async function startEdepotStandIn({ port = 0, host = '127.0.0.1' } = {}) {
	const received = []
	let refusing = false
	let sequence = 0

	const server = http.createServer((req, res) => {
		const chunks = []
		req.on('data', (c) => chunks.push(c))
		req.on('end', () => {
			if (req.method !== 'POST') {
				res.writeHead(200, { 'Content-Type': 'application/json' })
				res.end(JSON.stringify({ status: 'ok' }))
				return
			}
			const sip = sipPart(Buffer.concat(chunks), req.headers['content-type'])
			const entry = {
				at: new Date().toISOString(),
				headers: req.headers,
				filename: sip?.filename ?? '',
				bytes: sip?.bytes ?? Buffer.alloc(0),
				refused: refusing || sip === null,
				reference: null,
			}
			received.push(entry)
			if (entry.refused) {
				res.writeHead(sip === null ? 400 : 503, { 'Content-Type': 'application/json' })
				res.end(JSON.stringify({ error: sip === null ? 'no sip part' : 'e-Depot unavailable' }))
				return
			}
			sequence += 1
			entry.reference = `EDEPOT-STANDIN-${process.pid}-${sequence}`
			res.writeHead(201, { 'Content-Type': 'application/json' })
			res.end(JSON.stringify({ reference: entry.reference, status: 'accepted' }))
		})
	})

	await new Promise((resolve, reject) => {
		server.once('error', reject)
		server.listen(port, host, resolve)
	})
	const bound = server.address().port

	return {
		url: `http://${host}:${bound}/ingest`,
		port: bound,
		received,
		refuse: (on) => {
			refusing = on
		},
		close: () => new Promise((resolve) => {
			server.closeAllConnections?.()
			server.close(() => resolve())
		}),
	}
}

// Run by hand: `node edepot-stand-in.mjs [port]`. (No import.meta: Playwright loads this file as CommonJS.)
if ((process.argv[1] || '').endsWith('edepot-stand-in.mjs')) {
	startEdepotStandIn({ port: Number(process.argv[2] || 0) }).then((standIn) => {
		console.log(`e-Depot stand-in listening at ${standIn.url}`)
	})
}
