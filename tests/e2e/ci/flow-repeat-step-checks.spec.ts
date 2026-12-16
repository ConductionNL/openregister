import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An unusable "Repeat until done" step is caught before it can run.
 *
 * A draft may hold half-done work, so the editor stores it. Check then names
 * what the repeat step is missing, and publishing the draft is refused, so
 * the loop never runs.
 *
 * @e2e flow-iteration::a-sourceless-loop-is-refused
 * @e2e flow-iteration::an-empty-body-is-refused
 * @e2e flow-iteration::a-non-positive-limit-is-refused
 * @e2e flow-preflight::a-blocked-document-reports-its-findings
 * @e2e flow-iteration::overrun-fails-by-default
 * @e2e flow-iteration::stopping-is-available-but-must-be-chosen
 *
 * And a published repeat step whose source never runs out: by default the run
 * fails and its page names the limit; with "stop" chosen it ends the loop and
 * carries on to the end step.
 *
 * HERMETIC BY CONSTRUCTION. Every test creates its own flow and removes it.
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
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

let admin: APIRequestContext
const flows: string[] = []

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
})

test.afterAll(async () => {
	for (const id of flows) {
		await admin.delete(`${API}/flows/${id}`)
	}
	await admin.dispose()
})

/**
 * Store a draft flow start -> loop -> end, with the loop's config as given.
 *
 * @param name The flow's name.
 * @param loop The repeat step's config, or null for a flow without one.
 * @return The flow id.
 */
async function draft(name: string, loop: object | null): Promise<string> {
	const nodes: object[] = [
		{ id: 'start', type: 'openregister.trigger-manual', config: {} },
	]
	const edges: object[] = []
	if (loop !== null) {
		nodes.push({ id: 'loop', type: 'openregister.iterate', config: loop })
		edges.push(
			{ id: 'e1', from: 'start', to: 'loop' },
			{ id: 'e2', from: 'loop', to: 'done' },
		)
	} else {
		edges.push({ id: 'e1', from: 'start', to: 'done' })
	}
	nodes.push({ id: 'done', type: 'openregister.end', config: {} })

	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-repeat-step-checks e2e spec.',
			trigger: 'manual',
			enabled: true,
			nodes,
			edges,
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const id = String((await created.json()).id)
	flows.push(id)
	return id
}

/**
 * Open the flow's editor.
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
 * Press Check and return the canvas message that names the step.
 *
 * @param page The page.
 * @param missing The words that say what the step lacks.
 */
async function expectCheckToName(page: Page, missing: string): Promise<void> {
	await page.getByRole('button', { name: 'Check' }).click()
	const finding = page.locator('.cn-flow-canvas-messages__text', {
		hasText: missing,
	})
	await expect(finding).toBeVisible()
	await expect(finding).toContainText('openregister.iterate')
}

/**
 * Try to publish from the sidebar and assert nothing was published.
 *
 * @param page The page.
 * @param id The flow id.
 */
async function expectPublishRefused(page: Page, id: string): Promise<void> {
	await page
		.locator('.app-sidebar-header')
		.getByRole('button', { name: 'Actions' })
		.click()
	await page.getByRole('menuitem', { name: 'Publish' }).click()
	const dialog = page.getByTestId('flow-publish-dialog')
	await expect(dialog).toBeVisible()
	await dialog.getByTestId('flow-publish-confirm').click()

	await expect(
		page
			.locator('.cn-flow-canvas-messages__text', {
				hasText: /refused|cannot be published/,
			})
			.first(),
	).toBeVisible()
	await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Draft')

	const head = await (await admin.get(`${API}/flows/${id}`)).json()
	expect(head.lifecycleStatus).toBe('draft')
	const versions = await (await admin.get(`${API}/flows/${id}/versions`)).json()
	expect(
		(versions.results ?? []).filter(
			(row: { status: string }) => row.status === 'published',
		),
	).toEqual([])
}

test('a repeat step added from the palette without a source is named by Check and cannot be published', async ({
	page,
}) => {
	const id = await draft(`Herhaal ${RUN}`, null)
	await openEditor(page, id)

	// The author adds the step from the palette and saves the half-done draft.
	await page.getByTestId('flow-add-step').click()
	await page.getByText('Repeat until done').first().click()
	await page.getByTestId('flow-save-button').click()
	await expect
		.poll(async () => {
			const stored = await (await admin.get(`${API}/flows/${id}`)).json()
			return (stored.nodes ?? []).some(
				(node: { type: string }) => node.type === 'openregister.iterate',
			)
		})
		.toBe(true)

	await expectCheckToName(
		page,
		'A repeat step needs a source that produces each batch.',
	)
	await expectPublishRefused(page, id)
})

test('a repeat step with nothing to repeat is named by Check and cannot be published', async ({
	page,
}) => {
	const id = await draft(`Leeg ${RUN}`, {
		source: { type: 'openregister.set-fields', config: { set: {} } },
		body: [],
	})
	await openEditor(page, id)

	await expectCheckToName(page, 'A repeat step needs at least one step to repeat.')
	await expectPublishRefused(page, id)
})

test('a repeat step limited to zero passes is named by Check and cannot be published', async ({
	page,
}) => {
	const id = await draft(`Nul ${RUN}`, {
		source: { type: 'openregister.set-fields', config: { set: {} } },
		body: [{ type: 'openregister.set-fields', config: { set: {} } }],
		maxIterations: 0,
	})
	await openEditor(page, id)

	await expectCheckToName(page, 'A repeat step needs a positive iteration limit.')
	await expectPublishRefused(page, id)
})

/**
 * Publish a flow whose repeat step's source never runs out, run it, and
 * return the run's uuid.
 *
 * @param name The flow's name.
 * @param onLimit What the step does at its limit, or null for the default.
 * @return The run uuid.
 */
async function runEndlessLoop(
	name: string,
	onLimit: string | null,
): Promise<string> {
	const loop: Record<string, unknown> = {
		source: {
			type: 'openregister.set-fields',
			config: { set: { page: 'next' } },
		},
		body: [
			{ type: 'openregister.set-fields', config: { set: { seen: 'yes' } } },
		],
		maxIterations: 3,
	}
	if (onLimit !== null) {
		loop.onLimit = onLimit
	}
	const id = await draft(name, loop)
	const published = await admin.post(`${API}/flows/${id}/publish`, { data: {} })
	expect(published.status(), await published.text()).toBeLessThan(300)
	const run = await admin.post(`${API}/flows/${id}/run`, { data: { sync: true } })
	expect(run.status(), await run.text()).toBeLessThan(300)
	return String((await run.json()).uuid)
}

/**
 * Open a run's page.
 *
 * @param page The page.
 * @param uuid The run uuid.
 * @param name The flow's name, which the title carries.
 */
async function openRun(page: Page, uuid: string, name: string): Promise<void> {
	await page.goto(`${APP}/flow-runs/${uuid}`, { waitUntil: 'domcontentloaded' })
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) > 0) {
		await modal.first().getByRole('button', { name: 'Close' }).click()
	}
	await expect(page.getByTestId('run-detail-title')).toContainText(name, {
		timeout: 30_000,
	})
}

test('a repeat step whose source never runs out fails the run and names its limit', async ({
	page,
}) => {
	const name = `Eindeloos ${RUN}`
	const uuid = await runEndlessLoop(name, null)
	await openRun(page, uuid, name)

	await expect(page.getByTestId('run-detail-status')).toHaveText('Failed')
	await expect(page.getByTestId('run-detail-failure')).toContainText(
		'did not finish within 3 iterations',
	)

	const steps = page.getByTestId('run-detail-steps')
	const end = steps
		.locator('li')
		.filter({ has: page.locator('strong', { hasText: /^End$/ }) })
	await expect(end).toContainText('Not reached')
})

test('a repeat step told to stop at its limit ends the loop and the run carries on', async ({
	page,
}) => {
	const name = `Begrensd ${RUN}`
	const uuid = await runEndlessLoop(name, 'stop')
	await openRun(page, uuid, name)

	await expect(page.getByTestId('run-detail-status')).toHaveText('Completed')
	await expect(page.getByTestId('run-detail-failure')).toHaveCount(0)

	const steps = page.getByTestId('run-detail-steps')
	const end = steps
		.locator('li')
		.filter({ has: page.locator('strong', { hasText: /^End$/ }) })
	await expect(end).toBeVisible()
	await expect(end).not.toContainText('Not reached')
})
