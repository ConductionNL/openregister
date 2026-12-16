import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE STEP PICKER IS THE CATALOGUE, AND A STEP'S FORM IS THE CATALOGUE'S FORM.
 *
 * 1. The "Add a step" picker shows one card per catalogue entry the editor
 *    read, each with the step's name, description and id; every entry it was
 *    built from carries an icon.
 * 2. "Ask a person or group" is in the picker under that name, and its edit
 *    dialog asks for the assignee and the candidates with people-and-groups
 *    pickers, never a bare text box.
 * 3. An "Edit fields" step with nothing to set, and one whose `set` holds an
 *    empty field path, are stored as half-done drafts; Check names what is
 *    wrong, naming the step, and publishing is refused.
 *
 * HERMETIC BY CONSTRUCTION. Every test creates its own flow and removes it.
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
test.describe.configure({ timeout: 120_000 })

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
 * Store a draft flow start -> (step) -> end.
 *
 * @param name The flow's name.
 * @param step The middle step, or null for a flow without one.
 * @return The flow id.
 */
async function draft(
	name: string,
	step: { type: string; config: object } | null,
): Promise<string> {
	const nodes: object[] = [
		{ id: 'start', type: 'openregister.trigger-manual', config: {} },
	]
	const edges: object[] = []
	if (step !== null) {
		nodes.push({ id: 'step', ...step })
		edges.push(
			{ id: 'e1', from: 'start', to: 'step' },
			{ id: 'e2', from: 'step', to: 'done' },
		)
	} else {
		edges.push({ id: 'e1', from: 'start', to: 'done' })
	}
	nodes.push({ id: 'done', type: 'openregister.end', config: {} })

	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-palette-node-forms e2e spec.',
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
 * Open the step picker.
 *
 * @param page The page.
 * @return The picker dialog.
 */
async function openPicker(page: Page): Promise<Locator> {
	await page.getByTestId('flow-add-step').click()
	const picker = page.getByTestId('flow-step-picker')
	await expect(picker).toBeVisible()
	await expect(picker.getByTestId('flow-step-picker-item').first()).toBeVisible({
		timeout: 30_000,
	})
	return picker
}

/**
 * The picker card of one step, by its exact name.
 *
 * @param picker The picker.
 * @param name The step's display name.
 */
function card(picker: Locator, name: string): Locator {
	return picker
		.getByTestId('flow-step-picker-item')
		.filter({
			has: picker.page().locator('.cn-step-picker__name', {
				hasText: new RegExp(`^${name}$`),
			}),
		})
		.first()
}

/**
 * Press Check and assert a canvas message names the step and what it lacks.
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
	await expect(finding).toContainText('openregister.set-fields')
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

/** One catalogue entry, as the editor reads it. */
interface CatalogueEntry {
	id: string
	displayName?: string
	description?: string
	icon?: string
}

// @e2e flow-nodes::the-palette-is-built-from-the-catalogue
test('the step picker shows every catalogue entry with its name, description and id', async ({
	page,
}) => {
	const id = await draft(`Palet ${RUN}`, null)

	// The catalogue the editor itself reads, captured off the wire.
	const reads: Array<Promise<unknown>> = []
	page.on('response', (response) => {
		if (
			/\/flow\/node-catalog(\?|$)/.test(response.url())
			&& response.status() === 200
		) {
			reads.push(response.json())
		}
	})
	await openEditor(page, id)
	const picker = await openPicker(page)
	await expect.poll(() => reads.length, { timeout: 30_000 }).toBeGreaterThan(0)
	const body = (await reads[reads.length - 1]) as { results?: CatalogueEntry[] }
	const entries: CatalogueEntry[] = body.results ?? []
	expect(entries.length).toBeGreaterThan(0)
	for (const entry of entries) {
		expect(entry.id, JSON.stringify(entry)).toBeTruthy()
		expect(entry.displayName, `${entry.id} has no displayName`).toBeTruthy()
		expect(entry.description, `${entry.id} has no description`).toBeTruthy()
		expect(entry.icon, `${entry.id} has no icon`).toBeTruthy()
	}

	// One card per entry the editor read.
	await expect(picker.getByTestId('flow-step-picker-item')).toHaveCount(
		entries.length,
	)

	// Each card carries its entry's name, description and id.
	const editFields = entries.find(
		(entry) => entry.id === 'openregister.set-fields',
	)
	expect(editFields, 'the catalogue has no Edit fields step').toBeTruthy()
	const editCard = card(picker, String(editFields!.displayName))
	await expect(editCard).toBeVisible()
	await expect(editCard.locator('.cn-step-picker__description')).toHaveText(
		String(editFields!.description),
	)
	await expect(editCard.locator('.cn-step-picker__id')).toHaveText(
		'openregister.set-fields',
	)
})

// @e2e flow-user-task-node::the-catalog-serves-the-node-with-typed-performer-fields
// @e2e flow-user-task-node::the-catalog-serves-the-nodes-form
test('the node catalog offers the user-task node with its form', async ({
	page,
}) => {
	const id = await draft(`Vraag ${RUN}`, null)
	await openEditor(page, id)

	// The step is in the picker under its plain name.
	const picker = await openPicker(page)
	const ask = card(picker, 'Ask a person or group')
	await expect(ask).toBeVisible()
	await expect(ask.locator('.cn-step-picker__id')).toHaveText(
		'openregister.user-task',
	)
	await expect(ask.locator('.cn-step-picker__description')).not.toBeEmpty()
	await ask.dispatchEvent('click')
	await expect(picker).toBeHidden()

	// Its form asks who with people-and-groups pickers.
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	const node = page
		.locator('.cn-flow-node', { hasText: /^\s*Ask a person or group/ })
		.first()
	await expect(node).toBeVisible()
	await node.click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog', { name: 'Ask a person or group' })
	await expect(dialog).toBeVisible()

	await expect(dialog.getByTestId('flow-node-principal-assignee')).toBeVisible()
	await expect(dialog.getByTestId('flow-node-principal-candidates')).toBeVisible()
	// Each is a people-and-groups picker that finds a user and a group.
	const candidates = dialog.getByRole('combobox', { name: 'Candidates' })
	await expect(
		dialog.getByRole('combobox', { name: 'Assign directly to' }),
	).toBeVisible()
	await candidates.click()
	await candidates.fill(ADMIN)
	await expect(
		page.locator('.vs__dropdown-option', { hasText: ADMIN }).first(),
	).toBeVisible({ timeout: 15_000 })
	await candidates.press('Enter')
	await expect(
		dialog
			.getByTestId('flow-node-principal-candidates')
			.locator('.vs__selected')
			.first(),
	).toBeVisible()
	// No performer is a bare text box.
	await expect(
		dialog.getByRole('textbox', {
			name: /^(Assign directly to|Candidates|Candidate users|Candidate groups|Candidate role)$/i,
		}),
	).toHaveCount(0)
})

// @e2e flow-nodes::an-empty-edit-fields-configuration-is-rejected
test('an Edit fields step with nothing to set is named by Check and cannot be published', async ({
	page,
}) => {
	const id = await draft(`Niets ${RUN}`, {
		type: 'openregister.set-fields',
		config: { set: {} },
	})
	await openEditor(page, id)

	await expectCheckToName(
		page,
		'Choose at least one field to set, compute, rename or remove.',
	)
	await expect(
		page.locator('.cn-flow-canvas-messages__text', {
			hasText: 'Choose at least one field to set, compute, rename or remove.',
		}),
	).toContainText('openregister.set-fields')
	await expectPublishRefused(page, id)
	expect(
		(await (await admin.get(`${API}/flows/${id}`)).json()).lifecycleStatus,
	).toBe('draft')
})

// @e2e flow-nodes::an-empty-field-path-is-refused-when-the-flow-is-saved
test('an Edit fields step with an empty field path is named by Check and cannot be published', async ({
	page,
}) => {
	const id = await draft(`Leeg pad ${RUN}`, {
		type: 'openregister.set-fields',
		config: { set: { '': 'klaar' } },
	})
	await openEditor(page, id)

	await expectCheckToName(page, 'A "set" entry has an empty field path.')
	await expect(
		page.locator('.cn-flow-canvas-messages__text', {
			hasText: 'A "set" entry has an empty field path.',
		}),
	).toContainText('openregister.set-fields')
	await expectPublishRefused(page, id)
	expect(
		(await (await admin.get(`${API}/flows/${id}`)).json()).lifecycleStatus,
	).toBe('draft')
})
