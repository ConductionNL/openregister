/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE SEARCH INDEX ON THE OPERATIONS CONSOLE: find an orphan, repair it, reindex three.
 *
 * openspec/changes/search-quality-operators-and-facets task 8.4. A file is
 * extracted into the index and then deleted through the files API, which
 * leaves its chunks behind. On the console the administrator runs the probes,
 * sees `index-chunk-orphaned` count them, previews and applies the repair, and
 * sees the count drop to zero. Then a reindex of three named objects is
 * started from the console, and after the background run the console reads
 * three of three, none failed.
 *
 * The run needs a background pass: the spec asks `/cron.php` (webcron or ajax
 * mode) until the run row is there. An instance on system cron that is not
 * running it will time out here; that is a sandbox setting, not a red.
 *
 * Hermetic: it creates its own register, schema, objects and file, and removes them.
 * Uploads need files_antivirus with a scanner (tests/e2e/ci/seed.sh).
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import type { APIRequestContext } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const CONSOLE = '/index.php/apps/openregister/operations'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const RUN = Math.random().toString(36).slice(2, 10)
const REINDEX_JOB = 'OCA\\OpenRegister\\BackgroundJob\\ReindexSelectionJob'

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: string[] = []

test.describe.configure({ mode: 'serial' })

test.describe('index reconciliation and reindex on the operations console', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
	test.setTimeout(180_000)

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
			data: { title: `Index ${RUN}`, slug: `index-${RUN}`, properties: { title: { type: 'string' } } },
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: { title: `Index register ${RUN}`, slug: `index-${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const title of ['een', 'twee', 'drie']) {
			const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, { data: { title } })
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}

		// A file in the index, then deleted through the files API: its chunks stay behind.
		const stored = await api.post(`${API}/objects/${registerId}/${schemaId}/${uuids[0]}/folder/upload`, {
			multipart: {
				path: '',
				'files[]': { name: `wees-${RUN}.txt`, mimeType: 'text/plain', buffer: Buffer.from(`weeskind ${RUN}`) },
			},
		})
		expect(stored.status(), `upload failed: ${await stored.text()}`).toBe(201)
		const fileId = String((await stored.json()).stored[0].id)
		const extracted = await api.post(`${API}/files/${fileId}/extract`)
		expect(extracted.status(), await extracted.text()).toBe(200)
		const deleted = await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuids[0]}/files/${fileId}`)
		expect(deleted.status(), await deleted.text()).toBe(200)
	})

	test.afterAll(async () => {
		for (const uuid of uuids) {
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('the console finds the orphaned chunks and repairs them', async ({ page }) => {
		await page.goto(CONSOLE, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('index-health')
		await expect(section).toBeVisible({ timeout: 30_000 })

		await section.getByTestId('index-health-check').click()
		const count = section.getByTestId('index-probe-count-index-chunk-orphaned')
		await expect(count).toBeVisible({ timeout: 30_000 })
		expect(Number(await count.innerText()), 'the deleted file left chunks behind').toBeGreaterThan(0)

		await section.getByTestId('index-probe-preview-index-chunk-orphaned').click()
		await expect(section.getByTestId('index-probe-plan-index-chunk-orphaned')).toContainText('Delete the chunks.')
		await section.getByTestId('index-probe-apply-index-chunk-orphaned').click()

		await expect(count).toHaveText('0', { timeout: 30_000 })
	})

	test('a reindex of three named objects runs to three of three', async ({ page }) => {
		await page.goto(CONSOLE, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('index-health')
		await expect(section).toBeVisible({ timeout: 30_000 })

		await section.getByTestId('index-reindex-ids').locator('input').fill(uuids.join(', '))
		const started = page.waitForResponse((r) => r.url().includes('/api/operations/reindex') && r.request().method() === 'POST')
		await section.getByTestId('index-reindex-start').click()
		const answer = await started
		expect(answer.status(), await answer.text()).toBe(202)
		const runKey = (await answer.json()).run as string
		await expect(section.getByTestId('index-reindex-progress')).toHaveText('0 / 3')

		// Let the background pass take the run, then read it on the console.
		let details: { processed?: number, failed?: number } | null = null
		for (let attempt = 0; attempt < 20 && details?.processed !== 3; attempt++) {
			await api.get('/cron.php')
			const runs = await api.get(`${API}/operations/runs`, { params: { job: REINDEX_JOB, hours: '1', limit: '1' } })
			details = (await runs.json()).results?.[0]?.details ?? null
		}
		expect(details, `run ${runKey} was taken by a background pass`).not.toBeNull()

		await section.getByTestId('index-reindex-refresh').click()
		await expect(section.getByTestId('index-reindex-progress')).toHaveText('3 / 3')
		expect(details?.failed).toBe(0)
	})
})
