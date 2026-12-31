/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * BOTH NEW TRIGGERS ARE IN THE PALETTE AND SAVE (flow-calendar-and-webhook-triggers 3.1).
 *
 * An administrator adds "When another system calls" to a new flow, saves it,
 * and sees the webhook's address and key once, in the trigger's own panel
 * (OrFlowTriggerWebhook board). A second flow gets "At a date on a record" with its
 * register, schema, date property, offset and run-as user, and saves with
 * that configuration stored.
 *
 * Hermetic: it deletes the flows it creates.
 *
 * @e2e flow-engine::an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
 * @e2e flow-engine::the-secret-is-shown-once-and-can-be-rotated
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { createHmac } from 'crypto'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const REGISTER = `contracten-${RUN}`
const SCHEMA = `contract-${RUN}`

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial' })

/**
 * Click a Nextcloud themed control: dispatching the event avoids the overlay
 * that intercepts a pointer click on these (see flow-controls.spec.ts).
 *
 * @param locator The control.
 */
async function press(locator: Locator): Promise<void> {
	await expect(locator).toBeVisible()
	await expect(locator).toBeEnabled()
	await locator.dispatchEvent('click')
}

/**
 * Add one step from the picker, by its exact name, and return its node.
 *
 * @param page The page.
 * @param name The step's display name.
 */
async function addStep(page: Page, name: string): Promise<Locator> {
	await press(page.locator('[data-testid="flow-add-step"]'))
	const picker = page.locator('[data-testid="flow-step-picker"]')
	await expect(picker).toBeVisible()
	await press(
		picker
			.locator('[data-testid="flow-step-picker-item"]')
			.filter({
				has: page.locator('.cn-step-picker__name', {
					hasText: new RegExp(`^${name}$`),
				}),
			})
			.first(),
	)
	await expect(picker).toBeHidden()
	// A new step lands beside the last one, often outside the canvas at the
	// editor's starting zoom; fit the flow so every node can be clicked.
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	// Anchored: a loose `hasText: 'End'` also matches "Send an email".
	const node = page
		.locator('.cn-flow-node', {
			hasText: new RegExp(`^\\s*${name.slice(0, 18)}`),
		})
		.first()
	await expect(node, `the ${name} step did not reach the canvas`).toBeVisible()

	return node
}

/**
 * Open a node's config dialog through its own menu.
 *
 * @param page The page.
 * @param node The node.
 * @param title The dialog's title, the step's name.
 */
async function editNode(page: Page, node: Locator, title: string): Promise<Locator> {
	await node.click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog', { name: title })
	await expect(dialog).toBeVisible()

	return dialog
}

/**
 * Fill a text field of a config dialog by its label.
 *
 * @param dialog The dialog.
 * @param label The field's label.
 * @param value The value.
 */
async function fill(dialog: Locator, label: string, value: string): Promise<void> {
	const field = dialog
		.getByRole('textbox', { name: label })
		.or(dialog.getByRole('combobox', { name: label }))
		.first()
	await field.fill(value)
	if ((await field.getAttribute('role')) === 'combobox') {
		await field.press('Enter')
	}
}

/**
 * Open a new flow with the support dialog kept away, and return its Save button.
 *
 * @param page The page.
 */
async function newFlow(page: Page): Promise<Locator> {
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
	await page.goto('/index.php/apps/openregister/flows', {
		waitUntil: 'domcontentloaded',
	})
	const create = page.getByTestId('cn-cta-primary').filter({ hasText: 'New flow' })
	await expect(create).toBeVisible({ timeout: 30_000 })
	await create.click()
	const save = page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Save', exact: true })
	await expect(save, 'the editor never initialised').toBeEnabled({
		timeout: 30_000,
	})

	return save
}

/**
 * Replace the new flow's manual trigger by `trigger`, end it, connect, save,
 * and return the save answer.
 *
 * @param page The page.
 * @param trigger The trigger node.
 * @param save The Save button.
 */
async function saveWith(
	page: Page,
	trigger: Locator,
	save: Locator,
): Promise<Record<string, unknown>> {
	const end = await addStep(page, 'End')
	const manual = page.locator('.cn-flow-node', { hasText: 'When someone ru' })
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await manual.click()
	await page.getByRole('menuitem', { name: 'Delete' }).click()
	await expect(manual).toHaveCount(0)
	await trigger.press('c')
	await end.press('c')
	await expect(page.locator('.vue-flow__edge')).toHaveCount(1)

	const created = page.waitForResponse(
		(response) =>
			['POST', 'PUT'].includes(response.request().method())
			&& /\/apps\/openregister\/api\/(v1\/)?flows(\/[^/]+)?$/.test(
				new URL(response.url()).pathname,
			),
		{ timeout: 15_000 },
	)
	await press(save)
	const answer = await created
	expect(
		[200, 201],
		`the flow was not saved: ${(await answer.text()).slice(0, 300)}`,
	).toContain(answer.status())

	return await answer.json()
}

test.describe('the calendar and webhook triggers in the palette', () => {
	test.setTimeout(120_000)
	let admin: APIRequestContext
	const flows: string[] = []
	let registerId = ''
	let schemaId = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			},
		})
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Contract ${RUN}`,
				slug: SCHEMA,
				properties: {
					title: { type: 'string' },
					einddatum: { type: 'string', format: 'date' },
				},
			},
		})
		expect(schema.ok(), 'the schema is created').toBeTruthy()
		schemaId = String((await schema.json()).id)
		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Contracten ${RUN}`,
				slug: REGISTER,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), 'the register is created').toBeTruthy()
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`)
		}
		await admin.delete(`${API}/registers/${registerId}`)
		await admin.delete(`${API}/schemas/${schemaId}`)
		await admin.dispose()
	})

	test('a webhook trigger saves and shows its address and key once', async ({
		page,
	}) => {
		const save = await newFlow(page)
		const trigger = await addStep(page, 'When another system calls')
		const form = await editNode(page, trigger, 'When another system calls')
		await fill(form, 'Run as user', ADMIN)
		await press(form.getByRole('button', { name: 'Done' }))
		await expect(form).toBeHidden()

		const answer = await saveWith(page, trigger, save)
		flows.push(String(answer.id ?? ''))
		const issued = Object.values(
			(answer.webhookSecrets ?? {}) as Record<
				string,
				{ address: string; secret: string }
			>,
		)
		expect(issued, 'the save answer carries the new key').toHaveLength(1)

		// The save left the step selected; Escape lets a fresh click open its menu again.
		await page.keyboard.press('Escape')
		const panel = await editNode(page, trigger, 'When another system calls')
		const key = panel.getByTestId('flow-node-webhook-secret')
		await expect(key).toContainText(issued[0].secret)
		await expect(key).toContainText(issued[0].address)
		await press(panel.getByRole('button', { name: 'Done' }))

		const stored = await (await admin.get(`${API}/flows/${answer.id}`)).json()
		expect(
			JSON.stringify(stored),
			'no later read carries the key',
		).not.toContain(issued[0].secret)

		// Published and switched on, a call signed with the key is accepted.
		const flowUuid = String(stored.uuid ?? answer.uuid ?? answer.id)
		const publish = async () => {
			// The editor saves a flow switched off; switch it on as its owner would.
			const current = await (
				await admin.get(`${API}/flows/${flowUuid}`)
			).json()
			const enabled = await admin.put(`${API}/flows/${flowUuid}`, {
				data: { ...current, enabled: true },
			})
			expect(enabled.status(), await enabled.text()).toBeLessThan(300)
			// A draft is published; a flow already published answers not-a-draft.
			const published = await admin.post(`${API}/flows/${flowUuid}/publish`)
			const text = await published.text()
			expect(
				published.status() < 300 || text.includes('not-a-draft'),
				text,
			).toBeTruthy()
		}
		await publish()
		const BODY = JSON.stringify({ ping: RUN })
		const anonymous = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
		})
		const call = (secret: string) =>
			anonymous.post(issued[0].address, {
				headers: {
					'Content-Type': 'application/json',
					'X-OpenRegister-Signature':
						'sha256='
						+ createHmac('sha256', secret).update(BODY).digest('hex'),
				},
				data: BODY,
			})
		const before = await call(issued[0].secret)
		expect(
			before.status(),
			`the signed call was refused: ${(await before.text()).slice(0, 200)}`,
		).toBeLessThan(300)

		// The author rotates the key from the trigger's panel and saves.
		await page.keyboard.press('Escape')
		const again = await editNode(page, trigger, 'When another system calls')
		const rotate = again.getByRole('switch', {
			name: 'Rotate the signing secret on save',
		})
		await rotate.dispatchEvent('click')
		await expect(rotate).toBeChecked()
		await press(again.getByRole('button', { name: 'Done' }))
		await expect(again).toBeHidden()
		const resaved = page.waitForResponse(
			(response) =>
				['POST', 'PUT'].includes(response.request().method())
				&& /\/apps\/openregister\/api\/(v1\/)?flows(\/[^/]+)?$/.test(
					new URL(response.url()).pathname,
				),
			{ timeout: 15_000 },
		)
		await press(save)
		const rotatedAnswer = await (await resaved).json()
		const rotated = Object.values(
			(rotatedAnswer.webhookSecrets ?? {}) as Record<
				string,
				{ address: string; secret: string }
			>,
		)
		expect(rotated, 'the save answer carries the rotated key').toHaveLength(1)
		expect(rotated[0].secret).not.toBe(issued[0].secret)
		await page.keyboard.press('Escape')
		const shown = await editNode(page, trigger, 'When another system calls')
		await expect(shown.getByTestId('flow-node-webhook-secret')).toContainText(
			rotated[0].secret,
		)
		await press(shown.getByRole('button', { name: 'Done' }))

		// A call signed with the old key is refused; the new key is accepted.
		await publish()
		const old = await call(issued[0].secret)
		expect(
			old.status(),
			'a call signed with the rotated-out key was accepted',
		).toBeGreaterThanOrEqual(400)
		const fresh = await call(rotated[0].secret)
		expect(
			fresh.status(),
			`the new key was refused: ${(await fresh.text()).slice(0, 200)}`,
		).toBeLessThan(300)
		await anonymous.dispose()
	})

	test('a calendar trigger saves with its date and offset', async ({ page }) => {
		const save = await newFlow(page)
		const trigger = await addStep(page, 'At a date on a record')
		const form = await editNode(page, trigger, 'At a date on a record')
		await fill(form, 'Register', REGISTER)
		await fill(form, 'Schema', SCHEMA)
		await fill(form, 'Date property', 'einddatum')
		await fill(form, 'Offset', '-P30D')
		await fill(form, 'Run as user', ADMIN)
		await press(form.getByRole('button', { name: 'Done' }))
		await expect(form).toBeHidden()

		const answer = await saveWith(page, trigger, save)
		flows.push(String(answer.id ?? ''))
		const stored = await (await admin.get(`${API}/flows/${answer.id}`)).json()
		const node = (stored.nodes ?? []).find(
			(n: Record<string, unknown>) =>
				n.type === 'openregister.trigger-calendar',
		)
		expect(node, 'the saved flow has the calendar trigger').toBeTruthy()
		expect(node.config).toMatchObject({
			register: REGISTER,
			schema: SCHEMA,
			dateProperty: 'einddatum',
			offset: '-P30D',
			runAs: ADMIN,
		})
	})
})
