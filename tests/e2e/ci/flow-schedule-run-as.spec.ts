import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO A SCHEDULED FLOW RUNS AS, DECIDED AT SAVE — and a switched-off flow that
 * does not run.
 *
 * @e2e flow-engine::a-disabled-flows-schedule-trigger-may-wait-for-its-runas
 * @e2e flow-engine::a-schedule-trigger-without-runas-is-refused-at-save
 * @e2e flow-engine::a-schedule-trigger-naming-a-non-existent-user-is-refused-at-save
 * @e2e flow-engine::a-trigger-naming-an-ungranted-user-is-refused-at-save
 * @e2e flow-engine::a-trigger-naming-the-author-is-unaffected
 * @e2e flow-engine::a-disabled-flow-does-not-run
 *
 * An administrator draws a flow on the canvas that starts "On a schedule" and
 * fills in only the cron. Saved switched off it is stored (a published app's
 * schedule flow cannot know a user of this instance). Switched on, the editor's
 * save is refused for as long as "Run as user" is empty, names nobody, or names
 * someone the author holds no grant for, and the refusal is shown on the
 * canvas naming what is wrong while the stored flow stays switched off. Naming
 * the author themself saves.
 *
 * A new flow switched on before its first save is refused the same way and is
 * never stored at all.
 *
 * The last test: two published flows on `object.created` of one schema, one
 * switched off. A new record gives the switched-on flow a run (so the event did
 * fire) and the switched-off flow none, which its Runs tab says on screen.
 *
 * WHAT THIS PROVES THAT THE UNIT SUITES CANNOT. TriggerScheduleNodeTest and
 * FlowTriggerValidatorTest refuse the config; whether the editor sends the
 * enabled flag with the trigger, keeps the draft on a refusal and shows the
 * node's own sentence to the author is only visible here.
 *
 * HERMETIC. It creates its own user, register, schema and flows and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const OCS_USERS = '/ocs/v1.php/cloud/users'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const COLLEAGUE = `collega${RUN}`
const NOBODY = `niemand${RUN}`
const CRON = '0 7 * * 1-5'

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial', timeout: 120_000 })

let admin: APIRequestContext
const flows: string[] = []

/**
 * Keep the first-use support dialog from covering the canvas.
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
 * Click a Nextcloud themed control by dispatching the event (see flow-controls.spec.ts).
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
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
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
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await node.click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const dialog = page.getByRole('dialog', { name: title })
	await expect(dialog).toBeVisible()

	return dialog
}

/**
 * Open the editor on a new flow, with its default manual trigger removed.
 *
 * @param page The page.
 */
async function newFlow(page: Page): Promise<void> {
	await quietDialogs(page)
	await page.goto('/index.php/apps/openregister/flows', {
		waitUntil: 'domcontentloaded',
	})
	const cta = page.getByTestId('cn-cta-primary').filter({ hasText: 'New flow' })
	await expect(cta).toBeVisible({ timeout: 30_000 })
	await cta.click()
	await expect(saveButton(page), 'the editor never initialised').toBeEnabled({
		timeout: 30_000,
	})

	const manual = page.locator('.cn-flow-node', { hasText: 'When someone ru' })
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await manual.click()
	await page.getByRole('menuitem', { name: 'Delete' }).click()
	await expect(manual).toHaveCount(0)
}

/**
 * Draw "On a schedule" -> End, the schedule carrying only a cron.
 *
 * @param page The page.
 */
async function drawScheduleFlow(page: Page): Promise<Locator> {
	const trigger = await addStep(page, 'On a schedule')
	const form = await editNode(page, trigger, 'On a schedule')
	// The preset select stands on "Custom…" for an empty cron; the expression goes in its own field.
	await form.getByRole('textbox', { name: 'Cron expression' }).fill(CRON)
	await press(form.getByRole('button', { name: 'Done' }))
	await expect(form).toBeHidden()

	const end = await addStep(page, 'End')
	await trigger.press('c')
	await end.press('c')
	await expect(
		page.locator('.vue-flow__edge'),
		'the connection did not reach the canvas',
	).toHaveCount(1)

	return trigger
}

/**
 * The editor's Save button.
 *
 * @param page The page.
 */
function saveButton(page: Page): Locator {
	return page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Save', exact: true })
}

/**
 * Flip the flow's on/off switch in the sidebar menu.
 *
 * @param page The page.
 * @param to The label the menu item carries: where the switch will go.
 */
async function toggleEnabled(page: Page, to: 'Enable' | 'Disable'): Promise<void> {
	await press(page.locator('.app-sidebar-header__menu button').first())
	await press(page.getByRole('menuitem', { name: to, exact: true }).first())
}

/**
 * Pick "Run as user" in the trigger's user picker.
 *
 * Used for the author only: the picker always offers the signed-in user first
 * ("admin (you)"), while other accounts come from the core autocomplete lookup,
 * whose availability depends on the server's URL rewriting. A colleague is
 * therefore named through the JSON pane, which reaches the same save.
 *
 * @param page The page.
 * @param trigger The trigger node.
 * @param uid The user id to pick.
 */
async function pickRunAs(page: Page, trigger: Locator, uid: string): Promise<void> {
	const form = await editNode(page, trigger, 'On a schedule')
	const select = form.getByRole('combobox', { name: 'Run as user' })
	await select.click()
	const option = page.locator('.vs__dropdown-option', { hasText: uid }).first()
	await expect(option, `the picker does not offer ${uid}`).toBeVisible({
		timeout: 15_000,
	})
	await option.click()
	await expect(
		form.locator('.vs__selected', { hasText: uid }).first(),
	).toBeVisible()
	await press(form.getByRole('button', { name: 'Done' }))
	await expect(form).toBeHidden()
}

/**
 * Write the trigger's config in its JSON pane: the way to name an account the
 * picker cannot offer, because it does not exist or the lookup is unavailable.
 *
 * @param page The page.
 * @param trigger The trigger node.
 * @param config The whole config.
 */
async function writeConfigJson(
	page: Page,
	trigger: Locator,
	config: Record<string, unknown>,
): Promise<void> {
	const form = await editNode(page, trigger, 'On a schedule')
	await form.getByText('Advanced: edit as JSON').click()
	const json = form.getByRole('textbox', { name: 'Configuration (JSON)' })
	await expect(json).toBeVisible()
	await json.fill(JSON.stringify(config, null, 2))
	await expect(form.getByText('Not valid JSON')).toHaveCount(0)
	await press(form.getByRole('button', { name: 'Done' }))
	await expect(form).toBeHidden()
}

/**
 * Press Save and return the flow write the editor sent.
 *
 * @param page The page.
 */
async function saveAndCatch(
	page: Page,
): Promise<{ status: number; body: Record<string, unknown>; method: string }> {
	const written = page.waitForResponse(
		(response) =>
			['POST', 'PUT', 'PATCH'].includes(response.request().method())
			&& /\/apps\/openregister\/api\/(v1\/)?flows(\/[0-9a-f-]+)?$/.test(
				new URL(response.url()).pathname,
			),
		{ timeout: 15_000 },
	)
	await press(saveButton(page))
	const response = await written

	return {
		status: response.status(),
		body: await response.json().catch(() => ({})),
		method: response.request().method(),
	}
}

/**
 * The stored flow, read back over the API.
 *
 * @param uuid The flow.
 */
async function stored(
	uuid: string,
): Promise<{ enabled: boolean; runAs: unknown; declaredBy: unknown }> {
	const flow = await (await admin.get(`${API}/flows/${uuid}`)).json()
	const trigger = (flow.nodes ?? []).find(
		(node: Record<string, unknown>) =>
			node.type === 'openregister.trigger-schedule',
	)
	expect(trigger, 'the stored flow has no schedule trigger').toBeTruthy()

	return {
		enabled: flow.enabled,
		runAs: trigger.config?.runAs,
		declaredBy: trigger.config?.runAsDeclaredBy,
	}
}

/**
 * Expect the save to be refused, with the node's sentence on the canvas.
 *
 * @param page The page.
 * @param names What the refusal must name.
 */
async function expectRefused(page: Page, names: RegExp[]): Promise<void> {
	const write = await saveAndCatch(page)
	expect(
		write.status,
		`the save was not refused: ${JSON.stringify(write.body).slice(0, 300)}`,
	).toBe(400)
	const detail = String(write.body.detail ?? write.body.error ?? '')
	for (const name of names) {
		expect(detail, 'the refusal does not name the fault').toMatch(name)
	}
	const shown = page
		.locator('.cn-flow-canvas-messages__text')
		.filter({ hasText: names[0] })
		.first()
	await expect(shown, 'the refusal is not shown on the canvas').toBeVisible({
		timeout: 10_000,
	})
	for (const name of names) {
		await expect(shown).toContainText(name)
	}
}

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
	const made = await admin.post(OCS_USERS, {
		form: { userid: COLLEAGUE, password: `Collega-${RUN}-e2e!` },
	})
	// OCS answers 200 with its own status code; 100 is the one that means created.
	expect((await made.json())?.ocs?.meta?.statuscode, await made.text()).toBe(100)
})

test.afterAll(async () => {
	for (const uuid of flows) {
		await admin.delete(`${API}/flows/${uuid}`)
	}
	await admin.delete(`${OCS_USERS}/${COLLEAGUE}`)
	await admin.dispose()
})

test.describe('a schedule trigger names who it runs as', () => {
	let flowUuid = ''
	let trigger: Locator
	let page: Page

	test.beforeAll(async ({ browser }) => {
		page = await browser.newPage({
			storageState: STORAGE_STATE,
			viewport: { width: 1600, height: 1000 },
		})
	})

	test.afterAll(async () => {
		await page.close()
	})

	test('switched off, a schedule without "Run as user" is stored', async () => {
		await newFlow(page)
		trigger = await drawScheduleFlow(page)

		const write = await saveAndCatch(page)
		expect(
			write.status,
			`the switched-off flow was not stored: ${JSON.stringify(write.body).slice(0, 300)}`,
		).toBe(201)
		flowUuid = String(write.body.id ?? '')
		expect(flowUuid).toMatch(/^[0-9a-f-]{8,}$/)
		flows.push(flowUuid)

		const now = await stored(flowUuid)
		expect(now.enabled).toBe(false)
		expect(String(now.runAs ?? '')).toBe('')
		await expect(
			page
				.locator('.cn-flow-canvas-messages__text')
				.filter({ hasText: 'runAs' }),
		).toHaveCount(0)
	})

	test('switched on without "Run as user", the save is refused naming runAs', async () => {
		await toggleEnabled(page, 'Enable')
		await expectRefused(page, [/must carry a "runAs"/])
		expect(
			(await stored(flowUuid)).enabled,
			'a refused save switched the flow on anyway',
		).toBe(false)
	})

	test('"Run as user" naming nobody is refused naming that user', async () => {
		await writeConfigJson(page, trigger, { cron: CRON, runAs: NOBODY })
		await expectRefused(page, [
			new RegExp(`"${NOBODY}", which is not an existing user account`),
		])
		const now = await stored(flowUuid)
		expect(now.enabled).toBe(false)
		expect(String(now.runAs ?? '')).toBe('')
	})

	test('"Run as user" naming a colleague the author holds no grant for is refused naming both', async () => {
		await writeConfigJson(page, trigger, { cron: CRON, runAs: COLLEAGUE })
		await expectRefused(page, [
			new RegExp(`names "${COLLEAGUE}"`),
			new RegExp(`"${ADMIN}" holds no grant to act as "${COLLEAGUE}"`),
		])
		const now = await stored(flowUuid)
		expect(now.enabled).toBe(false)
		expect(String(now.runAs ?? '')).toBe('')
	})

	test('"Run as user" naming the author saves the flow switched on', async () => {
		await pickRunAs(page, trigger, ADMIN)
		const write = await saveAndCatch(page)
		expect(
			write.status,
			`naming the author was refused: ${JSON.stringify(write.body).slice(0, 300)}`,
		).toBeLessThan(300)
		const now = await stored(flowUuid)
		expect(now.enabled).toBe(true)
		expect(now.runAs).toBe(ADMIN)
		// Naming yourself is not delegation: no grant was consulted, so no stamp.
		expect(now.declaredBy ?? null).toBeNull()
		await expect(
			page
				.locator('.cn-flow-canvas-messages__text')
				.filter({ hasText: 'runAs' }),
		).toHaveCount(0)
	})
})

test('a new flow switched on without "Run as user" is refused and never stored', async ({
	page,
}) => {
	await newFlow(page)
	await drawScheduleFlow(page)
	await toggleEnabled(page, 'Enable')
	const before = await (await admin.get(`${API}/flows?limit=500`)).json()
	const countBefore = (before.results ?? before).length

	await expectRefused(page, [/must carry a "runAs"/])

	const after = await (await admin.get(`${API}/flows?limit=500`)).json()
	expect(
		(after.results ?? after).length,
		'the refused flow was stored anyway',
	).toBe(countBefore)
})

test.describe('a switched-off flow does not run', () => {
	let registerId = ''
	let schemaId = ''
	const flowOf: Record<'off' | 'on', string> = { off: '', on: '' }

	/**
	 * Create and publish a flow on object.created of this schema.
	 *
	 * @param enabled Whether it is switched on.
	 */
	async function publishedFlow(enabled: boolean): Promise<string> {
		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `e2e melding ${enabled ? 'aan' : 'uit'} ${RUN}`,
				enabled,
				executionMode: 'sync',
				nodes: [
					{
						id: 'created',
						type: 'openregister.trigger-object',
						config: {
							event: 'object.created',
							register: registerId,
							schema: schemaId,
						},
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [{ id: 'a', from: 'created', to: 'end' }],
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const uuid = String((await created.json()).id)
		flows.push(uuid)
		const published = await admin.post(`${API}/flows/${uuid}/publish`, {
			data: {},
		})
		expect(published.status(), await published.text()).toBe(200)

		return uuid
	}

	/**
	 * The flow's runs, over the API.
	 *
	 * @param uuid The flow.
	 */
	async function runsOf(uuid: string): Promise<number> {
		const runs = await (
			await admin.get(`${API}/flow-runs?flowId=${uuid}&limit=25`)
		).json()

		return (runs.results ?? []).length
	}

	test.beforeAll(async () => {
		const reg = await admin.post(`${API}/registers`, {
			data: { title: `e2e uit register ${RUN}`, description: 'e2e' },
		})
		expect(reg.ok(), await reg.text()).toBeTruthy()
		registerId = String((await reg.json()).id)
		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e uit melding ${RUN}`,
				description: 'e2e',
				properties: { onderwerp: { type: 'string', maxLength: 255 } },
			},
		})
		expect(sch.ok(), await sch.text()).toBeTruthy()
		schemaId = String((await sch.json()).id)
		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: { title: `e2e uit register ${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(linked.ok(), await linked.text()).toBeTruthy()

		flowOf.off = await publishedFlow(false)
		flowOf.on = await publishedFlow(true)
	})

	test.afterAll(async () => {
		for (const uuid of [flowOf.off, flowOf.on]) {
			const index = flows.indexOf(uuid)
			if (uuid !== '' && index !== -1) {
				await admin.delete(`${API}/flows/${uuid}`)
				flows.splice(index, 1)
			}
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
	})

	test('a new record runs the switched-on flow and not the switched-off one', async ({
		page,
	}) => {
		await quietDialogs(page)

		// GIVEN: the flow page says it is switched off (its menu offers to switch it on).
		await page.goto(`/index.php/apps/openregister/flows/${flowOf.off}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(
			page.locator('[data-testid="flow-lifecycle"]').first(),
		).toHaveText('Published', { timeout: 30_000 })
		await press(page.locator('.app-sidebar-header__menu button').first())
		await expect(
			page.getByRole('menuitem', { name: 'Enable', exact: true }).first(),
		).toBeVisible()
		await page.keyboard.press('Escape')

		// WHEN a user creates a record of that schema.
		const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { onderwerp: `Melding ${RUN}` },
		})
		expect(record.ok(), await record.text()).toBeTruthy()

		// The event fired: the switched-on flow ran on it.
		await expect
			.poll(() => runsOf(flowOf.on), {
				message: 'the switched-on flow never ran, so the event did not fire',
				timeout: 30_000,
			})
			.toBe(1)

		// THEN no run is queued for the switched-off flow, and its Runs tab says so.
		expect(await runsOf(flowOf.off)).toBe(0)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(
			page.locator('[data-testid="flow-lifecycle"]').first(),
		).toHaveText('Published', { timeout: 30_000 })
		await expect(page.getByText('This flow has never run.')).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.locator('[data-testid="flow-run-link"]')).toHaveCount(0)

		// The switched-on flow's Runs tab lists its one run: the same view can show a run.
		await page.goto(`/index.php/apps/openregister/flows/${flowOf.on}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.locator('[data-testid="flow-run-link"]')).toHaveCount(1, {
			timeout: 30_000,
		})
	})
})
