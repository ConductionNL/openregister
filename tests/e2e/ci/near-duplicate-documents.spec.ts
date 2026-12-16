import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Near-duplicate documents: the duplicates review names a text match.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * DuplicateTextRuleTest scores a pair from signatures it is handed. Here the
 * signatures come from the real chain: two PDFs posted to two objects, their
 * text extracted by the PDF parser, signed and stored, then read back by the
 * duplicate review of a schema whose only match rule is `method: text`. The
 * steward's page must show the pair and say it matched on `text`.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own schema, register and two
 * objects and removes all of them. It needs no `occ` and no docker.
 *
 * @spec openspec/changes/archive/2026-12-05-near-duplicate-documents-by-text/tasks.md#3.2
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

const SCHEMA_SLUG = `near-dup-besluit-${RUN}`
const REGISTER_SLUG = `near-dup-${RUN}`

/** A decision letter, long enough to be signed (50 shingles or more). */
const LETTER = [
	'Het college van burgemeester en wethouders heeft op de vergadering van dinsdag',
	'besloten de aanvraag voor een omgevingsvergunning voor het bouwen van een woning',
	'aan de Dorpsstraat te verlenen onder de voorwaarden die in de bijlage zijn opgenomen.',
	'Bezwaar kan worden gemaakt binnen zes weken na de dag van verzending van dit besluit',
	'bij het college. De vergunning gaat in op de dag na bekendmaking van het besluit.',
]

/**
 * A one-page PDF that carries the given lines as text, with a valid xref.
 *
 * @param lines The text lines, ASCII only.
 * @return The PDF as a latin1 string.
 */
function pdfWithText(lines: string[]): string {
	const escape = (line: string) => line.replace(/[\\()]/g, (c) => `\\${c}`)
	const stream = ['BT', '/F1 10 Tf', '14 TL', '40 800 Td']
		.concat(lines.map((line) => `(${escape(line)}) Tj T*`))
		.concat(['ET'])
		.join('\n')
	const objects = [
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
		`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
		'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
	]
	let out = '%PDF-1.4\n'
	const offsets: number[] = []
	objects.forEach((body, i) => {
		offsets.push(out.length)
		out += `${i + 1} 0 obj\n${body}\nendobj\n`
	})
	const xref = out.length
	out += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`
	out += offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')
	out += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`
	return out
}

/** The uuid of an object as the object API answers it. */
function uuidOf(body: Record<string, any>): string {
	return String(body['@self']?.id ?? body.id ?? body.uuid)
}

test.describe('the duplicates review names a pair that matched on the text of its documents', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	const objects: string[] = []

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Besluit ${RUN}`,
				slug: SCHEMA_SLUG,
				properties: { titel: { type: 'string' } },
				configuration: {
					'x-openregister-dedup': {
						matchRules: [{ method: 'text' }],
						threshold: 0.8,
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Near duplicates ${RUN}`,
				slug: REGISTER_SLUG,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		// Two objects with different titles: only their documents are alike.
		for (const [titel, extra] of [
			['Vergunning Dorpsstraat 1', 'Kenmerk versie 1.'],
			['Besluit woning 2', 'Kenmerk versie 2.'],
		]) {
			const created = await admin.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { titel } },
			)
			expect(created.status(), await created.text()).toBeLessThan(300)
			const uuid = uuidOf(await created.json())
			objects.push(uuid)

			const file = await admin.post(
				`${API}/objects/${registerId}/${schemaId}/${uuid}/files`,
				{
					data: {
						name: `besluit-${RUN}-${objects.length}.pdf`,
						content: pdfWithText([...LETTER, extra]),
					},
				},
			)
			expect(file.status(), await file.text()).toBeLessThan(300)
			const fileBody = await file.json()
			const fileId = String(fileBody.id ?? fileBody.fileId ?? fileBody[0]?.id)

			// Extraction is synchronous here, so the signature exists when this answers.
			const extracted = await admin.post(`${API}/files/${fileId}/extract`, {
				data: {},
			})
			expect(extracted.status(), await extracted.text()).toBeLessThan(300)
		}
	})

	test.afterAll(async () => {
		if (!admin) {
			return
		}
		for (const uuid of objects) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	test('the review API pairs the two objects on text', async () => {
		const res = await admin.get(
			`${API}/objects/duplicates/${registerId}/${schemaId}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		// The page reads `results`, or `items` from older answers.
		const pairs: any[] = body.results ?? body.items ?? []
		const pair = pairs.find(
			(p: any) =>
				objects.includes(String(p.objectA))
				&& objects.includes(String(p.objectB)),
		)
		expect(pair, JSON.stringify(body)).toBeTruthy()
		expect(pair.matchedOn).toContain('text')
	})

	test('the duplicates page shows the pair marked as a text match', async ({
		page,
	}) => {
		await page.goto(
			`${APP}/duplicates?register=${REGISTER_SLUG}&schema=${SCHEMA_SLUG}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}

		const row = page.locator('table.duplicatesTable tbody tr').first()
		await expect(row).toBeVisible({ timeout: 20_000 })
		await expect(page.locator('table.duplicatesTable tbody tr')).toHaveCount(1)
		await expect(row.locator('td').nth(3)).toHaveText('text')
	})
})
