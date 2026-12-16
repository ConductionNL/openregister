import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publishing a flow from its page: the Publish dialog says what the next
 * semantic version will be BEFORE it is published, names what a breaking
 * change removes, and lets the author raise a compatible change to a major
 * one. After the publish the version pill reads the new number.
 *
 * @e2e flow-semantic-versions::the-first-publish-is-100
 * @e2e flow-semantic-versions::a-removed-step-is-major
 * @e2e flow-semantic-versions::a-removed-edge-is-major-even-with-every-node-intact
 * @e2e flow-semantic-versions::the-preflight-names-what-was-removed
 * @e2e flow-semantic-versions::adding-is-minor
 * @e2e flow-semantic-versions::an-identical-republish-is-minor-not-a-refusal
 * @e2e flow-semantic-versions::an-author-raises-a-minor-to-a-major
 *
 * HERMETIC BY CONSTRUCTION. Every test creates its own flow over the API and
 * removes it; the publish itself is done in the browser.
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

/** Three steps: start -> wait one day -> end. */
const THREE_STEPS = {
	nodes: [
		{ id: 'start', type: 'openregister.trigger-manual', config: {} },
		{ id: 'pause', type: 'openregister.wait', config: { for: '1 day' } },
		{ id: 'done', type: 'openregister.end', config: {} },
	],
	edges: [
		{ id: 'e1', from: 'start', to: 'pause' },
		{ id: 'e2', from: 'pause', to: 'done' },
	],
}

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
 * Create a flow as a draft and remember it for clean-up.
 *
 * @param name The flow's name.
 * @return The flow id.
 */
async function createFlow(name: string): Promise<string> {
	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-publish-version e2e spec.',
			trigger: 'manual',
			enabled: true,
			...THREE_STEPS,
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const id = String((await created.json()).id)
	flows.push(id)
	return id
}

/**
 * Publish version 1 over the API and open a draft of it carrying `graph`.
 *
 * @param id The flow id.
 * @param graph The draft's nodes and edges, or null to keep the published graph.
 */
async function publishThenDraft(
	id: string,
	graph: { nodes: object[]; edges: object[] } | null,
): Promise<void> {
	const published = await admin.post(`${API}/flows/${id}/publish`, { data: {} })
	expect(published.status(), await published.text()).toBeLessThan(300)
	expect((await published.json()).semver).toBe('1.0.0')
	const draft = await admin.post(`${API}/flows/${id}/draft`, { data: {} })
	expect(draft.status(), await draft.text()).toBeLessThan(300)
	if (graph !== null) {
		const saved = await admin.put(`${API}/flows/${id}`, { data: graph })
		expect(saved.status(), await saved.text()).toBeLessThan(300)
	}
}

/**
 * Open the flow's page and its Publish dialog from the sidebar's actions.
 *
 * @param page The page.
 * @param id The flow id.
 * @return The dialog.
 */
async function openPublishDialog(page: Page, id: string) {
	await page.goto(`${APP}/flows/${id}`, { waitUntil: 'domcontentloaded' })
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) > 0) {
		await modal.first().getByRole('button', { name: 'Close' }).click()
	}
	await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Draft', {
		timeout: 30_000,
	})

	await page
		.locator('.app-sidebar-header')
		.getByRole('button', { name: 'Actions' })
		.click()
	await page.getByRole('menuitem', { name: 'Publish' }).click()
	const dialog = page.getByTestId('flow-publish-dialog')
	await expect(dialog).toBeVisible()
	return dialog
}

/**
 * Confirm the dialog and wait for the page to show the published version.
 *
 * @param page The page.
 * @param dialog The dialog.
 * @param version The semantic version the pill must read.
 */
async function confirmAndExpect(
	page: Page,
	dialog: ReturnType<Page['getByTestId']>,
	version: string,
): Promise<void> {
	await dialog.getByTestId('flow-publish-confirm').click()
	await expect(dialog).toBeHidden()
	await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Published')
	await expect(page.getByTestId('flow-version').first()).toHaveText(`v${version}`)
}

test('the first publish of a flow is 1.0.0, said before it happens', async ({
	page,
}) => {
	const id = await createFlow(`Eerste ${RUN}`)

	const dialog = await openPublishDialog(page, id)
	await expect(dialog.getByTestId('flow-publish-next')).toHaveText(
		'This is the first version of this flow. It becomes 1.0.0.',
	)
	await confirmAndExpect(page, dialog, '1.0.0')

	const versions = await (await admin.get(`${API}/flows/${id}/versions`)).json()
	expect(
		versions.results.map((row: { version: number; semver: string }) => [
			row.version,
			row.semver,
		]),
	).toEqual([[1, '1.0.0']])
})

test('a draft that removes a step is a breaking change that names the step and its connections', async ({
	page,
}) => {
	const id = await createFlow(`Weg ${RUN}`)
	await publishThenDraft(id, {
		nodes: [THREE_STEPS.nodes[0], THREE_STEPS.nodes[2]],
		edges: [{ id: 'e3', from: 'start', to: 'done' }],
	})

	const dialog = await openPublishDialog(page, id)
	await expect(dialog.getByTestId('flow-publish-next')).toHaveText(
		'Version 1.0.0 becomes 2.0.0.',
	)
	await expect(dialog.getByTestId('flow-publish-verdict')).toContainText(
		'This is a breaking change.',
	)
	const removals = dialog.getByTestId('flow-publish-removals')
	await expect(removals).toContainText('pause')
	await expect(removals).toContainText('start->pause')
	await expect(removals).toContainText('pause->done')
	// A breaking change cannot be talked down, so there is nothing to tick.
	await expect(dialog.getByTestId('flow-publish-force-major')).toHaveCount(0)

	await confirmAndExpect(page, dialog, '2.0.0')
})

test('a draft that removes only a connection is still a breaking change', async ({
	page,
}) => {
	const id = await createFlow(`Lijn ${RUN}`)
	// Version 1 gets a second path start -> done; the draft drops it again and
	// keeps every step.
	const published = await admin.put(`${API}/flows/${id}`, {
		data: {
			nodes: THREE_STEPS.nodes,
			edges: [...THREE_STEPS.edges, { id: 'e3', from: 'start', to: 'done' }],
		},
	})
	expect(published.status(), await published.text()).toBeLessThan(300)
	await publishThenDraft(id, THREE_STEPS)

	const dialog = await openPublishDialog(page, id)
	await expect(dialog.getByTestId('flow-publish-next')).toHaveText(
		'Version 1.0.0 becomes 2.0.0.',
	)
	await expect(dialog.getByTestId('flow-publish-verdict')).toContainText(
		'This is a breaking change.',
	)
	const removals = dialog.getByTestId('flow-publish-removals')
	await expect(removals).toContainText('start->done')
	await expect(removals.locator('li')).toHaveCount(1)

	await confirmAndExpect(page, dialog, '2.0.0')
})

test('a draft that only adds a step is compatible and becomes the next minor', async ({
	page,
}) => {
	const id = await createFlow(`Erbij ${RUN}`)
	await publishThenDraft(id, {
		nodes: [
			...THREE_STEPS.nodes,
			{ id: 'later', type: 'openregister.wait', config: { for: '2 days' } },
		],
		// The new step is wired in AND out, so it is not a dead end, and no
		// existing connection is removed.
		edges: [
			...THREE_STEPS.edges,
			{ id: 'e3', from: 'pause', to: 'later' },
			{ id: 'e4', from: 'later', to: 'done' },
		],
	})

	const dialog = await openPublishDialog(page, id)
	await expect(dialog.getByTestId('flow-publish-next')).toHaveText(
		'Version 1.0.0 becomes 1.1.0.',
	)
	await expect(dialog.getByTestId('flow-publish-verdict')).toHaveText(
		'This change removes nothing, so it stays compatible.',
	)
	await expect(dialog.getByTestId('flow-publish-removals')).toHaveCount(0)

	await confirmAndExpect(page, dialog, '1.1.0')
})

test('an unchanged draft publishes as the next minor instead of being refused', async ({
	page,
}) => {
	const id = await createFlow(`Zelfde ${RUN}`)
	await publishThenDraft(id, null)

	const dialog = await openPublishDialog(page, id)
	await expect(dialog.getByTestId('flow-publish-next')).toHaveText(
		'Version 1.0.0 becomes 1.1.0.',
	)
	await expect(dialog.getByTestId('flow-publish-verdict')).toHaveText(
		'This change removes nothing, so it stays compatible.',
	)

	await confirmAndExpect(page, dialog, '1.1.0')
})

test('an author raises a changed value to a breaking change', async ({ page }) => {
	const id = await createFlow(`Waarde ${RUN}`)
	await publishThenDraft(id, {
		nodes: [
			THREE_STEPS.nodes[0],
			{ id: 'pause', type: 'openregister.wait', config: { for: '3 days' } },
			THREE_STEPS.nodes[2],
		],
		edges: THREE_STEPS.edges,
	})

	const dialog = await openPublishDialog(page, id)
	// The comparison sees no removal: only a value changed.
	await expect(dialog.getByTestId('flow-publish-next')).toHaveText(
		'Version 1.0.0 becomes 1.1.0.',
	)
	await expect(dialog.getByTestId('flow-publish-verdict')).toHaveText(
		'This change removes nothing, so it stays compatible.',
	)

	// The author knows better and says so.
	await dialog.getByText('Publish as a breaking change anyway').click()
	await expect(
		dialog.getByRole('checkbox', {
			name: 'Publish as a breaking change anyway',
		}),
	).toBeChecked()
	await confirmAndExpect(page, dialog, '2.0.0')
})
