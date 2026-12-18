import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EXPORT PDF HOUSE STYLE — end to end, on a stack with thematiq.
 *
 * openspec/changes/export-pdf-house-style task 3.1: set a document logo and a
 * footer line in thematiq's Documents block, export a list as PDF, and find the
 * footer text (and the logo) in the file.
 *
 * WHAT ONLY THIS LAYER CAN PROVE. The unit tests render the ODT with a fake
 * profile. Here the profile comes from thematiq itself, through the in-process
 * `DocumentStyleService` OpenRegister reads, and the PDF comes from a real office
 * conversion: a renamed service class or a footer the office server drops is
 * invisible to the unit tests and fails here.
 *
 * WHAT THE STACK NEEDS.
 *  - thematiq enabled (the spec skips, naming it, when its settings route 404s);
 *  - an office server that converts ODT to PDF (Collabora through richdocuments).
 *    A stack without one answers the export with 501 and the spec skips, naming
 *    it. `tests/e2e/ci/office-stand-in/` is a test-only Nextcloud app that
 *    converts with a local LibreOffice for stacks without Collabora;
 *  - `pdftotext` (poppler-utils) on the machine running Playwright, to read the
 *    text layer; `pdfimages` from the same package for the logo check.
 *
 * HERMETIC. It creates its own register, schema and objects, and puts
 * thematiq's footer line and document logo back as it found them.
 */
import { execFileSync } from 'node:child_process'
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { deflateSync } from 'node:zlib'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const DOCUMENT_STYLE = '/index.php/apps/thematiq/settings/document-style'

/** The footer line this run sets; unique, so an old export cannot satisfy it. */
const FOOTER_LINE = `Huisstijl e2e ${RUN}`

/** A 48x48 opaque PNG: big enough that the office server keeps it as an image. */
function logoPng(): Buffer {
	const size = 48
	const rows: Buffer[] = []
	for (let y = 0; y < size; y++) {
		const row = Buffer.alloc(1 + size * 3)
		for (let x = 0; x < size; x++) {
			row[1 + x * 3] = 0x15
			row[2 + x * 3] = (x * 5) & 0xff
			row[3 + x * 3] = (y * 5) & 0xff
		}
		rows.push(row)
	}
	const crcTable = Array.from({ length: 256 }, (_, n) => {
		let c = n
		for (let k = 0; k < 8; k++) {
			c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1
		}
		return c >>> 0
	})
	const crc32 = (buf: Buffer): number => {
		let c = 0xffffffff
		for (const byte of buf) {
			c = crcTable[(c ^ byte) & 0xff] ^ (c >>> 8)
		}
		return (c ^ 0xffffffff) >>> 0
	}
	const chunk = (type: string, data: Buffer): Buffer => {
		const len = Buffer.alloc(4)
		len.writeUInt32BE(data.length)
		const body = Buffer.concat([Buffer.from(type, 'ascii'), data])
		const crc = Buffer.alloc(4)
		crc.writeUInt32BE(crc32(body))
		return Buffer.concat([len, body, crc])
	}
	const header = Buffer.alloc(13)
	header.writeUInt32BE(size, 0)
	header.writeUInt32BE(size, 4)
	header[8] = 8
	header[9] = 2
	return Buffer.concat([
		Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
		chunk('IHDR', header),
		chunk('IDAT', deflateSync(Buffer.concat(rows))),
		chunk('IEND', Buffer.alloc(0)),
	])
}

/** Whether a poppler tool is on the PATH. */
function hasTool(tool: string): boolean {
	try {
		execFileSync(tool, ['-v'], { stdio: 'ignore' })
		return true
	} catch {
		return false
	}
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

/** The uuid an object create answers with, whichever shape it uses. */
function uuidOf(body: Record<string, unknown>): string {
	const self = (body['@self'] ?? {}) as Record<string, unknown>

	return String(self.id ?? body.id ?? body.uuid)
}

test.describe.configure({ mode: 'serial' })

test.describe('a PDF export carries the house style thematiq sets', () => {
	let admin: APIRequestContext
	let registerId: string
	let schemaId: string
	const objectUuids: string[] = []
	let previousFooterLine: string | null = null
	let previousLogo: boolean = false
	let work: string

	test.beforeAll(async () => {
		admin = await adminContext()
		work = mkdtempSync(join(tmpdir(), 'or-pdf-house-style-'))

		const settings = await admin.get(DOCUMENT_STYLE)
		test.skip(settings.status() === 404, 'thematiq is not enabled on this stack')
		expect(
			settings.ok(),
			`thematiq document-style settings: ${await settings.text()}`,
		).toBeTruthy()
		const before = await settings.json()
		previousFooterLine = String(before.footerLine ?? '')
		previousLogo = Boolean(before.assets?.logo)

		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e pdf house style register ${RUN}`,
				description: 'e2e',
			},
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e pdf house style schema ${RUN}`,
				description: 'e2e',
				properties: {
					zaaknummer: {
						type: 'string',
						title: 'Zaaknummer',
						maxLength: 64,
					},
					omschrijving: {
						type: 'string',
						title: 'Omschrijving',
						maxLength: 255,
					},
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		for (const row of [
			{ zaaknummer: `PDF-${RUN}-1`, omschrijving: 'eerste rij' },
			{ zaaknummer: `PDF-${RUN}-2`, omschrijving: 'tweede rij' },
		]) {
			const obj = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: row },
			)
			expect(
				obj.ok(),
				`object create failed: ${await obj.text()}`,
			).toBeTruthy()
			objectUuids.push(uuidOf(await obj.json()))
		}
	})

	test.afterAll(async () => {
		if (admin === undefined) {
			return
		}

		if (previousFooterLine !== null) {
			await admin.post(DOCUMENT_STYLE, {
				data: { footerLine: previousFooterLine },
			})
			if (previousLogo === false) {
				await admin.delete(`${DOCUMENT_STYLE}/logo`)
			}
		}

		for (const uuid of objectUuids) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}

		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}

		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}

		if (work) {
			rmSync(work, { recursive: true, force: true })
		}

		await admin.dispose()
	})

	// @e2e export-pdf-format::a-municipalitys-export-carries-its-logo-and-footer
	test('the footer line and the logo set in thematiq are in the exported list', async () => {
		test.skip(
			hasTool('pdftotext') === false,
			'pdftotext (poppler-utils) is not installed',
		)

		const footer = await admin.post(DOCUMENT_STYLE, {
			data: { footerLine: FOOTER_LINE },
		})
		expect(
			footer.ok(),
			`footer line save failed: ${await footer.text()}`,
		).toBeTruthy()
		expect((await footer.json()).footerLine).toBe(FOOTER_LINE)

		const logo = await admin.post(`${DOCUMENT_STYLE}/logo`, {
			multipart: {
				file: { name: 'logo.png', mimeType: 'image/png', buffer: logoPng() },
			},
		})
		expect(logo.ok(), `logo upload failed: ${await logo.text()}`).toBeTruthy()

		const exported = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/export?type=pdf`,
			{ headers: { Accept: 'application/pdf' } },
		)
		test.skip(
			exported.status() === 501,
			'no office server converts ODT to PDF on this stack',
		)
		expect(exported.status(), `PDF export: ${exported.status()}`).toBe(200)
		expect(exported.headers()['content-type']).toContain('application/pdf')

		const pdf = await exported.body()
		expect(pdf.subarray(0, 5).toString('latin1')).toBe('%PDF-')
		const file = join(work, 'export.pdf')
		writeFileSync(file, pdf)

		// pdftotext ends every page with a form feed. The footer line is unique to
		// this run, so finding it on every page proves the profile thematiq
		// answers now reached the file, not a leftover. (Cell text is not
		// asserted: the list's narrow columns wrap it mid-word.)
		const pages = execFileSync('pdftotext', ['-layout', file, '-'], {
			encoding: 'utf8',
		})
			.split('\f')
			.filter((page) => page.trim() !== '')
		expect(pages.length).toBeGreaterThan(0)
		pages.forEach((page, index) => {
			expect(page, `page ${index + 1} carries the footer line`).toContain(
				FOOTER_LINE,
			)
		})

		if (hasTool('pdfimages')) {
			const images = execFileSync('pdfimages', ['-list', file], {
				encoding: 'utf8',
			})
				.split('\n')
				.slice(2)
				.filter((line) => line.trim() !== '')
			expect(
				images.length,
				'the document logo is embedded as an image',
			).toBeGreaterThan(0)
		}
	})

	// The counter-proof: the footer line in the first test came from the profile, not from a leftover.
	test('without a footer line the export leaves it out', async () => {
		test.skip(
			hasTool('pdftotext') === false,
			'pdftotext (poppler-utils) is not installed',
		)

		const cleared = await admin.post(DOCUMENT_STYLE, {
			data: { footerLine: '' },
		})
		expect(
			cleared.ok(),
			`footer line clear failed: ${await cleared.text()}`,
		).toBeTruthy()

		const exported = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/export?type=pdf`,
			{ headers: { Accept: 'application/pdf' } },
		)
		test.skip(
			exported.status() === 501,
			'no office server converts ODT to PDF on this stack',
		)
		expect(exported.status()).toBe(200)

		const file = join(work, 'export-plain.pdf')
		writeFileSync(file, await exported.body())
		const text = execFileSync('pdftotext', ['-layout', file, '-'], {
			encoding: 'utf8',
		})
		expect(text).toContain('Page 1 /')
		expect(text).not.toContain(FOOTER_LINE)
	})
})
