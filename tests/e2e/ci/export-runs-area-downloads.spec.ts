import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE EXPORTS AREA COUNTS DOWNLOADS ON THE RUN, read off the page.
 *
 * @e2e data-import-export::two-downloads-of-one-export
 *
 * GIVEN an export run with a file of its own: a whole-set profile run as a
 * bulk job, advanced by Nextcloud's cron.php, writes the extract into the
 * actor's Exports folder and records the run. Its file is then downloaded
 * twice from the register (`GET /api/exports/{uuid}/download`).
 * WHEN an administrator opens the Exports page
 * THEN the run's row reads 2 under Downloads and Available under Status.
 *
 * A served profile run (the other producer) leaves no file and is born with a
 * count of one, so it cannot tell a count that moves per hand-over from one
 * that does not; only a run with a file can.
 *
 * Hermetic: it creates its own register, schema, object and profile and
 * removes them. The run row stays (runs are a record), named by this run's
 * profile, so a re-run never reads a previous run's row.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'

test.describe.configure({ mode: 'serial' })

test.describe('the exports area counts downloads on the run', () => {
	let admin: APIRequestContext
	let registerId: string
	let schemaId: string
	let objectUuid: string
	let profileId: string
	let jobId: string
	let run: Record<string, unknown>
	const profileName = `e2e downloads ${RUN}`

	test.beforeAll(async () => {
		test.setTimeout(240_000)
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e downloads register ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e downloads schema ${RUN}`,
				description: 'e2e',
				properties: {
					zaaknummer: {
						type: 'string',
						title: 'Zaaknummer',
						maxLength: 64,
					},
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { zaaknummer: `Z-${RUN}` },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		const body = await obj.json()
		objectUuid = String((body['@self'] ?? {}).id ?? body.id ?? body.uuid)

		const profile = await admin.post(`${API}/export-profiles`, {
			data: {
				name: profileName,
				registerId: Number(registerId),
				schemaId: Number(schemaId),
				fields: ['zaaknummer'],
				valueMode: 'stored',
				format: 'csv',
				wholeSet: true,
				retentionDays: 1,
			},
		})
		expect(
			profile.status(),
			`profile create failed: ${await profile.text()}`,
		).toBe(201)
		profileId = String((await profile.json()).id)

		const job = await admin.post(`${API}/bulk-jobs`, {
			data: {
				action: 'openregister:export-whole-set',
				parameters: { profileId: Number(profileId) },
				selection: { query: {} },
				register: Number(registerId),
				schema: Number(schemaId),
			},
		})
		expect(job.status(), `bulk job create failed: ${await job.text()}`).toBe(201)
		jobId = String((await job.json()).id)
		const commit = await admin.post(`${API}/bulk-jobs/${jobId}/commit`, {
			data: {},
		})
		expect(
			commit.ok(),
			`bulk job commit failed: ${await commit.text()}`,
		).toBeTruthy()

		// The job runs on cron; advance it until the run with a file is listed.
		const deadline = Date.now() + 180_000
		while (Date.now() < deadline) {
			await admin.get('/cron.php')
			const listed = await admin.get(`${API}/exports?source=whole-set`)
			const rows = ((await listed.json()).results ?? []) as Array<
				Record<string, unknown>
			>
			const found = rows.find(
				(r) => r.profile === profileName && r.fileId !== null,
			)
			if (found) {
				run = found
				break
			}
		}
		expect(
			run,
			'the whole-set job never recorded a run with a file',
		).toBeTruthy()
		expect(Number(run.downloadCount)).toBe(0)
	})

	test.afterAll(async () => {
		if (jobId) await admin.post(`${API}/bulk-jobs/${jobId}/cancel`)
		if (profileId) await admin.delete(`${API}/export-profiles/${profileId}`)
		if (objectUuid)
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectUuid}`,
			)
		if (schemaId) await admin.delete(`${API}/schemas/${schemaId}`)
		if (registerId) await admin.delete(`${API}/registers/${registerId}`)
	})

	test('two downloads from the register read as 2 on the Exports page', async ({
		page,
	}) => {
		for (let i = 0; i < 2; i++) {
			const download = await admin.get(`${API}/exports/${run.uuid}/download`)
			expect(download.status(), `download ${i + 1} was not served`).toBe(200)
			expect(await download.text()).toContain(`Z-${RUN}`)
		}

		await page.goto(`${BASE}/index.php/apps/openregister/exports`)
		const table = page.locator('table').first()
		await expect(table).toBeVisible({ timeout: 30_000 })

		const headers = (await table.locator('thead th').allInnerTexts()).map((h) =>
			h.trim(),
		)
		const downloadsAt = headers.indexOf('Downloads')
		const statusAt = headers.indexOf('Status')
		expect(
			downloadsAt,
			`no Downloads column in ${JSON.stringify(headers)}`,
		).toBeGreaterThan(-1)
		expect(
			statusAt,
			`no Status column in ${JSON.stringify(headers)}`,
		).toBeGreaterThan(-1)

		const row = table.locator('tbody tr', { hasText: String(run.filename) })
		await expect(row).toHaveCount(1)
		await expect(row.locator('td').nth(downloadsAt)).toHaveText('2')
		await expect(row.locator('td').nth(statusAt)).toHaveText('Available')
	})
})
