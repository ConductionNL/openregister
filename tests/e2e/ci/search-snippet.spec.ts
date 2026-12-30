/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A SEARCH SHOWS THE PASSAGE THAT MATCHED, FROM THE PUBLISHED ANONYMISED COPY ONLY.
 *
 * @e2e zoeken-filteren::a-visitor-sees-why-a-document-matched
 *
 * Change `search-dutch-language-quality`, task 2.3 (REQ-SDL-002). An object on
 * a publicly readable schema gets a text attachment holding an e-mail address
 * and a phone number. The attachment is anonymised with the built-in regex
 * detector (verdict `clean`), and the anonymised copy is published. Then a
 * visitor without an account searches through the API with
 * `_content_search=true&_snippet=true`:
 *
 *   1. a word that is in both files answers a content snippet quoting the
 *      copy, with the word marked and the redacted address absent;
 *   2. the e-mail address, which only the original still holds, finds the
 *      object but gives no snippet, so the original's text never appears;
 *   3. once the copy is no longer published the row loses its snippet.
 *
 * HERMETIC BY CONSTRUCTION. The spec creates its own register, schema, object
 * and file, removes them afterwards and puts back every file setting it
 * changed. Text extraction is asked for directly (`POST /api/files/{id}/extract`)
 * so the run does not wait for cron. Uploads need files_antivirus with a
 * working scanner, as every upload path does.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'

const RUN = Math.random().toString(36).slice(2, 10)
// A word in the attachment and nowhere else; the run id keeps parallel runs apart.
const WORD = `omgevingsvergunning${RUN}`
const EMAIL = `j.devries.${RUN}@example.org`
const FILE_NAME = `nota-${RUN}.txt`
const TEXT = `Geachte heer,\nMail ${EMAIL} of bel 06-12345678 over de aanvraag voor de ${WORD}.\n`

/** The file settings this spec changes, so afterAll can put them back. */
const TOUCHED = [
	'entityRecognitionEnabled',
	'entityRecognitionMethod',
	'extractionScope',
	'extractionMode',
] as const

/** One row's `@self` as the search answers it. */
interface RowSelf {
	id: string
	matchedFileId?: number
	snippet?: { source: string; fileId?: number; property?: string; text: string }
}

let admin: APIRequestContext
let visitor: APIRequestContext
const before: Record<string, unknown> = {}
let requireReviewBefore = false
let registerId = ''
let schemaId = ''
let objectId = ''
let originalId = 0
let copyId = 0

/** The object base path. */
function objectPath(): string {
	return `${API}/objects/${registerId}/${schemaId}/${objectId}`
}

/** Search as the visitor, with content search and snippets, and return the rows' `@self`. */
async function visitorSearch(term: string, snippet = true): Promise<RowSelf[]> {
	const params: Record<string, string> = { _search: term, _content_search: 'true' }
	if (snippet === true) {
		params._snippet = 'true'
	}
	const res = await visitor.get(`${API}/objects/${registerId}/${schemaId}`, {
		params,
	})
	expect(
		res.status(),
		`the visitor's search was refused: ${await res.text()}`,
	).toBe(200)
	return ((await res.json()).results as Array<{ '@self': RowSelf }>).map(
		(row) => row['@self'],
	)
}

/** Publish or depublish the anonymised copy. */
async function setCopyPublished(published: boolean): Promise<void> {
	const res = await admin.post(`${objectPath()}/files/batch`, {
		data: {
			action: published === true ? 'publish' : 'depublish',
			fileIds: [copyId],
		},
	})
	expect(
		res.status(),
		`changing the copy's publication failed: ${await res.text()}`,
	).toBe(200)
	expect((await res.json()).summary.failed).toBe(0)
}

test.describe
	.serial('search-dutch-language-quality 2.3: the matched passage comes from the published anonymised copy', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		visitor = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: { Accept: 'application/json' },
		})

		const settings = await admin.get(`${API}/settings/files`)
		expect(
			settings.status(),
			`reading the file settings failed: ${await settings.text()}`,
		).toBe(200)
		const stored = await settings.json()
		for (const key of TOUCHED) {
			before[key] = stored[key]
		}
		requireReviewBefore =
			(stored.anonymisation as Record<string, unknown> | undefined)
				?.requireReview === true
		const prepared = await admin.patch(`${API}/settings/files`, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
				extractionScope: 'all',
				extractionMode: 'immediate',
				anonymisation: { requireReview: false },
			},
		})
		expect(
			prepared.status(),
			`preparing the file settings failed: ${await prepared.text()}`,
		).toBe(200)

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e search snippet ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e search snippet schema ${RUN}`,
				description: 'e2e',
				properties: {
					title: { type: 'string', title: 'Title', maxLength: 255 },
				},
				authorization: { read: ['public'] },
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		const own = await admin.patch(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schemaId)] },
		})
		expect(
			own.ok(),
			`attaching the schema failed: ${await own.text()}`,
		).toBeTruthy()

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Besluit Dorpsstraat ${RUN}` },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const objBody = await obj.json()
		objectId = String(objBody['@self']?.id ?? objBody.id)

		const upload = await admin.post(`${objectPath()}/folder/upload`, {
			multipart: {
				path: '',
				'files[]': {
					name: FILE_NAME,
					mimeType: 'text/plain',
					buffer: Buffer.from(TEXT),
				},
			},
		})
		expect(upload.status(), `upload failed: ${await upload.text()}`).toBe(201)
		originalId = Number((await upload.json()).stored[0].id)

		const extracted = await admin.post(`${API}/files/${originalId}/extract`)
		expect(
			extracted.status(),
			`extracting the original failed: ${await extracted.text()}`,
		).toBe(200)

		const anonymised = await admin.post(`${API}/files/${originalId}/anonymize`)
		expect(
			anonymised.status(),
			`anonymising failed: ${await anonymised.text()}`,
		).toBe(200)
		const anonymisedBody = await anonymised.json()
		expect(
			anonymisedBody.verification.verdict,
			'the copy was not verified clean',
		).toBe('clean')
		copyId = Number(anonymisedBody.anonymized_file_id)

		const copyExtracted = await admin.post(`${API}/files/${copyId}/extract`)
		expect(
			copyExtracted.status(),
			`extracting the copy failed: ${await copyExtracted.text()}`,
		).toBe(200)

		await setCopyPublished(true)
	})

	test.afterAll(async () => {
		if (objectId) {
			await admin.delete(objectPath())
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		await admin.patch(`${API}/settings/files`, {
			data: {
				...before,
				anonymisation: { requireReview: requireReviewBefore },
			},
		})
		await admin.dispose()
		await visitor.dispose()
	})

	// @e2e zoeken-filteren::a-visitor-sees-why-a-document-matched
	test('a visitor sees the marked passage from the anonymised copy, never the redacted address', async () => {
		const rows = await visitorSearch(WORD)

		expect(rows, JSON.stringify(rows)).toHaveLength(1)
		expect(rows[0].id).toBe(objectId)
		const snippet = rows[0].snippet
		expect(snippet, 'the row carries no snippet').toBeDefined()
		expect(snippet?.source).toBe('content')
		expect(
			snippet?.fileId,
			'the snippet does not quote the anonymised copy',
		).toBe(copyId)
		expect(snippet?.text).toContain(`<mark>${WORD}</mark>`)
		expect(snippet?.text).not.toContain(EMAIL)
		expect(snippet?.text).not.toContain('06-12345678')
		expect(snippet!.text.length).toBeLessThanOrEqual(300)
	})

	test('a search that matches only the original finds the object but quotes nothing', async () => {
		const rows = await visitorSearch(EMAIL)

		expect(
			rows,
			'the e-mail address in the original should still find the object',
		).toHaveLength(1)
		expect(
			rows[0].matchedFileId,
			'the hit should come through the original',
		).toBe(originalId)
		expect(rows[0].snippet, JSON.stringify(rows[0].snippet)).toBeUndefined()
	})

	test('without _snippet no row carries a snippet, and an unpublished copy is not quoted', async () => {
		const plain = await visitorSearch(WORD, false)
		expect(plain).toHaveLength(1)
		expect(plain[0].snippet).toBeUndefined()

		await setCopyPublished(false)
		const unpublished = await visitorSearch(WORD)
		expect(unpublished).toHaveLength(1)
		expect(
			unpublished[0].snippet,
			'a copy that is not published was quoted',
		).toBeUndefined()
	})
})
