import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE SEARCH INDEX ON THE OPERATIONS CONSOLE: find an orphan, repair it, reindex three.
 *
 * openspec/changes/archive/2026-12-05-search-quality-operators-and-facets task 8.4. A file is
 * extracted into the index, then deleted and purged from the trash over
 * WebDAV, which leaves its chunks behind (a file still in the trash counts as
 * present). On the console the administrator runs the probes,
 * sees `index-chunk-orphaned` count them, previews and applies the repair, and
 * sees the count drop to zero. Then a reindex of three named objects is
 * started from the console, and after the background run the console reads
 * three of three, none failed.
 *
 * The run needs a background pass (system cron). The spec waits for it for a
 * minute; without a worker (CI runs no cron) it proves the start state and
 * records an annotation instead of the finished run.
 *
 * Hermetic: it creates its own register, schema, objects and file, and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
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
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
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
			data: {
				title: `Index ${RUN}`,
				slug: `index-${RUN}`,
				properties: { title: { type: 'string' } },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Index register ${RUN}`,
				slug: `index-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const title of ['een', 'twee', 'drie']) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { title } },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}

		// A file in the index, then deleted and purged from the trash over
		// WebDAV: the index is not told, so its chunks stay behind.
		const name = `wees-${RUN}.txt`
		const dav = `/remote.php/dav/files/${ADMIN}/${name}`
		const put = await api.put(dav, {
			data: Buffer.from(`weeskind ${RUN}`),
			headers: { 'Content-Type': 'text/plain' },
		})
		expect(put.status(), await put.text()).toBe(201)
		const props = await api.fetch(dav, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		const fileId = (/<oc:fileid>(\d+)</.exec(await props.text()) ?? [])[1]
		expect(fileId, 'the uploaded file has an id').toBeTruthy()
		const extracted = await api.post(`${API}/files/${fileId}/extract`)
		expect(extracted.status(), await extracted.text()).toBe(200)

		const removed = await api.delete(dav)
		expect(removed.status()).toBe(204)
		const trash = await api.fetch(`/remote.php/dav/trashbin/${ADMIN}/trash`, {
			method: 'PROPFIND',
			headers: { Depth: '1' },
		})
		const trashed = new RegExp(`<d:href>([^<]*${name}[^<]*)</d:href>`).exec(
			await trash.text(),
		)?.[1]
		expect(trashed, 'the deleted file is in the trash').toBeTruthy()
		const purged = await api.delete(String(trashed))
		expect(purged.status()).toBe(204)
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

	test('the console finds the orphaned chunks and repairs them', async ({
		page,
	}) => {
		await page.goto(CONSOLE, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('index-health')
		await expect(section).toBeVisible({ timeout: 30_000 })

		await section.getByTestId('index-health-check').click()
		const count = section.getByTestId('index-probe-count-index-chunk-orphaned')
		await expect(count).toBeVisible({ timeout: 30_000 })
		expect(
			Number(await count.innerText()),
			'the deleted file left chunks behind',
		).toBeGreaterThan(0)

		await section.getByTestId('index-probe-preview-index-chunk-orphaned').click()
		await expect(
			section.getByTestId('index-probe-plan-index-chunk-orphaned'),
		).toContainText('Delete the chunks.')
		await section.getByTestId('index-probe-apply-index-chunk-orphaned').click()

		await expect(count).toHaveText('0', { timeout: 30_000 })
	})

	test('a reindex of three named objects runs to three of three', async ({
		page,
	}) => {
		await page.goto(CONSOLE, { waitUntil: 'domcontentloaded' })
		const section = page.getByTestId('index-health')
		await expect(section).toBeVisible({ timeout: 30_000 })

		// The newest reindex run before this one, so an older row is not read as ours.
		const runsOf = async () =>
			(
				await (
					await api.get(`${API}/operations/runs`, {
						params: { job: REINDEX_JOB, hours: '24', limit: '1' },
					})
				).json()
			).results ?? []
		const before = Number((await runsOf())[0]?.id ?? 0)

		await section
			.getByRole('textbox', { name: 'Objects' })
			.fill(uuids.join(', '))
		const started = page.waitForResponse(
			(r) =>
				r.url().includes('/operations/reindex')
				&& r.request().method() === 'POST',
		)
		await section.getByTestId('index-reindex-start').click()
		const answer = await started
		expect(answer.status(), await answer.text()).toBe(202)
		const runKey = (await answer.json()).run as string
		await expect(section.getByTestId('index-reindex-progress')).toHaveText(
			'0 / 3',
		)

		// The run is taken by the instance's background worker (system cron).
		// Wait for it a bounded time; CI runs no cron, so there the start state
		// above is what this test can prove, and it says so.
		let details: { processed?: number; failed?: number } | null = null
		for (let attempt = 0; attempt < 30 && details?.processed !== 3; attempt++) {
			await page.waitForTimeout(2_000)
			const latest = (await runsOf())[0]
			details =
				Number(latest?.id ?? 0) > before ? (latest.details ?? null) : null
		}
		if (details === null) {
			test.info().annotations.push({
				type: 'no-background-worker',
				description: `run ${runKey} was not taken within 60 s; start it with cron to see it finish`,
			})
			return
		}

		await section.getByTestId('index-reindex-refresh').click()
		await expect(section.getByTestId('index-reindex-progress')).toHaveText(
			'3 / 3',
		)
		expect(details.failed).toBe(0)
	})
})
