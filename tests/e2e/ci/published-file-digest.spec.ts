import { expect, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A published file carries the SHA-256 sealed at publication, through the
 * route and on the object's Files tab (published-file-digest task 2.5).
 *
 * The test creates a schema, a register and one object, attaches a text file
 * and publishes it through the files batch route. It then reads
 * `publishedDigest.sha256` from the object's file listing, downloads the bytes
 * anonymously from the public download route, and checks that the digest is
 * the SHA-256 of those bytes and that the `Repr-Digest` header carries the
 * same value. `GET /api/files/{id}/digest/verify` answers `identical`. A file
 * that is attached but not published has no digest (CONTROL). Finally the
 * object's Files tab shows the start of the digest beside the file.
 *
 * @e2e openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 * @e2e openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */
import { createHash } from 'crypto'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}
const RUN = Date.now().toString(36)
const CONTENT = `Besluit op het Woo-verzoek van ${RUN}.\n`

interface FileRow {
	id: number
	title?: string
	publishedDigest: {
		sha256: string
		size: number
		sealedBy: { uuid: string }
	} | null
}

test.describe('published-file-digest', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	test('a published file carries its SHA-256 through the route and on the Files tab', async ({
		page,
		request,
		baseURL,
	}) => {
		const cleanup: Array<() => Promise<unknown>> = []
		try {
			const schema = await (
				await request.post(`${API}/schemas`, {
					headers: JSON_HEADERS,
					data: {
						title: `Digest besluit ${RUN}`,
						slug: `digest-besluit-${RUN}`,
						properties: { titel: { type: 'string', title: 'Titel' } },
					},
				})
			).json()
			expect(schema.id, 'the schema is saved').toBeTruthy()
			cleanup.push(() =>
				request.delete(`${API}/schemas/${schema.id}`, {
					headers: JSON_HEADERS,
				}),
			)

			const register = await (
				await request.post(`${API}/registers`, {
					headers: JSON_HEADERS,
					data: {
						title: `Digest register ${RUN}`,
						slug: `digest-register-${RUN}`,
						schemas: [schema.id],
					},
				})
			).json()
			expect(register.id, 'the register is saved').toBeTruthy()
			cleanup.push(() =>
				request.delete(`${API}/registers/${register.id}`, {
					headers: JSON_HEADERS,
				}),
			)

			const objects = `${API}/objects/${register.id}/${schema.id}`
			const besluit = await (
				await request.post(objects, {
					headers: JSON_HEADERS,
					data: { titel: 'Besluit Woo-verzoek' },
				})
			).json()
			const objectId = besluit.id ?? besluit['@self']?.id
			expect(objectId, 'the object is saved').toBeTruthy()
			cleanup.unshift(() =>
				request.delete(`${objects}/${objectId}`, { headers: JSON_HEADERS }),
			)

			const files = `${objects}/${objectId}/files`
			const attach = async (name: string): Promise<number> => {
				const response = await request.post(files, {
					headers: JSON_HEADERS,
					data: { name, content: CONTENT },
				})
				expect(response.status(), `${name} is attached`).toBe(200)
				return (await response.json()).id as number
			}
			const publishedId = await attach(`besluit-${RUN}.txt`)
			const privateId = await attach(`concept-${RUN}.txt`)

			const publish = await request.post(`${files}/batch`, {
				headers: JSON_HEADERS,
				data: { action: 'publish', fileIds: [publishedId] },
			})
			expect(publish.status(), 'the batch route publishes the file').toBe(200)
			expect((await publish.json()).summary.succeeded).toBe(1)

			const listing = (
				await (await request.get(files, { headers: JSON_HEADERS })).json()
			).results as FileRow[]
			const published = listing.find((row) => row.id === publishedId)
			const unpublished = listing.find((row) => row.id === privateId)
			expect(
				published?.publishedDigest,
				'the published file lists its digest',
			).toBeTruthy()
			expect(
				unpublished?.publishedDigest,
				'CONTROL: a file that is not published has no digest',
			).toBeNull()

			const expected = createHash('sha256').update(CONTENT).digest()
			const digest = published!.publishedDigest!
			expect(
				digest.sha256,
				'the digest is the SHA-256 of the published bytes',
			).toBe(expected.toString('hex'))
			expect(digest.size).toBe(Buffer.byteLength(CONTENT))
			expect(
				digest.sealedBy.uuid,
				'an audit row seals the publication',
			).toBeTruthy()

			// Anonymous: plain fetch, without the suite's administrator session.
			const download = await fetch(
				`${baseURL}${API}/files/${publishedId}/download`,
			)
			expect(download.status, 'the published file downloads anonymously').toBe(
				200,
			)
			const bytes = Buffer.from(await download.arrayBuffer())
			expect(
				createHash('sha256').update(bytes).digest('hex'),
				'the downloaded bytes match the digest',
			).toBe(digest.sha256)
			expect(download.headers.get('repr-digest')).toBe(
				`sha-256=:${expected.toString('base64')}:`,
			)

			const verify = await fetch(
				`${baseURL}${API}/files/${publishedId}/digest/verify`,
				{ headers: { Accept: 'application/json' } },
			)
			expect(verify.status).toBe(200)
			const verdict = (await verify.json()) as {
				verdict: string
				recorded: string
				auditRow: { uuid: string }
			}
			expect(verdict.verdict, 'verify answers identical').toBe('identical')
			expect(verdict.recorded).toBe(digest.sha256)
			expect(verdict.auditRow.uuid).toBe(digest.sealedBy.uuid)

			const privateVerify = await fetch(
				`${baseURL}${API}/files/${privateId}/digest/verify`,
				{ headers: { Accept: 'application/json' } },
			)
			expect(
				privateVerify.status,
				'CONTROL: an unpublished file is not verifiable anonymously',
			).toBe(403)

			await page.goto(
				`/index.php/apps/openregister/objects/${register.id}/${schema.id}/${objectId}`,
				{ waitUntil: 'domcontentloaded' },
			)
			await page
				.getByRole('tab', { name: /^Files/ })
				.click({ timeout: 60_000 })
			const line = page.locator('.fileDigest', {
				hasText: digest.sha256.slice(0, 12),
			})
			await expect(
				line,
				'the Files tab shows the digest beside the published file',
			).toBeVisible({ timeout: 30_000 })
			await expect(line).toHaveAttribute('title', digest.sha256)
			await expect(
				page.locator('.fileDigest'),
				'CONTROL: only the published file shows one',
			).toHaveCount(1)
		} finally {
			for (const step of cleanup.reverse()) {
				await step().catch(() => undefined)
			}
		}
	})
})
