import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A PHRASE INSIDE ONE MEMBER OF A ZIP FINDS THAT MEMBER BY ITS PATH.
 *
 * Change `archive-members-are-searchable`, task 3.2 (REQ-AMS-002, REQ-AMS-003):
 * upload a zip to an object, extract it through the API, read the archive
 * report, then search a phrase that is only in one member. The hit names the
 * zip, the member path and the owning object, through the object search
 * (`_content_search`) and through Nextcloud's unified search endpoint.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema and object as
 * the admin and removes them. The zip is built here, stored (no compression),
 * so no fixture file or zip library is needed. The extraction is asked for
 * directly (`POST /api/files/{id}/extract`) so the run does not depend on cron.
 * Uploads need a working malware scanner (tests/integration/ci/files-antivirus.sh).
 */
import { crc32 } from 'node:zlib'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const SEARCH = '/ocs/v2.php/search/providers/openregister_objects/search'

// A phrase that is in one member and nowhere else; the run id keeps two runs apart.
const WORD = `lindelaankap${RUN}`
const ZIP_NAME = `bezwaren-${RUN}.zip`
const MEMBER = 'brieven/bezwaar-2024.txt'
const OTHER_MEMBER = 'inventaris.txt'
const OBJECT_TITLE = `Dossier Lindelaan ${RUN}`

/**
 * A zip of the given members, stored without compression.
 *
 * @param members Path inside the archive to its text.
 * @return The archive bytes.
 */
function storedZip(members: Record<string, string>): Buffer {
	const local: Buffer[] = []
	const central: Buffer[] = []
	let offset = 0
	for (const [path, text] of Object.entries(members)) {
		const name = Buffer.from(path, 'utf8')
		const data = Buffer.from(text, 'utf8')
		const crc = crc32(data)

		const header = Buffer.alloc(30)
		header.writeUInt32LE(0x04034b50, 0)
		header.writeUInt16LE(20, 4)
		header.writeUInt32LE(crc, 14)
		header.writeUInt32LE(data.length, 18)
		header.writeUInt32LE(data.length, 22)
		header.writeUInt16LE(name.length, 26)
		local.push(header, name, data)

		const entry = Buffer.alloc(46)
		entry.writeUInt32LE(0x02014b50, 0)
		entry.writeUInt16LE(20, 4)
		entry.writeUInt16LE(20, 6)
		entry.writeUInt32LE(crc, 16)
		entry.writeUInt32LE(data.length, 20)
		entry.writeUInt32LE(data.length, 24)
		entry.writeUInt16LE(name.length, 28)
		entry.writeUInt32LE(offset, 42)
		central.push(entry, name)

		offset += header.length + name.length + data.length
	}

	const directory = Buffer.concat(central)
	const end = Buffer.alloc(22)
	end.writeUInt32LE(0x06054b50, 0)
	end.writeUInt16LE(Object.keys(members).length, 8)
	end.writeUInt16LE(Object.keys(members).length, 10)
	end.writeUInt32LE(directory.length, 12)
	end.writeUInt32LE(offset, 16)

	return Buffer.concat([...local, directory, end])
}

/** Build an API context authenticated as the admin. */
async function adminContext(): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe('archive-members-are-searchable: a phrase in one zip member finds that member', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let objectId = ''
	let fileId = ''

	test.beforeAll(async () => {
		admin = await adminContext()

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e archive members ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e archive members schema ${RUN}`,
				description: 'e2e',
				properties: {
					title: { type: 'string', title: 'Title', maxLength: 255 },
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		// The register must own the schema: the search skips a schema no register lists.
		const own = await admin.patch(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schemaId)] },
		})
		expect(
			own.ok(),
			`attaching the schema failed: ${await own.text()}`,
		).toBeTruthy()

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: OBJECT_TITLE },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const objBody = await obj.json()
		objectId = String(objBody['@self']?.id ?? objBody.id)

		const zip = storedZip({
			[MEMBER]: `Bezwaar tegen de ${WORD} aan de Lindelaan, ingediend door een bewoner.`,
			[OTHER_MEMBER]: 'Een inventaris zonder het gezochte woord.',
		})
		const stored = await admin.post(
			`${API}/objects/${registerId}/${schemaId}/${objectId}/folder/upload`,
			{
				multipart: {
					path: '',
					'files[]': {
						name: ZIP_NAME,
						mimeType: 'application/zip',
						buffer: zip,
					},
				},
			},
		)
		expect(stored.status(), `upload failed: ${await stored.text()}`).toBe(201)
		fileId = String((await stored.json()).stored[0].id)

		const extracted = await admin.post(`${API}/files/${fileId}/extract`)
		expect(
			extracted.status(),
			`extraction failed: ${await extracted.text()}`,
		).toBe(200)
	})

	test.afterAll(async () => {
		if (objectId) {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
	})

	test('the extraction reports the archive complete with both members', async () => {
		const res = await admin.get(`${API}/files/${fileId}/extraction-status`)
		expect(res.status(), await res.text()).toBe(200)
		const data = (await res.json()).data
		expect(data.extractionStatus).toBe('completed')
		expect(data.archive).toMatchObject({
			type: 'application/zip',
			status: 'complete',
			members: 2,
			unread: [],
		})
	})

	test('the object search names the zip and the member the phrase is in', async () => {
		const res = await admin.get(`${API}/objects/${registerId}/${schemaId}`, {
			params: { _search: WORD, _content_search: 'true' },
		})
		expect(res.status(), await res.text()).toBe(200)
		const rows = (await res.json()).results as Array<{
			'@self': Record<string, unknown>
		}>
		expect(rows, JSON.stringify(rows)).toHaveLength(1)
		expect(rows[0]['@self'].id).toBe(objectId)
		expect(rows[0]['@self'].matchedFile).toBe(ZIP_NAME)
		expect(String(rows[0]['@self'].matchedFileId)).toBe(fileId)
		expect(rows[0]['@self'].matchedMember).toBe(MEMBER)
	})

	test('the unified search hit names the zip, the member path and the owning object', async () => {
		const res = await admin.get(SEARCH, {
			params: { format: 'json', term: WORD },
		})
		expect(res.status(), await res.text()).toBe(200)
		const entries = (await res.json()).ocs.data.entries as Array<{
			title: string
			subline: string
			resourceUrl: string
			attributes: Record<string, string>
		}>
		const fileHits = entries.filter((e) => e.attributes.kind === 'file')
		expect(fileHits, JSON.stringify(entries)).toHaveLength(1)

		const hit = fileHits[0]
		expect(hit.title).toBe(`${ZIP_NAME} › ${MEMBER}`)
		expect(hit.attributes.fileId).toBe(fileId)
		expect(hit.attributes.fileName).toBe(ZIP_NAME)
		expect(hit.attributes.member).toBe(MEMBER)
		expect(hit.subline).toContain(WORD)
		expect(hit.subline).toContain(OBJECT_TITLE)
		expect(hit.resourceUrl).toContain(objectId)
	})
})
