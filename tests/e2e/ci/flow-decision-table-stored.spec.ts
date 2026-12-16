import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A DECISION-TABLE STEP THAT USES A TABLE STORED IN THE REGISTER.
 *
 * 1. The step's edit dialog offers the tables of the decision-tables register
 *    under "Stored decision table"; picking one stores its id on the step.
 * 2. A draft whose step names a table nobody stored is named by Check and its
 *    publish is refused; the draft stays a draft.
 * 3. A published flow whose step names a stored table by key decides with it:
 *    the switch after it routes on the table's output, and the run page shows
 *    which way it went.
 *
 * HERMETIC BY CONSTRUCTION. It stores its own decision table and flows over the
 * OpenRegister API and removes them afterwards.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 120_000 })

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const TABLES = `${API}/objects/decision-tables/decision-table`
const KEY = `pakketvervoerder-${RUN}`
const NAME = `Pakketvervoerder ${RUN}`

let admin: APIRequestContext
let tableId = ''
const flows: string[] = []

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
	// Light parcels go by post, heavy ones by courier.
	const stored = await admin.post(TABLES, {
		data: {
			key: KEY,
			name: NAME,
			hitPolicy: 'FIRST',
			inputs: [{ name: 'gewicht', type: 'number' }],
			outputs: [{ name: 'vervoerder', type: 'string' }],
			rules: [
				{ id: 'licht', inputEntries: ['<= 5'], outputEntries: ['post'] },
				{ id: 'zwaar', inputEntries: ['> 5'], outputEntries: ['koerier'] },
			],
		},
	})
	expect(stored.status(), await stored.text()).toBeLessThan(300)
	const body = await stored.json()
	tableId = String(body.id ?? body['@self']?.id)
})

test.afterAll(async () => {
	for (const id of flows) {
		await admin.delete(`${API}/flows/${id}`).catch(() => undefined)
	}
	if (tableId !== '') {
		await admin.delete(`${TABLES}/${tableId}`).catch(() => undefined)
	}
	await admin.dispose()
})

type FlowNode = {
	id: string
	type: string
	label?: string
	config?: Record<string, unknown>
	exits?: Array<Record<string, unknown>>
}
type FlowEdge = { id: string; from: string; to: string; fromExit?: string }

/**
 * Store a draft manual flow.
 *
 * @param name The flow's name.
 * @param nodes The steps after the manual trigger `start`, ending in `end`.
 * @param edges The edges.
 * @return The flow id.
 */
async function draft(
	name: string,
	nodes: FlowNode[],
	edges: FlowEdge[],
): Promise<string> {
	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-decision-table-stored e2e spec.',
			trigger: 'manual',
			enabled: true,
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				...nodes,
				{ id: 'end', type: 'openregister.end', config: {} },
			],
			edges,
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const id = String((await created.json()).id)
	flows.push(id)
	return id
}

/**
 * Open the flow's editor on its draft.
 *
 * @param page The page.
 * @param id The flow id.
 */
async function openEditor(page: Page, id: string): Promise<void> {
	await page.goto(`${APP}/flows/${id}`, { waitUntil: 'domcontentloaded' })
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) > 0) {
		await modal.first().getByRole('button', { name: 'Close' }).click()
	}
	await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Draft', {
		timeout: 30_000,
	})
}

/**
 * The run page's row for one step.
 *
 * @param page The page.
 * @param label The step's label.
 * @return The row.
 */
function stepRow(page: Page, label: string) {
	return page
		.getByTestId('run-detail-steps')
		.locator('li')
		.filter({ has: page.locator('strong').getByText(label, { exact: true }) })
}

const ONE_STEP: FlowEdge[] = [
	{ id: 'e1', from: 'start', to: 'decide' },
	{ id: 'e2', from: 'decide', to: 'end' },
]

// @e2e flow-decision-tables::picking-a-table
test('the step offers the stored tables and picking one stores its id', async ({
	page,
}) => {
	const id = await draft(
		`Kies tabel ${RUN}`,
		[
			{
				id: 'decide',
				type: 'openregister.decision-table',
				label: 'Bepaal vervoerder',
				config: {},
			},
		],
		ONE_STEP,
	)
	await openEditor(page, id)

	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await page
		.locator('.cn-flow-node', { hasText: 'Bepaal vervoerder' })
		.first()
		.click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page
		.getByRole('dialog')
		.filter({ hasText: 'Stored decision table' })
		.first()
	await expect(dialog).toBeVisible()

	const select = dialog.getByRole('combobox', { name: 'Stored decision table' })
	await select.click()
	const option = page.locator('.vs__dropdown-option', { hasText: NAME }).first()
	await expect(option).toBeVisible({ timeout: 15_000 })
	await option.click()
	await dialog
		.getByRole('button', { name: /^(Save|Apply|Done)$/ })
		.first()
		.click()
	await expect(dialog).toBeHidden()

	// Saved from the editor's toolbar, the step names the table's id.
	await page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Save', exact: true })
		.click()
	await expect
		.poll(
			async () => {
				const flow = await (await admin.get(`${API}/flows/${id}`)).json()
				const step = (flow.nodes ?? []).find(
					(node: FlowNode) => node.id === 'decide',
				)
				return step?.config?.tableRef ?? null
			},
			{ timeout: 30_000 },
		)
		.toBe(tableId)
})

// @e2e flow-decision-tables::a-draft-with-an-unknown-table-reference-cannot-be-published
test('a draft naming a table nobody stored is named by Check and cannot be published', async ({
	page,
}) => {
	const missing = `nope-${RUN}`
	const id = await draft(
		`Onbekende tabel ${RUN}`,
		[
			{
				id: 'decide',
				type: 'openregister.decision-table',
				label: 'Bepaal vervoerder',
				config: { tableRef: missing },
			},
		],
		ONE_STEP,
	)
	await openEditor(page, id)

	await page.getByRole('button', { name: 'Check' }).click()
	const finding = page
		.locator('.cn-flow-canvas-messages__text', { hasText: missing })
		.first()
	await expect(finding).toBeVisible()
	await expect(finding).toContainText('openregister.decision-table')

	await page
		.locator('.app-sidebar-header')
		.getByRole('button', { name: 'Actions' })
		.click()
	await page.getByRole('menuitem', { name: 'Publish' }).click()
	const confirm = page.getByTestId('flow-publish-dialog')
	await expect(confirm).toBeVisible()
	await confirm.getByTestId('flow-publish-confirm').click()
	await expect(
		page
			.locator('.cn-flow-canvas-messages__text', {
				hasText: /refused|cannot be published/,
			})
			.first(),
	).toBeVisible()
	await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Draft')

	// Still the same draft, nothing published.
	const head = await (await admin.get(`${API}/flows/${id}`)).json()
	expect(head.lifecycleStatus).toBe('draft')
	expect(
		(head.nodes ?? []).find((node: FlowNode) => node.id === 'decide')?.config
			?.tableRef,
	).toBe(missing)
	const versions = await (await admin.get(`${API}/flows/${id}/versions`)).json()
	expect(
		(versions.results ?? []).filter(
			(row: { status: string }) => row.status === 'published',
		),
	).toEqual([])
})

// @e2e flow-decision-tables::a-flow-decides-with-a-stored-table
test('a flow decides with the stored table and routes on its outcome', async ({
	page,
}) => {
	const name = `Verzending ${RUN}`
	const id = await draft(
		name,
		[
			{
				id: 'weigh',
				type: 'openregister.set-fields',
				label: 'Weeg pakket',
				config: { set: { gewicht: 3 } },
			},
			{
				id: 'decide',
				type: 'openregister.decision-table',
				label: 'Bepaal vervoerder',
				config: { tableRef: KEY },
			},
			{
				id: 'route',
				type: 'openregister.switch',
				label: 'Op vervoerder',
				config: {},
				exits: [
					{
						id: 'post',
						condition: { '==': [{ var: 'json.vervoerder' }, 'post'] },
					},
					// An exclusive switch needs an else.
					{ id: 'koerier' },
				],
			},
			{
				id: 'byPost',
				type: 'openregister.set-fields',
				label: 'Per post',
				config: { set: { verzonden: 'post' } },
			},
			{
				id: 'byCourier',
				type: 'openregister.set-fields',
				label: 'Per koerier',
				config: { set: { verzonden: 'koerier' } },
			},
		],
		[
			{ id: 'e1', from: 'start', to: 'weigh' },
			{ id: 'e2', from: 'weigh', to: 'decide' },
			{ id: 'e3', from: 'decide', to: 'route' },
			{ id: 'e4', from: 'route', fromExit: 'post', to: 'byPost' },
			{ id: 'e5', from: 'route', fromExit: 'koerier', to: 'byCourier' },
			{ id: 'e6', from: 'byPost', to: 'end' },
			{ id: 'e7', from: 'byCourier', to: 'end' },
		],
	)
	const published = await admin.post(`${API}/flows/${id}/publish`, { data: {} })
	expect(published.status(), await published.text()).toBeLessThan(300)
	const started = await admin.post(`${API}/flows/${id}/run`, {
		data: { sync: true },
	})
	expect(started.status(), await started.text()).toBeLessThan(300)
	const runUuid = String((await started.json()).uuid)

	await page.goto(`${APP}/flow-runs/${runUuid}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByTestId('run-detail-title')).toContainText(name, {
		timeout: 30_000,
	})
	await expect(page.getByTestId('run-detail-status')).toHaveText('Completed', {
		timeout: 30_000,
	})
	// Three kilos is light: only the stored table says post, without its
	// answer the switch would take its else to the courier.
	await expect(stepRow(page, 'Bepaal vervoerder')).not.toContainText('Not reached')
	await expect(stepRow(page, 'Per post')).not.toContainText('Not reached')
	await expect(stepRow(page, 'Per koerier')).toContainText('Not reached')
})
