/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CHANGE THE STATUS OF A SELECTION — end to end.
 *
 * openspec/changes/archive/2026-12-05-records-bulk-transition task 2.2. Three records of a schema
 * with a lifecycle are selected on the tables page and moved through "start"
 * in the Change status dialog: the preview writes nothing and names two that
 * move and one already there, the commit moves the two.
 *
 * The commit runs in OpenRegister's BulkJobRunner background job. The spec
 * runs it through occ: `OR_OCC` (a command prefix such as `php /path/to/occ`)
 * or `NC_CONTAINER` (docker exec as www-data). Without either the commit test
 * skips; the dialog and the preview still run.
 *
 * HERMETIC BY CONSTRUCTION. The spec makes its own register, schema and
 * records, and afterAll removes them.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { execSync } from 'child_process'
import { resolveBaseUrl } from '../base-url.ts'
import { occPrefix } from '../occ-prefix.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const TITLE = `Aanvragen ${RUN}`
const LIFECYCLE = {
	field: 'status',
	initial: 'ontvangen',
	transitions: {
		start: { from: ['ontvangen'], to: 'in-behandeling' },
		afronden: { from: ['in-behandeling'], to: 'afgehandeld' },
	},
}
const RECORDS = [
	{ title: 'Aanvraag A', status: 'ontvangen' },
	{ title: 'Aanvraag B', status: 'ontvangen' },
	{ title: 'Aanvraag C', status: 'ontvangen' },
]

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: string[] = []

/**
 * Run an occ command on the instance under test, or null when none is reachable.
 *
 * @param args The occ arguments
 * @return The output, or null
 */
function occ(args: string): string | null {
	const prefix = occPrefix()
	if (prefix === null) {
		return null
	}
	return execSync(`${prefix} ${args}`, {
		encoding: 'utf8',
		maxBuffer: 32 * 1024 * 1024,
	})
}

/**
 * Run every queued BulkJobRunner once.
 *
 * @return Whether occ was reachable
 */
function runBulkJobs(): boolean {
	const listed = occ(
		'background-job:list --output=json --class="OCA\\\\OpenRegister\\\\BackgroundJob\\\\BulkJobRunner"',
	)
	if (listed === null) {
		return false
	}
	for (const job of JSON.parse(listed) as Array<{ id: number | string }>) {
		occ(`background-job:execute ${job.id} --force-execute`)
	}
	return true
}

/**
 * Close the support dialog and the first-run setup when they show.
 *
 * @param page The page
 */
async function clearDialogs(page: Page): Promise<void> {
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
	}
	const setup = page.getByRole('dialog', { name: /Set up/ })
	if (await setup.isVisible().catch(() => false)) {
		await setup
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
	}
}

/**
 * Pick one option of a sidebar select by typing its label.
 *
 * @param page The page
 * @param index Which select (0 registers, 1 schemas)
 * @param label The option label
 */
async function pick(page: Page, index: number, label: string): Promise<void> {
	const select = page.locator('#tab-search-tab').getByRole('combobox').nth(index)
	await select.click()
	await page.keyboard.type(label)
	await page.getByRole('option', { name: label }).first().click()
}

/**
 * The status of every fixture record, by title.
 *
 * @return Title to status
 */
async function statuses(): Promise<Record<string, string>> {
	const response = await api.get(
		`${API}/objects/${registerId}/${schemaId}?_limit=10`,
	)
	const body = await response.json()
	return Object.fromEntries(
		(body.results as Array<Record<string, string>>).map((o) => [
			o.title,
			o.status,
		]),
	)
}

test.describe.configure({ mode: 'serial' })

test.describe('the status of a selection changes through one lifecycle action', () => {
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
				title: TITLE,
				slug: `aanvragen-${RUN}`,
				properties: {
					title: { type: 'string' },
					status: {
						type: 'string',
						enum: ['ontvangen', 'in-behandeling', 'afgehandeld'],
					},
				},
				configuration: { 'x-openregister-lifecycle': LIFECYCLE },
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await api.post(`${API}/registers`, {
			data: {
				title: TITLE,
				slug: `aanvragen-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		for (const record of RECORDS) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: record },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			uuids.push(String(body['@self']?.id ?? body.id))
		}

		// A new record starts in the initial state; C is moved on with a single transition.
		const moved = await api.post(`${API}/objects/${uuids[2]}/transition`, {
			data: { action: 'start' },
		})
		expect(moved.status(), await moved.text()).toBe(200)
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

	test('three selected records move through start in the Change status dialog', async ({
		page,
	}) => {
		await page.goto('/index.php/apps/openregister/tables')
		await clearDialogs(page)
		await pick(page, 0, TITLE)
		await pick(page, 1, TITLE)
		await expect(page.locator('table tbody tr')).toHaveCount(RECORDS.length)

		await page
			.locator('table thead input[type=checkbox]')
			.first()
			.click({ force: true })
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await page.getByRole('menuitem', { name: 'Change status' }).click()

		const dialog = page.getByTestId('bulk-transition-dialog')
		await expect(dialog).toBeVisible()
		const action = dialog.getByRole('combobox')
		await action.click()
		await page.keyboard.type('start')
		await page.getByRole('option', { name: 'start', exact: true }).click()

		await dialog.getByTestId('bulk-transition-preview').click()
		await expect(dialog.getByTestId('bulk-job-state')).toContainText(
			'Nothing has been written yet',
		)
		await expect(dialog.getByTestId('bulk-job-count-applied')).toContainText('2')
		await expect(dialog.getByTestId('bulk-job-count-skipped')).toContainText('1')
		expect(await statuses(), 'the preview writes nothing').toEqual({
			'Aanvraag A': 'ontvangen',
			'Aanvraag B': 'ontvangen',
			'Aanvraag C': 'in-behandeling',
		})

		await dialog.getByTestId('bulk-job-commit').click()
		test.skip(
			!runBulkJobs(),
			'BulkJobRunner not reachable through occ (set OR_OCC or NC_CONTAINER)',
		)

		await expect.poll(statuses, { timeout: 20_000 }).toEqual({
			'Aanvraag A': 'in-behandeling',
			'Aanvraag B': 'in-behandeling',
			'Aanvraag C': 'in-behandeling',
		})
		await expect(dialog.getByTestId('bulk-job-count-applied')).toContainText('2')
	})
})
