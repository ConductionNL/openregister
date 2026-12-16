import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SEARCH INSIDE FILES ON THE TABLES PAGE.
 *
 * openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search task 2.4. A word that is
 * only in a text file attached to an object finds nothing on the Tables page
 * with "Also search inside files" off; with it on, the object's row comes back
 * and names the file it was found in (`@self.matchedFile`, name only).
 *
 * Hermetic: its own register, schema, object and file, removed at the end. The
 * extraction is asked for directly (`POST /api/files/{id}/extract`) so the run
 * does not wait for cron.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const WORD = `roerdomp${RUN}`
const FILE_NAME = `verslag-${RUN}.txt`
const SCHEMA_TITLE = `Files search ${RUN}`
const REGISTER_TITLE = `Files search register ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let objectId = ''

/** Pick one option in a sidebar select by typing its label. */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	await select.click()
	await page.keyboard.type(label)
	await expect(page.getByRole('option', { name: label })).toBeVisible()
	await page.keyboard.press('Enter')
}

test.describe.configure({ mode: 'serial' })

test.describe('search inside files on the Tables page', () => {
	// Wide enough for the Tables page to render a table beside its open filter
	// sidebar; at 1280px it falls back to stacked cards without a header row.
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `files-search-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `files-search-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: `Dossier Lisdodde ${RUN}` },
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		objectId = String(body['@self']?.id ?? body.id)

		const stored = await api.post(
			`${API}/objects/${registerId}/${schemaId}/${objectId}/folder/upload`,
			{
				multipart: {
					path: '',
					'files[]': {
						name: FILE_NAME,
						mimeType: 'text/plain',
						buffer: Buffer.from(
							`Bij de inventarisatie is een ${WORD} gezien in het riet.`,
						),
					},
				},
			},
		)
		expect(stored.status(), `upload failed: ${await stored.text()}`).toBe(201)
		const fileId = String((await stored.json()).stored[0].id)

		const extracted = await api.post(`${API}/files/${fileId}/extract`)
		expect(
			extracted.status(),
			`extraction failed: ${await extracted.text()}`,
		).toBe(200)
	})

	test.afterAll(async () => {
		if (objectId !== '') {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${objectId}`)
		}
		if (registerId !== '') {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('a word only in an attached file is found with the switch on, not with it off', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/tables')
		await pick(page, 0, REGISTER_TITLE)
		await pick(page, 1, SCHEMA_TITLE)
		await expect(page.locator('table tbody tr')).toHaveCount(1)

		await page.locator('#tab-search-tab').getByPlaceholder('Search').fill(WORD)
		await expect(page.locator('table tbody tr')).toHaveCount(0)

		const searched = page.waitForRequest((req) =>
			req.url().includes('_content_search=true'),
		)
		await page.getByText('Also search inside files').click()
		await searched

		const rows = page.locator('table tbody tr')
		await expect(rows).toHaveCount(1)
		await expect(rows.first()).toContainText(`Dossier Lisdodde ${RUN}`)
		await expect(rows.first().getByTestId('cn-row-matched-file')).toContainText(
			FILE_NAME,
		)

		await page.getByText('Also search inside files').click()
		await expect(rows).toHaveCount(0)
	})
})
