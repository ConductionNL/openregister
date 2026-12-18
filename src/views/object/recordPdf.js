/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * "Export PDF" on the record page: fetch the record's PDF and hand it to the
 * browser as a download, or answer the server's refusal.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

/**
 * The record PDF endpoint of a record address.
 *
 * @param {{register: string, schema: string, id: string}} address The record's address
 * @return {string} The URL
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
export function recordPdfUrl(address) {
	const parts = [address.register, address.schema, address.id].map(
		encodeURIComponent,
	)
	return `/index.php/apps/openregister/api/v1/objects/${parts.join('/')}/pdf`
}

/**
 * The file name the server gave, or the record id.
 *
 * @param {string|null} disposition The Content-Disposition header
 * @param {string} id The record id
 * @return {string} The file name
 */
function filenameOf(disposition, id) {
	const match = /filename="?([^";]+)"?/.exec(disposition || '')
	return match ? match[1] : `${id}.pdf`
}

/**
 * The server's message for a refused export, else the HTTP status.
 *
 * @param {Response} response The refused response
 * @return {Promise<string>} The message
 */
async function refusalMessage(response) {
	const body = await response.json().catch(() => ({}))
	return body.message || body.error || `HTTP ${response.status}`
}

/**
 * Fetch the PDF and save it.
 *
 * A refusal (no export right, no office server, a record out of reach) is
 * answered with the server's message instead of a download; nothing throws.
 *
 * @param {{register: string, schema: string, id: string}} address The record's address
 * @param {{fetchFn?: Function, saveFn?: Function}} [io] The fetch to use and what saves a blob under a file name
 * @return {Promise<{ok: boolean, message: string|null}>} Whether the PDF was saved, else the server's message
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
export async function downloadRecordPdf(
	address,
	{ fetchFn = globalThis.fetch, saveFn = saveBlob } = {},
) {
	try {
		return await savePdfResponse(await fetchRecordPdf(address, fetchFn), {
			id: address.id,
			saveFn,
		})
	} catch (error) {
		return { ok: false, message: errorMessage(error) }
	}
}

/**
 * Request the record PDF with the user's request token.
 *
 * @param {{register: string, schema: string, id: string}} address The record's address
 * @param {Function} fetchFn The fetch to use
 * @return {Promise<Response>} The response
 */
function fetchRecordPdf(address, fetchFn) {
	return fetchFn(recordPdfUrl(address), {
		headers: { requesttoken: globalThis.OC?.requestToken },
	})
}

/**
 * Save an accepted response's PDF, or answer a refusal with its message.
 *
 * @param {Response} response The response
 * @param {{id: string, saveFn: Function}} target The record id (the fallback file name) and what saves a blob under a file name
 * @return {Promise<{ok: boolean, message: string|null}>} The outcome
 */
async function savePdfResponse(response, { id, saveFn }) {
	if (!response.ok) {
		return { ok: false, message: await refusalMessage(response) }
	}

	saveFn(
		await response.blob(),
		filenameOf(response.headers?.get?.('Content-Disposition'), id),
	)
	return { ok: true, message: null }
}

/**
 * The message of a thrown error.
 *
 * @param {unknown} error The error
 * @return {string} Its message
 */
function errorMessage(error) {
	return error?.message || String(error)
}

/**
 * Save a blob through a temporary link.
 *
 * @param {Blob} blob The file
 * @param {string} filename Its name
 * @return {void}
 */
function saveBlob(blob, filename) {
	const url = URL.createObjectURL(blob)
	const link = document.createElement('a')
	link.href = url
	link.download = filename
	document.body.appendChild(link)
	link.click()
	link.remove()
	URL.revokeObjectURL(url)
}
