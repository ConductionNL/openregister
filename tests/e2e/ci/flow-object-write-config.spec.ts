import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE OBJECT-WRITE STEP IN THE FLOW EDITOR: WHERE AN AUTHOR FINDS IT, AND
 * WHAT THE EDITOR REFUSES BEFORE IT CAN RUN.
 *
 * Spec flow-object-write-node, REQ-OWN-001 and the save-time halves of
 * REQ-OWN-009 and REQ-OWN-012:
 *
 * 1. the step picker of a new flow offers "Write an object" with its
 *    description, to an administrator and to an ordinary user alike, and the
 *    catalogue the page loaded carries its icon;
 * 2. an author who types an unusable configuration into the step's JSON pane
 *    and saves keeps a draft, but Check names the fault and Publish is
 *    refused naming it, so the broken step never becomes a version that runs.
 *    "Saving" a flow that can run is publishing it: a draft is the editor's
 *    scratch copy (flow-versioning), and flow-decision-tables relies on a
 *    broken draft staying editable.
 *
 * HERMETIC. It creates its own user and flows and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const AUTHOR = `auteur${RUN}`
const AUTHOR_PASS = `Schrijfstap-${RUN}-e2e!`

test.use({
	...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}),
	viewport: { width: 1600, height: 1000 },
})
test.describe.configure({ mode: 'serial', timeout: 120_000 })

let admin: APIRequestContext
const flows: string[] = []

/**
 * Keep the first-visit support dialog from covering the editor.
 *
 * @param page The page.
 */
async function quietDialogs(page: Page): Promise<void> {
	await page.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& key.startsWith('cn-support-dialog-shown:')
			) {
				return '1'
			}
			return read.call(this, key)
		}
	})
}

/**
 * Open a new flow's editor and its step picker, and return the picker's
 * "Write an object" entry together with the node catalogue the page loaded.
 *
 * @param page The page, signed in.
 * @return The entry and the catalogue row the page received for it.
 */
async function writeEntryInPicker(page: Page): Promise<{
	entry: ReturnType<Page['locator']>
	row: Record<string, unknown> | undefined
}> {
	await quietDialogs(page)
	const catalogue = page.waitForResponse(
		(response) =>
			/\/apps\/openregister\/api(\/v1)?\/flow\/node-catalog$/.test(
				new URL(response.url()).pathname,
			) && response.status() === 200,
		{ timeout: 60_000 },
	)
	await page.goto(`${APP}/flows`, { waitUntil: 'domcontentloaded' })
	const newFlow = page
		.getByTestId('cn-cta-primary')
		.filter({ hasText: 'New flow' })
	await expect(newFlow).toBeVisible({ timeout: 30_000 })
	await newFlow.click()
	await expect(page.getByRole('toolbar', { name: 'Flow editor' })).toBeVisible({
		timeout: 30_000,
	})

	const body = await (await catalogue).json()
	const rows: Array<Record<string, unknown>> = body.results ?? body
	const row = rows.find(
		(candidate) => candidate.id === 'openregister.object-write',
	)

	const add = page.locator('[data-testid="flow-add-step"]')
	await expect(add).toBeVisible()
	await add.dispatchEvent('click')
	const picker = page.locator('[data-testid="flow-step-picker"]')
	await expect(picker).toBeVisible()
	const entry = picker.locator('[data-testid="flow-step-picker-item"]').filter({
		has: page.locator('.cn-step-picker__id', {
			hasText: /^openregister\.object-write$/,
		}),
	})

	return { entry, row }
}

/**
 * Assert the picker entry an author sees, and the catalogue row behind it.
 *
 * @param page The page.
 * @return The icon the catalogue gave the step, and how many such steps the canvas holds after picking it.
 */
async function expectWriteStepOffered(
	page: Page,
): Promise<{ icon: string; onCanvas: number }> {
	const { entry, row } = await writeEntryInPicker(page)
	await expect(
		entry,
		'the picker does not offer the object-write step',
	).toHaveCount(1)
	await expect(entry.locator('.cn-step-picker__name')).toHaveText(
		'Write an object',
	)
	await expect(entry.locator('.cn-step-picker__description')).toContainText(
		'Create, update, upsert or delete an OpenRegister object',
	)
	await expect(entry, 'the step is offered but locked').not.toHaveClass(
		/cn-step-picker__item--locked/,
	)
	expect(row, 'the catalogue the page loaded has no object-write row').toBeTruthy()
	expect(String(row?.icon ?? ''), 'the object-write step has no icon').toMatch(
		/\.svg$|^icon-|^data:image/,
	)

	// Picking it places it on the canvas.
	await entry.dispatchEvent('click')
	await expect(page.locator('[data-testid="flow-step-picker"]')).toBeHidden()
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await expect(
		page.locator('.cn-flow-node', { hasText: 'Write an object' }),
	).toHaveCount(1)

	return {
		icon: String(row?.icon ?? ''),
		onCanvas: await page
			.locator('.cn-flow-node', { hasText: 'Write an object' })
			.count(),
	}
}

/**
 * A browser page signed in as the spec's ordinary user.
 *
 * @param browser The browser.
 * @return The page.
 */
async function signedInAsAuthor(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${AUTHOR}:${AUTHOR_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	const page = await context.newPage()
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('#user-menu, header [aria-label="Settings menu"]').first(),
	).toBeVisible({ timeout: 60_000 })
	const me = await page.evaluate(
		() =>
			(
				window as unknown as {
					OC?: { getCurrentUser?: () => { uid: string } }
				}
			).OC?.getCurrentUser?.().uid,
	)
	expect(me).toBe(AUTHOR)
	return page
}

/**
 * Store a draft manual flow whose one step writes an object with a workable configuration.
 *
 * @param name The flow's name.
 * @return The flow id.
 */
async function draftWithWriteStep(name: string): Promise<string> {
	const created = await admin.post(`${API}/flows`, {
		data: {
			name,
			description: 'Created by the flow-object-write-config e2e spec.',
			trigger: 'manual',
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				{
					id: 'write',
					type: 'openregister.object-write',
					label: 'Schrijf zaak',
					config: {
						register: 'e2e-register',
						schema: 'e2e-schema',
						operation: 'create',
						fields: { title: '{{title}}' },
					},
				},
				{ id: 'end', type: 'openregister.end', config: {} },
			],
			edges: [
				{ id: 'e1', from: 'start', to: 'write' },
				{ id: 'e2', from: 'write', to: 'end' },
			],
		},
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const id = String((await created.json()).id)
	flows.push(id)
	return id
}

/** One unusable configuration and the words the refusal must name. */
interface Refusal {
	scenario: string
	config: Record<string, unknown>
	names: RegExp
}

const REFUSALS: Refusal[] = [
	{
		scenario: 'a step with no schema',
		config: {
			register: 'e2e-register',
			operation: 'create',
			fields: { title: '{{title}}' },
		},
		names: /needs a schema/,
	},
	{
		scenario: 'an upsert with no match',
		config: {
			register: 'e2e-register',
			schema: 'e2e-schema',
			operation: 'upsert',
			fields: { title: '{{title}}' },
		},
		names: /operation "upsert" needs at least one match property and value/,
	},
	{
		scenario: 'an unknown operation',
		config: {
			register: 'e2e-register',
			schema: 'e2e-schema',
			operation: 'purge',
			fields: { title: '{{title}}' },
		},
		names: /Unknown operation "purge"/,
	},
	{
		scenario: 'a delete with no match',
		config: {
			register: 'e2e-register',
			schema: 'e2e-schema',
			operation: 'delete',
			confirmDelete: true,
		},
		names: /operation "delete" needs at least one match property and value/,
	},
	{
		scenario: 'a delete without the acknowledgement',
		config: {
			register: 'e2e-register',
			schema: 'e2e-schema',
			operation: 'delete',
			match: [{ property: 'sourceId', value: '{{id}}' }],
		},
		names: /"confirmDelete": true, as a boolean/,
	},
	{
		scenario: 'a delete acknowledged with the text "true"',
		config: {
			register: 'e2e-register',
			schema: 'e2e-schema',
			operation: 'delete',
			confirmDelete: 'true',
			match: [{ property: 'sourceId', value: '{{id}}' }],
		},
		names: /"confirmDelete": true, as a boolean/,
	},
]

/**
 * Type a configuration into the write step's JSON pane, save the draft, and
 * prove the editor refuses to let it become a version: Check names the fault,
 * Publish is refused naming it, and the flow stays a draft with no published version.
 *
 * @param page The page, signed in as the admin.
 * @param refusal The configuration and the words the refusal must name.
 * @return The publish answer's status and detail, the flow's lifecycle and its published versions afterwards.
 */
async function expectRefused(
	page: Page,
	refusal: Refusal,
): Promise<{
	status: number
	detail: string
	lifecycle: string
	published: unknown[]
}> {
	const id = await draftWithWriteStep(`Schrijfstap ${refusal.scenario} ${RUN}`)
	await quietDialogs(page)
	await page.goto(`${APP}/flows/${id}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Draft', {
		timeout: 30_000,
	})
	for (const dialog of await page.locator('[data-testid="cn-modal"]').all()) {
		await dialog.getByRole('button', { name: 'Close' }).first().click()
	}

	// The author's edit: the whole configuration in the advanced JSON pane.
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await page.locator('.cn-flow-node', { hasText: 'Schrijf zaak' }).first().click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog', { name: 'Write an object' })
	await expect(dialog).toBeVisible()
	await dialog.locator('summary', { hasText: 'Advanced: edit as JSON' }).click()
	await dialog
		.getByRole('textbox', { name: 'Configuration (JSON)' })
		.fill(JSON.stringify(refusal.config, null, 2))
	await expect(dialog.getByText('Not valid JSON')).toHaveCount(0)
	await dialog.getByRole('button', { name: 'Done' }).dispatchEvent('click')
	await expect(dialog).toBeHidden()

	const saved = page.waitForResponse(
		(response) =>
			response.request().method() === 'PUT'
			&& new RegExp(`/apps/openregister/api(/v1)?/flows/${id}$`).test(
				new URL(response.url()).pathname,
			),
		{ timeout: 15_000 },
	)
	await page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Save', exact: true })
		.click()
	expect((await saved).status(), 'the draft itself was not saved').toBeLessThan(
		300,
	)
	await expect
		.poll(
			async () => {
				const flow = await (await admin.get(`${API}/flows/${id}`)).json()
				return (
					(flow.nodes ?? []).find(
						(node: { id: string }) => node.id === 'write',
					)?.config ?? null
				)
			},
			{
				timeout: 15_000,
				message: 'the edited configuration never reached the draft',
			},
		)
		.toEqual(refusal.config)

	// Check names the fault on the canvas.
	await page.getByRole('button', { name: 'Check' }).click()
	const finding = page
		.locator('.cn-flow-canvas-messages__text', { hasText: refusal.names })
		.first()
	await expect(
		finding,
		`Check did not name the fault of ${refusal.scenario}`,
	).toBeVisible({ timeout: 15_000 })
	await expect(finding).toContainText('openregister.object-write')

	// Publishing it is refused, naming the same fault.
	await page
		.locator('.app-sidebar-header')
		.getByRole('button', { name: 'Actions' })
		.click()
	await page.getByRole('menuitem', { name: 'Publish' }).click()
	const confirm = page.getByTestId('flow-publish-dialog')
	await expect(confirm).toBeVisible()
	const publish = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& /\/flows\/[^/]+\/publish$/.test(new URL(response.url()).pathname),
		{ timeout: 15_000 },
	)
	await confirm.getByTestId('flow-publish-confirm').click()
	const refused = await publish
	expect(refused.status(), `publishing ${refusal.scenario} was not refused`).toBe(
		409,
	)
	expect(
		String((await refused.json()).detail ?? ''),
		'the refusal does not name the fault',
	).toMatch(refusal.names)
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
	const published = (versions.results ?? []).filter(
		(row: { status: string }) => row.status === 'published',
	)
	expect(published, 'a refused flow was published anyway').toEqual([])

	return {
		status: refused.status(),
		detail: String((await refused.json()).detail ?? ''),
		lifecycle: String(head.lifecycleStatus),
		published,
	}
}

test.describe('flow-object-write-node: the write step in the editor', () => {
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
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: AUTHOR, password: AUTHOR_PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`).catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${AUTHOR}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	// @e2e flow-object-write-node::the-node-appears-in-the-palette
	test('the step picker offers "Write an object" with its description and icon', async ({
		page,
	}) => {
		const offered = await expectWriteStepOffered(page)
		expect(offered.icon, 'the object-write step has no icon').toMatch(
			/\.svg$|^icon-|^data:image/,
		)
		expect(offered.onCanvas, 'picking the step did not place it').toBe(1)
	})

	// @e2e flow-object-write-node::the-node-is-offered-in-the-user-scope
	test('an ordinary user is offered "Write an object" too', async ({
		browser,
	}) => {
		const page = await signedInAsAuthor(browser)
		const me = await page.evaluate(() =>
			(
				window as unknown as { OC?: { isUserAdmin?: () => boolean } }
			).OC?.isUserAdmin?.(),
		)
		expect(me, 'the author must not be an administrator').toBe(false)
		const offered = await expectWriteStepOffered(page)
		expect(offered.onCanvas, 'picking the step did not place it').toBe(1)
		await page.context().close()
	})

	// @e2e flow-object-write-node::a-step-with-no-schema-is-refused
	test('a step with no schema is named by Check and cannot be published', async ({
		page,
	}) => {
		const outcome = await expectRefused(page, REFUSALS[0])
		expect(outcome.status).toBe(409)
		expect(outcome.detail).toMatch(REFUSALS[0].names)
		expect(outcome.lifecycle).toBe('draft')
		expect(outcome.published).toEqual([])
	})

	// @e2e flow-object-write-node::an-upsert-with-no-match-key-is-refused
	test('an upsert with no match is named by Check and cannot be published', async ({
		page,
	}) => {
		const outcome = await expectRefused(page, REFUSALS[1])
		expect(outcome.status).toBe(409)
		expect(outcome.detail).toMatch(REFUSALS[1].names)
		expect(outcome.lifecycle).toBe('draft')
		expect(outcome.published).toEqual([])
	})

	// @e2e flow-object-write-node::an-unknown-operation-is-refused
	test('an unknown operation is named by Check and cannot be published', async ({
		page,
	}) => {
		const outcome = await expectRefused(page, REFUSALS[2])
		expect(outcome.status).toBe(409)
		expect(outcome.detail).toMatch(REFUSALS[2].names)
		expect(outcome.lifecycle).toBe('draft')
		expect(outcome.published).toEqual([])
	})

	// @e2e flow-object-write-node::a-delete-with-no-match-block-cannot-be-saved
	test('a delete with no match is named by Check and cannot be published', async ({
		page,
	}) => {
		const outcome = await expectRefused(page, REFUSALS[3])
		expect(outcome.status).toBe(409)
		expect(outcome.detail).toMatch(REFUSALS[3].names)
		expect(outcome.lifecycle).toBe('draft')
		expect(outcome.published).toEqual([])
	})

	// @e2e flow-object-write-node::delete-without-the-acknowledgement-is-refused-at-save-time
	test('a delete without confirmDelete is named by Check and cannot be published', async ({
		page,
	}) => {
		const outcome = await expectRefused(page, REFUSALS[4])
		expect(outcome.status).toBe(409)
		expect(outcome.detail).toMatch(REFUSALS[4].names)
		expect(outcome.lifecycle).toBe('draft')
		expect(outcome.published).toEqual([])
	})

	// @e2e flow-object-write-node::a-non-boolean-acknowledgement-does-not-count
	test('a delete acknowledged with the text "true" is named by Check and cannot be published', async ({
		page,
	}) => {
		const outcome = await expectRefused(page, REFUSALS[5])
		expect(outcome.status).toBe(409)
		expect(outcome.detail).toMatch(REFUSALS[5].names)
		expect(outcome.lifecycle).toBe('draft')
		expect(outcome.published).toEqual([])
	})
})
