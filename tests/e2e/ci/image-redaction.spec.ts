/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A NAME ON A SCAN IS BURNED INTO THE PIXELS — end to end.
 *
 * openspec/changes/anonymisation-image-seam task 4.3. A JPEG of a letter is
 * uploaded with the text an OCR engine read from it and the box of every word
 * (`PUT /api/files/{id}/text`). An officer marks the name as a PERSON, and the
 * anonymised copy has the name's region filled, while the rest of the page is
 * untouched.
 *
 * HERMETIC BY CONSTRUCTION. No OCR engine and no detector: the words are
 * provided, the finding is added by hand, and the pixels are read back in the
 * browser. afterAll deletes the fixture and its copy.
 *
 * @e2e openspec/specs/image-anonymisation/spec.md#scenario-an-ocr-engine-gives-a-scan-its-words-over-http
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import fs from 'fs'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const DAV = `/remote.php/dav/files/${encodeURIComponent(ADMIN)}`

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)
const FILE_NAME = `image-redaction-${RUN}.jpg`
const COPY_NAME = FILE_NAME.replace(/\.jpg$/, '_anonymized.jpg')

/**
 * The fixture is 400 x 200, white, with a grey block (x 40-159, y 80-99) where the name stands.
 * The words' boxes cover that block, relative to the image.
 */
const FIXTURE = fs.readFileSync(
	path.resolve(__dirname, '..', 'fixtures', 'image-redaction-letter.jpg'),
)
const TEXT = 'Geachte heer Jan Jansen, uw aanvraag is ontvangen.'
const WORDS = [
	{ text: 'Geachte', page: 1, box: { x: 0.1, y: 0.15, w: 0.17, h: 0.08 } },
	{ text: 'heer', page: 1, box: { x: 0.3, y: 0.15, w: 0.1, h: 0.08 } },
	{ text: 'Jan', page: 1, box: { x: 0.1, y: 0.4, w: 0.12, h: 0.1 } },
	{ text: 'Jansen,', page: 1, box: { x: 0.25, y: 0.4, w: 0.15, h: 0.1 } },
	{ text: 'uw', page: 1, box: { x: 0.1, y: 0.7, w: 0.06, h: 0.08 } },
	{ text: 'aanvraag', page: 1, box: { x: 0.18, y: 0.7, w: 0.2, h: 0.08 } },
	{ text: 'is', page: 1, box: { x: 0.4, y: 0.7, w: 0.04, h: 0.08 } },
	{ text: 'ontvangen.', page: 1, box: { x: 0.46, y: 0.7, w: 0.22, h: 0.08 } },
]

let admin: APIRequestContext
let fileId = 0

/**
 * The grey level of pixels of a JPEG, decoded by the browser.
 *
 * @param page   A page to decode in
 * @param jpeg   The image bytes
 * @param points The [x, y] pixels to read
 * @return The red channel of each pixel (the fixture is grey, so one channel is enough)
 */
async function greyAt(
	page: Page,
	jpeg: Buffer,
	points: Array<[number, number]>,
): Promise<number[]> {
	return await page.evaluate(
		async ({ src, points }) => {
			const image = new Image()
			image.src = src
			await image.decode()
			const canvas = document.createElement('canvas')
			canvas.width = image.width
			canvas.height = image.height
			const context = canvas.getContext('2d') as CanvasRenderingContext2D
			context.drawImage(image, 0, 0)
			return points.map(([x, y]) => context.getImageData(x, y, 1, 1).data[0])
		},
		{ src: `data:image/jpeg;base64,${jpeg.toString('base64')}`, points },
	)
}

test.describe
	.serial('a name on a scan is burned into the pixels (anonymisation-image-seam 4.3)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
	})

	test.afterAll(async () => {
		await admin.delete(`${DAV}/${FILE_NAME}`)
		await admin.delete(`${DAV}/${COPY_NAME}`)
		await admin.dispose()
	})

	test('the OCR text and its word boxes are stored for the image', async () => {
		const uploaded = await admin.put(`${DAV}/${FILE_NAME}`, {
			data: FIXTURE,
			headers: { 'Content-Type': 'image/jpeg' },
		})
		expect(uploaded.status(), 'uploading the fixture failed').toBe(201)

		const found = await admin.fetch(`${DAV}/${FILE_NAME}`, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		fileId = Number(
			(/<oc:fileid>(\d+)<\/oc:fileid>/.exec(await found.text()) ?? [])[1] ?? 0,
		)
		expect(fileId, 'the fixture has no file id').toBeGreaterThan(0)

		// A box outside the image is refused, and nothing is stored.
		const refused = await admin.put(`${API}/files/${fileId}/text`, {
			data: {
				text: TEXT,
				words: [
					{
						text: 'Jan',
						page: 1,
						box: { x: 1.2, y: 0.4, w: 0.1, h: 0.1 },
					},
				],
			},
		})
		expect(refused.status(), await refused.text()).toBe(400)
		expect((await refused.json()).message).toContain('words[0].box')

		const stored = await admin.put(`${API}/files/${fileId}/text`, {
			data: { text: TEXT, words: WORDS },
		})
		expect(
			stored.status(),
			`storing the provided text failed: ${await stored.text()}`,
		).toBe(200)
		const body = await stored.json()
		expect(body.fileId).toBe(fileId)
		expect(body.text).toContain('Jan Jansen')

		const read = await admin.get(`${API}/files/${fileId}/text`)
		expect(read.status()).toBe(200)
		expect((await read.json()).text).toBe(TEXT)
	})

	test('the PERSON region is filled in the anonymised copy and the rest of the page is untouched', async ({
		page,
	}) => {
		expect(
			fileId,
			'the previous step did not upload the fixture',
		).toBeGreaterThan(0)

		const marked = await admin.post(`${API}/files/${fileId}/manual-entities`, {
			data: { value: 'Jan Jansen', type: 'PERSON' },
		})
		expect(
			marked.status(),
			`marking the name failed: ${await marked.text()}`,
		).toBe(201)
		expect((await marked.json()).matchCount).toBe(1)

		const anonymised = await admin.post(`${API}/files/${fileId}/anonymize`)
		const result = await anonymised.json()
		expect(anonymised.status(), JSON.stringify(result)).toBe(200)
		expect(result.success).toBe(true)
		expect(String(result.anonymized_path)).toContain(COPY_NAME)

		const copy = await admin.get(`${DAV}/${COPY_NAME}`)
		expect(copy.status(), 'the anonymised copy was not written').toBe(200)

		// Inside the name: grey in the original, filled (black) in the copy. Outside it: white in both.
		const points: Array<[number, number]> = [
			[60, 90],
			[140, 90],
			[300, 30],
			[350, 180],
		]
		const original = await greyAt(page, FIXTURE, points)
		const burned = await greyAt(page, await copy.body(), points)
		expect(original[0]).toBeGreaterThan(100)
		expect(original[1]).toBeGreaterThan(100)
		expect(burned[0], 'the first word of the name is not filled').toBeLessThan(
			30,
		)
		expect(burned[1], 'the last word of the name is not filled').toBeLessThan(30)
		expect(burned[2], 'a pixel away from the name changed').toBeGreaterThan(230)
		expect(burned[3], 'a pixel away from the name changed').toBeGreaterThan(230)
	})
})
