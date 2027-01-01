import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A WHOLE BASE IN ONE STEP, end to end, over the HTTP API the "Whole base"
 * option of the import screen calls (REQ-IPC-006, task 8.4).
 *
 * @e2e data-import-export::an-exported-base-becomes-a-register
 * @e2e data-import-export::an-administrator-sees-what-a-base-becomes-before-importing
 * @e2e data-import-export::the-bases-record-views-become-saved-views
 * @e2e data-import-export::an-administrator-rolls-a-base-import-back-within-seven-days
 * @e2e data-import-export::a-link-to-a-row-that-was-not-exported
 *
 * WHAT THIS FILE PROVES. The two-table Baserow fixture
 * (tests/Fixtures/import/baserow-projecten-taken.json) is proposed as one
 * register with the schemas `projecten` and `taken` and one relation, with
 * the task that links to a project outside the export named. Confirming it
 * queues one bulk job; once that job completes, the register holds both
 * schemas, `taken.project` refers to `projecten`, every exported task points
 * at its imported project, and the task whose project was not exported is
 * imported without the link.
 *
 * The import runs as a background job. The spec advances it by calling
 * Nextcloud's cron.php between polls, and gives up after two minutes.
 *
 * HERMETIC BY CONSTRUCTION. Register and schema slugs carry a run suffix
 * through the proposal changes, and everything the import wrote is removed.
 */
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'

const FIXTURE = readFileSync(
	join(__dirname, '../../Fixtures/import/baserow-projecten-taken.json'),
)

/** Build an API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** The export as a multipart file. */
function exportFile(): { name: string; mimeType: string; buffer: Buffer } {
	return {
		name: 'projectbeheer.json',
		mimeType: 'application/json',
		buffer: FIXTURE,
	}
}

test.describe.configure({ mode: 'serial' })

test.describe('a whole base becomes a register in one job', () => {
	let admin: APIRequestContext
	let registerId: number | null = null
	let schemaIds: Record<string, number> = {}

	const changes = {
		register: { slug: `projectbeheer-${RUN}` },
		schemas: {
			Projecten: { slug: `projecten-${RUN}` },
			Taken: { slug: `taken-${RUN}` },
		},
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
	})

	test.afterAll(async () => {
		for (const schemaId of Object.values(schemaIds)) {
			if (registerId === null) {
				continue
			}
			const listing = await admin.get(
				`${API}/objects/${registerId}/${schemaId}?_limit=200`,
			)
			if (listing.ok()) {
				for (const object of ((await listing.json()).results ?? []) as Array<
					Record<string, any>
				>) {
					const uuid = String(object['@self']?.id ?? object.id)
					await admin.delete(
						`${API}/objects/${registerId}/${schemaId}/${uuid}`,
					)
					await admin.delete(`${API}/deleted/${uuid}?force=true`)
				}
			}
		}
		for (const schemaId of Object.values(schemaIds)) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId !== null) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		await admin.dispose()
	})

	test('the export is proposed as two schemas and one relation, writing nothing', async () => {
		const res = await admin.post(`${API}/import-previews/base`, {
			multipart: { file: exportFile(), format: 'baserow' },
		})
		expect(res.status(), await res.text()).toBe(200)

		const plan = await res.json()
		expect(Object.keys(plan.proposal.schemas)).toEqual(['Projecten', 'Taken'])
		expect(plan.proposal.relations).toHaveLength(1)
		expect(plan.order).toEqual(['Projecten', 'Taken'])
		expect(plan.proposal.outcomes).toHaveLength(1)
		expect(plan.proposal.outcomes[0]).toMatchObject({
			table: 'Taken',
			row: '3',
			missing: '99',
		})
	})

	test('the confirmed base is imported, and every task points at its project', async () => {
		// The job is polled for up to two minutes below; the default 30 s test timeout would cut that short.
		test.setTimeout(180_000)
		const res = await admin.post(`${API}/import-previews/base/confirm`, {
			multipart: {
				file: exportFile(),
				format: 'baserow',
				policy: 'upsert',
				proposal: JSON.stringify(changes),
			},
		})
		expect(res.status(), await res.text()).toBe(202)
		const queued = await res.json()

		let job: Record<string, any> = queued
		const deadline = Date.now() + 120_000
		while (
			!['completed', 'failed', 'cancelled'].includes(job.state)
			&& Date.now() < deadline
		) {
			await admin.get('/cron.php')
			await new Promise((resolve) => setTimeout(resolve, 2_000))
			job = await (await admin.get(`${API}/bulk-jobs/${queued.id}`)).json()
		}
		expect(job.state, JSON.stringify(job.report)).toBe('completed')

		registerId = job.report.register
		schemaIds = job.report.schemas
		expect(Object.keys(schemaIds)).toEqual(['Projecten', 'Taken'])
		expect(job.report.links).toHaveLength(1)

		const taken = await (
			await admin.get(`${API}/schemas/${schemaIds.Taken}`)
		).json()
		expect(taken.slug).toBe(`taken-${RUN}`)
		// OpenRegister stores a schema reference as the schema's id once saved; the slug is accepted too.
		expect([String(schemaIds.Projecten), `projecten-${RUN}`]).toContain(
			String(taken.properties.project.$ref).split('/').pop(),
		)

		const projects = (
			await (
				await admin.get(
					`${API}/objects/${registerId}/${schemaIds.Projecten}?_limit=50`,
				)
			).json()
		).results as Array<Record<string, any>>
		const tasks = (
			await (
				await admin.get(
					`${API}/objects/${registerId}/${schemaIds.Taken}?_limit=50`,
				)
			).json()
		).results as Array<Record<string, any>>
		expect(projects).toHaveLength(2)
		expect(tasks).toHaveLength(3)

		const projectBySource = new Map(
			projects.map((project) => [
				String(project.sourceRowId),
				String(project['@self']?.id ?? project.id),
			]),
		)
		const taskBySource = new Map(
			tasks.map((task) => [String(task.sourceRowId), task]),
		)
		expect(taskBySource.get('1')?.project).toBe(projectBySource.get('1'))
		expect(taskBySource.get('2')?.project).toBe(projectBySource.get('2'))
		expect(taskBySource.get('3')?.project ?? null).toBeNull()
	})
})

/*
 * THE SCREEN, as the board `screens-src/zuiddrecht/OrImport.dc.html` draws its
 * "Een hele base uit een ander product" panel (REQ-WBB-001): product tiles,
 * step 2 as one table, the options, and the import task per table. The
 * import is a trial import, so the run stays small; what it wrote is removed.
 */
test.describe('the whole-base screen follows its board', () => {
	test.use({
		storageState: join(__dirname, '..', '.auth', 'admin.json'),
		viewport: { width: 1440, height: 1100 },
	})

	let admin: APIRequestContext
	let written: { register: number | null; schemas: Record<string, number> } = {
		register: null,
		schemas: {},
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
	})

	test.afterAll(async () => {
		for (const schemaId of Object.values(written.schemas)) {
			if (written.register === null) {
				continue
			}
			const listing = await admin.get(
				`${API}/objects/${written.register}/${schemaId}?_limit=200`,
			)
			if (listing.ok()) {
				for (const object of ((await listing.json()).results ?? []) as Array<
					Record<string, any>
				>) {
					const uuid = String(object['@self']?.id ?? object.id)
					await admin.delete(
						`${API}/objects/${written.register}/${schemaId}/${uuid}`,
					)
					await admin.delete(`${API}/deleted/${uuid}?force=true`)
				}
			}
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (written.register !== null) {
			await admin.delete(`${API}/registers/${written.register}`)
		}
		await admin.dispose()
	})

	test('tiles, what is created, the options and the task per table', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto('/index.php/apps/openregister/registers', {
			waitUntil: 'domcontentloaded',
		})
		await page
			.getByRole('button', { name: /^Actions$/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Import' }).click()
		await page.getByText('Import a whole base', { exact: true }).click()

		const tiles = page.locator('.wholeBaseTile')
		await expect(tiles).toHaveText([
			'Airtable',
			'Baserow',
			'NocoDB',
			'Nextcloud Tables',
			'Microsoft Lists',
			'File (CSV, Excel, JSON)',
		])

		await page.locator('[data-test="base-product-baserow"]').click()
		await page.locator('[data-test="base-file"]').setInputFiles({
			name: 'projectbeheer.json',
			mimeType: 'application/json',
			buffer: FIXTURE,
		})
		await page.locator('[data-test="base-read"]').click()

		await expect(page.locator('[data-test="base-summary"]')).toContainText(
			'Tables: 2, rows: 5, link fields: 1',
		)
		// One row per source table: the type it becomes and its row count.
		await expect(
			page.locator('[data-test="base-table-Projecten"] td').nth(1),
		).toHaveText('Projecten (new)')
		await expect(
			page.locator('[data-test="base-table-Projecten"] td').nth(2),
		).toHaveText('2')
		await expect(page.locator('[data-test="base-table-Taken"]')).toContainText(
			'Taken (new)',
		)
		await expect(
			page.locator('[data-test="base-table-Taken"] td').nth(2),
		).toHaveText('3')
		await expect(page.locator('[data-test="base-table-Taken"]')).toContainText(
			'link field Project becomes a relation',
		)
		await expect(page.locator('[data-test="base-proposal"]')).not.toContainText(
			'upsert',
		)
		await expect(
			page.getByText('Take over the views from Baserow as saved views (2)', {
				exact: true,
			}),
		).toBeVisible()
		await expect(page.locator('[data-test="base-take-views"]')).toBeChecked()
		await page.screenshot({
			path: test.info().outputPath('whole-base-step-2.png'),
		})

		await page
			.getByText('First a trial import of 100 rows', { exact: true })
			.click()
		const confirmed = page.waitForResponse((response) =>
			response.url().includes('/import-previews/base/confirm'),
		)
		await page.locator('[data-test="base-confirm"]').click()
		const job = await (await confirmed).json()
		expect(job.parameters.trial).toBe(true)
		await expect(page.locator('[data-test="base-outcome"]')).toContainText(
			'Import task: base',
		)

		// The job runs on cron; advance it until the panel says the task finished.
		const deadline = Date.now() + 120_000
		while (
			Date.now() < deadline
			&& !(
				await page.locator('[data-test="base-progress"]').innerText()
			).includes('Completed')
		) {
			await admin.get('/cron.php')
			await page.waitForTimeout(2_000)
		}
		await expect(page.locator('[data-test="base-progress"]')).toContainText(
			'Completed',
		)
		await expect(page.locator('[data-test="base-progress"]')).toContainText(
			'Tables: 2 of 2. Rows: 5 of 5.',
		)
		await expect(
			page.locator('[data-test="base-outcome-Projecten"]'),
		).toContainText('2 records')
		await expect(page.locator('[data-test="base-outcome-Taken"]')).toContainText(
			'3 records',
		)
		await page.screenshot({
			path: test.info().outputPath('whole-base-task.png'),
		})

		const done = await (await admin.get(`${API}/bulk-jobs/${job.id}`)).json()
		written = { register: done.report.register, schemas: done.report.schemas }

		// The base's two record views became saved views over the new type (task 3.1); remove them again.
		await expect(page.locator('[data-test="base-views-saved"]')).toHaveText(
			'Saved views: 2',
		)
		expect(done.report.views).toMatchObject({ saved: 2, failed: 0 })
		for (const viewId of done.report.views.ids as number[]) {
			const view = await (await admin.get(`${API}/views/${viewId}`)).json()
			expect((view.view ?? view).query.schemas).toEqual([
				done.report.schemas.Taken,
			])
			await admin.delete(`${API}/views/${viewId}`)
		}

		// Rolling back removes the five objects the import created; the register and its types stay.
		await expect(page.locator('.wholeBaseFootnote')).toContainText(
			'Rolling back is possible until 7 days after the task finished.',
		)
		await page.locator('[data-test="base-rollback"]').click()
		await expect(
			page.locator('[data-test="base-rollback-confirm"]'),
		).toBeVisible()
		await page.locator('[data-test="base-rollback-do"]').click()
		await expect(page.locator('[data-test="base-rolled-back"]')).toContainText(
			'Records removed: 5',
		)
		await page.screenshot({
			path: test.info().outputPath('whole-base-rolled-back.png'),
		})
		for (const schemaId of Object.values(written.schemas)) {
			const listing = await (
				await admin.get(
					`${API}/objects/${written.register}/${schemaId}?_limit=50`,
				)
			).json()
			expect(listing.results ?? []).toHaveLength(0)
		}
		const again = await admin.post(
			`${API}/import-previews/base/${job.id}/rollback`,
		)
		expect(again.status()).toBe(400)
	})
})

/**
 * Attachments in a base become files on the imported objects (REQ-WBB-001, tasks 2.1 and 2.2).
 * The fixture is a Baserow export zip: one project carries a small text file the archive holds,
 * the other a 200 MB video the export only declares, which is skipped as too large.
 * The instance needs files_antivirus with a working scanner (tests/integration/ci/files-antivirus.sh).
 *
 * @e2e data-import-export::attachments-in-a-base-become-files-on-the-imported-objects
 */
test.describe('attachments in a base become files', () => {
	test.use({
		storageState: join(__dirname, '..', '.auth', 'admin.json'),
		viewport: { width: 1440, height: 1100 },
	})

	const ZIP = readFileSync(
		join(__dirname, '../../Fixtures/import/baserow-dossiers-bijlagen.zip'),
	)
	let admin: APIRequestContext
	let written: { register: number | null; schemas: Record<string, number> } = {
		register: null,
		schemas: {},
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
	})

	test.afterAll(async () => {
		for (const schemaId of Object.values(written.schemas)) {
			if (written.register === null) {
				continue
			}
			const listing = await admin.get(
				`${API}/objects/${written.register}/${schemaId}?_limit=200`,
			)
			if (listing.ok()) {
				for (const object of ((await listing.json()).results ?? []) as Array<
					Record<string, any>
				>) {
					const uuid = String(object['@self']?.id ?? object.id)
					await admin.delete(
						`${API}/objects/${written.register}/${schemaId}/${uuid}`,
					)
					await admin.delete(`${API}/deleted/${uuid}?force=true`)
				}
			}
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (written.register !== null) {
			await admin.delete(`${API}/registers/${written.register}`)
		}
		await admin.dispose()
	})

	test('step 2 names the attachments, the task names the files, the object holds them', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		await page.goto('/index.php/apps/openregister/registers', {
			waitUntil: 'domcontentloaded',
		})
		await page
			.getByRole('button', { name: /^Actions$/ })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Import' }).click()
		await page.getByText('Import a whole base', { exact: true }).click()
		await page.locator('[data-test="base-product-baserow"]').click()
		await page.locator('[data-test="base-file"]').setInputFiles({
			name: 'dossierbeheer.zip',
			mimeType: 'application/zip',
			buffer: ZIP,
		})
		await page.locator('[data-test="base-read"]').click()

		await expect(
			page.locator('[data-test="base-attachments-Projectdossiers"]'),
		).toHaveText(/attachments become files \(200(\.0)? MB\)/)
		await expect(
			page.locator('[data-test="base-attachments-Dossiertaken"]'),
		).toHaveCount(0)
		await page.screenshot({
			path: test.info().outputPath('whole-base-attachments-step-2.png'),
		})

		const confirmed = page.waitForResponse((response) =>
			response.url().includes('/import-previews/base/confirm'),
		)
		await page.locator('[data-test="base-confirm"]').click()
		const job = await (await confirmed).json()
		const deadline = Date.now() + 120_000
		while (
			Date.now() < deadline
			&& !(
				await page.locator('[data-test="base-progress"]').innerText()
			).includes('Completed')
		) {
			await admin.get('/cron.php')
			await page.waitForTimeout(2_000)
		}
		await expect(page.locator('[data-test="base-progress"]')).toContainText(
			'Completed',
		)
		const outcome = page.locator('[data-test="base-outcome-Projectdossiers"]')
		await expect(outcome).toContainText('2 records')
		await expect(outcome).toContainText('1 file')
		await expect(outcome).toContainText('1 attachment too large (skipped)')
		await page.screenshot({
			path: test.info().outputPath('whole-base-attachments-task.png'),
		})

		const done = await (await admin.get(`${API}/bulk-jobs/${job.id}`)).json()
		written = { register: done.report.register, schemas: done.report.schemas }
		const projects = done.report.tables.find(
			(table: Record<string, any>) =>
				table.table === 'Projectdossiers' && table.pass === 'rows',
		)
		expect(projects).toMatchObject({
			files: 1,
			fileBytes: 24,
			filesSkipped: 1,
			filesTooLarge: 1,
		})
		expect(projects.fileSkips[0]).toMatchObject({
			file: 'film.mp4',
			reason: 'too-large',
		})

		// The file is in the object's folder and the object keeps the file names.
		const listing = await (
			await admin.get(
				`${API}/objects/${written.register}/${written.schemas.Projectdossiers}?_limit=50`,
			)
		).json()
		const withFile = (listing.results as Array<Record<string, any>>).find(
			(object) => object.naam === 'Riolering',
		)
		expect(withFile?.bijlagen).toEqual(['begroting.txt'])
		const uuid = String(withFile?.['@self']?.id ?? withFile?.id)
		const files = await (
			await admin.get(
				`${API}/objects/${written.register}/${written.schemas.Projectdossiers}/${uuid}/files`,
			)
		).json()
		const stored = (files.results ?? files) as Array<Record<string, any>>
		expect(stored.map((file) => file.title)).toEqual(['begroting.txt'])
		expect(stored[0].size).toBe(24)
	})
})
