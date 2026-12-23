/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Renaming without losing data, driven from the schema page's Migrations tab.
 *
 * @e2e schema-migration::migrations-are-reachable-from-the-schema-page
 * @e2e schema-migration::a-functional-administrator-renames-a-field-from-the-schema-page
 * @e2e schema-migration::an-integration-still-calls-the-old-path
 *
 * modelling-rename-without-loss 3.1 and 3.2: an administrator renames a field,
 * sees the preview count, runs it and finds every value under the new name; a
 * rollback brings the old name back. Then the record type itself is renamed and
 * its old address still answers, with the Deprecation and Link headers.
 *
 * ⚠️ THE DATA IS THE ASSERTION, NOT THE RUN STATE. The first live run of this
 * flow reported "migrated: 2" while both objects had lost the value: the
 * schema did not declare the new name, so it had no column. So the test reads
 * the objects back after the run, never just the run's report.
 *
 * A field rename runs as a background job: the instance must run Nextcloud's
 * cron (the test polls the run for up to two minutes).
 *
 * HERMETIC: it creates its own register, schema and objects, and removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const SCHEMA_SLUG = `melding-${RUN}`
const NEW_SLUG = `signaal-${RUN}`
const STREETS = ['Dorpsstraat', 'Kerkweg', 'Molenlaan']

test.describe.configure({ mode: 'serial' })

test.describe('a rename from the schema page keeps every value', () => {
	// A field rename runs as a background job and the test polls it for up to two minutes.
	test.setTimeout(180_000)
	test.use({ storageState: STORAGE_STATE })

	let schemaId = ''
	let registerId = ''

	test.beforeAll(async ({ request }) => {
		const schema = await request.post(`${API}/schemas`, {
			data: {
				title: `Melding ${RUN}`,
				slug: SCHEMA_SLUG,
				properties: {
					straat: { type: 'string' },
					nummer: { type: 'integer' },
				},
			},
		})
		expect(schema.ok()).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const register = await request.post(`${API}/registers`, {
			data: {
				title: `Rename ${RUN}`,
				slug: `rename-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok()).toBeTruthy()
		registerId = String((await register.json()).id)

		for (const straat of STREETS) {
			const created = await request.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { straat, nummer: 1 } },
			)
			expect(created.ok()).toBeTruthy()
		}
	})

	test.afterAll(async ({ request }) => {
		if (registerId !== '') {
			await request.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await request.delete(`${API}/schemas/${schemaId}`)
		}
	})

	/** Open the schema and switch to its Migrations tab. */
	async function openMigrationsTab(page: Page): Promise<void> {
		await page.goto(`/index.php/apps/openregister/schemas/${schemaId}`)
		await page.locator('[data-test="schema-tab-migrations"]').click()
		await expect(
			page.getByRole('heading', { name: 'Migrations', exact: true }),
		).toBeVisible()
	}

	/** The `straat`/`straatnaam` values of the objects, sorted. */
	async function values(
		request: APIRequestContext,
		field: string,
	): Promise<string[]> {
		const response = await request.get(
			`${API}/objects/${registerId}/${schemaId}`,
		)
		expect(response.ok()).toBeTruthy()
		const { results } = await response.json()
		return results
			.map((object: Record<string, unknown>) => String(object[field] ?? ''))
			.sort()
	}

	/** Wait for the newest run of the schema to leave `running`. */
	async function settledRun(
		request: APIRequestContext,
	): Promise<Record<string, unknown>> {
		let latest: Record<string, unknown> = {}
		await expect
			.poll(
				async () => {
					const { results } = await (
						await request.get(`${API}/schemas/${schemaId}/runs`)
					).json()
					latest =
						results.sort(
							(a: { id: number }, b: { id: number }) => b.id - a.id,
						)[0] ?? {}
					return latest.state
				},
				{ timeout: 120_000, intervals: [2_000] },
			)
			.not.toBe('running')
		return latest
	}

	// @e2e schema-migration::a-functional-administrator-renames-a-field-from-the-schema-page
	test('a field rename is previewed, run, finds the data under the new name, and rolls back', async ({
		page,
		request,
	}) => {
		await openMigrationsTab(page)

		const from = page.locator('[data-test="rename-from"]')
		await from.click()
		await page.getByRole('option', { name: 'straat', exact: true }).click()
		await page.getByLabel('New name').fill('straatnaam')
		await page.locator('[data-test="rename-preview"]').click()
		await expect(page.locator('.previewCount')).toHaveText(
			`${STREETS.length} of ${STREETS.length} sampled objects change`,
		)

		await page.locator('[data-test="rename-run"]').click()
		await expect(page.locator('.started')).toBeVisible()

		const run = await settledRun(request)
		expect(run.state).toBe('completed')
		expect(await values(request, 'straatnaam')).toEqual([...STREETS].sort())

		const schema = await (await request.get(`${API}/schemas/${schemaId}`)).json()
		expect(Object.keys(schema.properties)).toContain('straatnaam')
		expect(Object.keys(schema.properties)).not.toContain('straat')

		await page.reload()
		await page.locator('[data-test="schema-tab-migrations"]').click()
		await expect(
			page.locator('[data-test="migration-runs"] tbody tr').first(),
		).toContainText('straatnaam')
		await page.locator('[data-test="run-rollback"]').first().click()
		await expect(
			page.locator('[data-test="migration-runs"] tbody tr').first(),
		).toContainText('Rolled back')
		expect(await values(request, 'straat')).toEqual([...STREETS].sort())
	})

	// @e2e schema-migration::an-integration-still-calls-the-old-path
	test('a record-type rename keeps the old address answering, with the signal', async ({
		page,
		request,
	}) => {
		await openMigrationsTab(page)

		await page.getByText('Rename the record type', { exact: true }).click()
		await expect(page.getByLabel('Current name')).toHaveValue(SCHEMA_SLUG)
		await page.getByLabel('New name').fill(NEW_SLUG)
		await page.locator('[data-test="rename-preview"]').click()
		await expect(page.locator('.previewCount')).toHaveText(
			`Objects that change: ${STREETS.length}`,
		)
		await page.locator('[data-test="rename-run"]').click()
		await expect(page.locator('.started')).toBeVisible()

		await expect
			.poll(
				async () =>
					(await (await request.get(`${API}/schemas/${schemaId}`)).json())
						.slug,
			)
			.toBe(NEW_SLUG)

		const old = await request.get(`${API}/objects/rename-${RUN}/${SCHEMA_SLUG}`)
		expect(old.ok()).toBeTruthy()
		expect((await old.json()).results).toHaveLength(STREETS.length)
		expect(old.headers().deprecation).toBeTruthy()
		expect(old.headers().link ?? '').toContain(NEW_SLUG)
	})
})
