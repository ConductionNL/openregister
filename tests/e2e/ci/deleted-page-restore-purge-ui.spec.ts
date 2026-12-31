/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Deleted page restores and purges soft-deleted objects, one and several at a time.
 *
 * WHAT THIS PROVES THAT THE UNIT TESTS CANNOT
 * -------------------------------------------
 * DeletedControllerTest pins the endpoints. These tests drive the page: the row
 * action and the Mass actions menu open their confirmation dialogs, confirming
 * takes the objects off the list, and the objects then are what the scenario
 * says: restored ones read again from the object API, purged ones are gone
 * from it for good.
 *
 * A purge is refused while an object's recovery window is open (730 days by
 * default, one day at least), so the two purge tests move the deletion of their
 * objects into the past first. That is a write to the object table, which a
 * browser cannot do: they run when `OR_E2E_SQL` names a command prefix that runs
 * one SQL statement against the instance's PostgreSQL database (for example
 * `psql -h /tmp/pgd -p 5439 -U nc nc -c`), and skip otherwise.
 *
 * SELF-CLEANING. Everything is created under a per-run slug and removed in `afterAll`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { execSync } from 'child_process'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const DELETED_PAGE = '/index.php/apps/openregister/deleted'
const RUN_ID = `e2e${Date.now()}`
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}

const NAMES = {
	single: `Restore-one-${RUN_ID}`,
	purgeOne: `Purge-one-${RUN_ID}`,
	bulkRestoreA: `Restore-many-a-${RUN_ID}`,
	bulkRestoreB: `Restore-many-b-${RUN_ID}`,
	bulkPurgeA: `Purge-many-a-${RUN_ID}`,
	bulkPurgeB: `Purge-many-b-${RUN_ID}`,
}

/** POST one entity and answer its id (schemas, registers) or uuid (objects). */
async function create(
	request: APIRequestContext,
	url: string,
	data: Record<string, unknown>,
): Promise<string> {
	const resp = await request.post(url, { headers: JSON_HEADERS, data })
	expect(
		resp.status(),
		`POST ${url} is accepted: ${await resp.text()}`,
	).toBeLessThan(300)
	const body = await resp.json()
	return String(body['@self']?.id ?? body.id)
}

/**
 * Run one SQL statement on the database of the instance under test.
 *
 * @param statement The statement
 */
function sql(statement: string): void {
	execSync(`${process.env.OR_E2E_SQL} ${JSON.stringify(statement)}`, {
		encoding: 'utf8',
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('deleted-page-restore-purge-ui', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(150_000)

	let registerId = ''
	let schemaId = ''
	const uuids: Record<string, string> = {}
	let api: APIRequestContext

	/** The status of one object read through the object API. */
	async function statusOf(key: keyof typeof NAMES): Promise<number> {
		return (
			await api.get(`${API}/objects/${registerId}/${schemaId}/${uuids[key]}`, {
				headers: JSON_HEADERS,
			})
		).status()
	}

	/** Let the recovery window of some objects lapse, as it does after the retention period. */
	function lapseWindow(...keys: Array<keyof typeof NAMES>): void {
		const list = keys.map((k) => `'${uuids[k]}'`).join(', ')
		sql(
			`update oc_openregister_table_${registerId}_${schemaId} set _deleted = (_deleted::jsonb || '{"deletedAt":"2019-01-01T00:00:00+00:00","purgeDate":"2020-01-01T00:00:00+00:00","destroyableFrom":"2020-01-01T00:00:00+00:00"}'::jsonb)::json where _uuid in (${list})`,
		)
	}

	/** Open the Deleted page narrowed to this run's objects by looking at its rows. */
	async function openDeleted(page: Page, ...names: string[]) {
		await page.goto(DELETED_PAGE, { waitUntil: 'domcontentloaded' })
		for (const name of names) {
			await expect(
				rowOf(page, name),
				`${name} is listed as deleted`,
			).toBeVisible({ timeout: 60_000 })
		}
	}

	/** The table row of one deleted object. */
	function rowOf(page: Page, name: string) {
		return page.locator('tr').filter({ hasText: name }).first()
	}

	test.beforeAll(async ({ playwright }) => {
		api = await playwright.request.newContext({
			storageState: STORAGE_STATE,
			baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:8080',
		})
		schemaId = await create(api, `${API}/schemas`, {
			title: `Trash ${RUN_ID}`,
			slug: `trash-${RUN_ID}`,
			version: '1.0.0',
			properties: { name: { type: 'string' } },
		})
		registerId = await create(api, `${API}/registers`, {
			title: `Trash ${RUN_ID}`,
			slug: `trash-reg-${RUN_ID}`,
			schemas: [Number(schemaId)],
		})
		for (const [key, name] of Object.entries(NAMES)) {
			uuids[key] = await create(
				api,
				`${API}/objects/${registerId}/${schemaId}`,
				{ name },
			)
			const deleted = await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${uuids[key]}`,
				{ headers: JSON_HEADERS },
			)
			expect(deleted.status(), `${name} is soft-deleted`).toBeLessThan(300)
		}
	})

	test.afterAll(async () => {
		for (const key of Object.keys(NAMES)) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${uuids[key]}`,
				{ headers: JSON_HEADERS },
			)
			await api.delete(`${API}/deleted/${uuids[key]}?force=true`, {
				headers: JSON_HEADERS,
			})
		}
		await api.delete(`${API}/registers/${registerId}`, { headers: JSON_HEADERS })
		await api.delete(`${API}/schemas/${schemaId}`, { headers: JSON_HEADERS })
		await api.dispose()
	})

	// @e2e deletion-audit-trail::restore-a-single-soft-deleted-object
	test('restoring one deleted object takes it off the list and makes it readable again', async ({
		page,
	}) => {
		expect(
			await statusOf('single'),
			'a soft-deleted object is not served',
		).not.toBe(200)
		await openDeleted(page, NAMES.single)
		await rowOf(page, NAMES.single)
			.getByRole('button', { name: 'Actions' })
			.click()
		await page
			.getByRole('menuitem', { name: 'Restore', exact: true })
			.or(page.getByRole('button', { name: 'Restore', exact: true }))
			.first()
			.click()
		const dialog = page.getByRole('dialog').first()
		await expect(dialog.getByText('Confirm object restoration')).toBeVisible()
		await dialog.getByRole('button', { name: 'Restore', exact: true }).click()
		await expect(
			rowOf(page, NAMES.single),
			'the restored object leaves the list',
		).toHaveCount(0, { timeout: 30_000 })
		expect(await statusOf('single'), 'the restored object is served again').toBe(
			200,
		)
	})

	// @e2e deletion-audit-trail::permanently-delete-a-soft-deleted-object
	test('purging one deleted object removes it for good', async ({ page }) => {
		test.skip(
			!process.env.OR_E2E_SQL,
			'OR_E2E_SQL names no command that can write the object table, so the recovery window cannot lapse',
		)
		lapseWindow('purgeOne')
		await openDeleted(page, NAMES.purgeOne)
		await rowOf(page, NAMES.purgeOne)
			.getByRole('button', { name: 'Actions' })
			.click()
		await page
			.getByRole('menuitem', { name: 'Permanently delete' })
			.or(page.getByRole('button', { name: 'Permanently delete' }))
			.first()
			.click()
		const dialog = page.getByRole('dialog').first()
		await expect(
			dialog.getByText('Confirm permanent object deletion'),
		).toBeVisible()
		const purged = page.waitForResponse(
			(resp) =>
				/\/api\/(v1\/)?deleted$/.test(resp.url())
				&& resp.request().method() === 'DELETE',
		)
		await dialog.getByRole('button', { name: 'Purge', exact: true }).click()
		expect(
			await (await purged).json(),
			'the server purged the object',
		).toMatchObject({ deleted: 1, failed: 0 })
		await expect(
			rowOf(page, NAMES.purgeOne),
			'the purged object leaves the list',
		).toHaveCount(0, { timeout: 30_000 })
		expect(await statusOf('purgeOne'), 'a purged object is gone').toBe(404)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(
			page
				.getByText(/Showing \d+ of \d+ deleted items/)
				.or(page.getByText('No deleted items found')),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			rowOf(page, NAMES.purgeOne),
			'it does not come back on reload',
		).toHaveCount(0)
	})

	// @e2e deletion-audit-trail::restore-multiple-soft-deleted-objects-in-bulk
	test('selecting several deleted objects restores them together', async ({
		page,
	}) => {
		await openDeleted(page, NAMES.bulkRestoreA, NAMES.bulkRestoreB)
		await rowOf(page, NAMES.bulkRestoreA)
			.getByRole('checkbox')
			.check({ force: true })
		await rowOf(page, NAMES.bulkRestoreB)
			.getByRole('checkbox')
			.check({ force: true })
		await page.getByRole('button', { name: /Mass actions \(2\)/ }).click()
		await page
			.getByRole('menuitem', { name: 'Restore', exact: true })
			.or(page.getByRole('button', { name: 'Restore', exact: true }))
			.first()
			.click()
		const dialog = page.getByRole('dialog').first()
		await expect(dialog.getByText('Confirm object restoration')).toBeVisible()
		await dialog.getByRole('button', { name: 'Restore', exact: true }).click()
		await expect(rowOf(page, NAMES.bulkRestoreA)).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect(rowOf(page, NAMES.bulkRestoreB)).toHaveCount(0)
		expect(
			await statusOf('bulkRestoreA'),
			'the first restored object is served',
		).toBe(200)
		expect(
			await statusOf('bulkRestoreB'),
			'the second restored object is served',
		).toBe(200)
	})

	// @e2e deletion-audit-trail::permanently-delete-multiple-objects-in-bulk
	test('selecting several deleted objects purges them together', async ({
		page,
	}) => {
		test.skip(
			!process.env.OR_E2E_SQL,
			'OR_E2E_SQL names no command that can write the object table, so the recovery window cannot lapse',
		)
		lapseWindow('bulkPurgeA', 'bulkPurgeB')
		await openDeleted(page, NAMES.bulkPurgeA, NAMES.bulkPurgeB)
		await rowOf(page, NAMES.bulkPurgeA)
			.getByRole('checkbox')
			.check({ force: true })
		await rowOf(page, NAMES.bulkPurgeB)
			.getByRole('checkbox')
			.check({ force: true })
		await page.getByRole('button', { name: /Mass actions \(2\)/ }).click()
		await page
			.getByRole('menuitem', { name: 'Purge' })
			.or(page.getByRole('button', { name: 'Purge' }))
			.first()
			.click()
		const dialog = page.getByRole('dialog').first()
		await expect(
			dialog.getByText('Confirm permanent object deletion'),
		).toBeVisible()
		const purged = page.waitForResponse(
			(resp) =>
				/\/api\/(v1\/)?deleted$/.test(resp.url())
				&& resp.request().method() === 'DELETE',
		)
		await dialog.getByRole('button', { name: 'Purge', exact: true }).click()
		expect(
			await (await purged).json(),
			'the server purged both objects',
		).toMatchObject({ deleted: 2, failed: 0 })
		await expect(rowOf(page, NAMES.bulkPurgeA)).toHaveCount(0, {
			timeout: 30_000,
		})
		await expect(rowOf(page, NAMES.bulkPurgeB)).toHaveCount(0)
		expect(await statusOf('bulkPurgeA'), 'the first purged object is gone').toBe(
			404,
		)
		expect(
			await statusOf('bulkPurgeB'),
			'the second purged object is gone',
		).toBe(404)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(
			page
				.getByText(/Showing \d+ of \d+ deleted items/)
				.or(page.getByText('No deleted items found')),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			rowOf(page, NAMES.bulkPurgeA),
			'neither comes back on reload',
		).toHaveCount(0)
		await expect(rowOf(page, NAMES.bulkPurgeB)).toHaveCount(0)
	})
})
