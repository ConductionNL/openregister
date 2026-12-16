import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE THREE SEED FLOWS OF THE OBJECT-WRITE STEP, DRAWN ON THE CANVAS.
 *
 * Change `or-flow-object-write-node`, task 4.1: each flow from design.md's
 * "Seed Data" is built on the flow page (trigger, "Write an object", End),
 * switched to run immediately, enabled and published there, and then fed:
 *
 * 1. a composite-match `upsert` into a cache schema. A source record being
 *    created writes one cache entry; the same record being changed updates
 *    THAT entry, it does not add a second one;
 * 2. the guarded `delete` eviction (`confirmDelete: true`, `onNoMatch: skip`).
 *    A retirement item naming a cached source id soft-deletes its entry; a
 *    second retirement of the same id finds nothing and the run still
 *    completes, which is what makes the eviction safe to re-run;
 * 3. the `update` recording a triage verdict on a finding. The verdict lands
 *    and the finding's title, which the mapping never names, survives
 *    (PATCH, not PUT).
 *
 * The step's `fields` and `match` are structured values, so they are typed in
 * the step dialog's "Advanced: edit as JSON" pane, the way an author does it.
 * In the triage flow the verdict comes from a verdict record rather than an
 * agent step (no agent app runs in CI); what the write step does with it is
 * the same.
 *
 * Each flow runs `sync`, so the write is done before the triggering call
 * returns and the spec needs no background worker.
 *
 * HERMETIC. It creates its own register, schemas and flows and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'

/** A short unique suffix so a re-run against the same instance never collides. */
const RUN = Math.random().toString(36).slice(2, 10)
const REGISTER = `e2e write register ${RUN}`

test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial', timeout: 180_000 })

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
 * @param nth Which node of that name, when the flow has several.
 */
async function addStep(page: Page, name: string, nth = 0): Promise<Locator> {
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
		.nth(nth)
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
 * Pick one option of a select in a config dialog.
 *
 * @param page The page.
 * @param dialog The dialog.
 * @param label The select's label.
 * @param option The option's text.
 */
async function choose(
	page: Page,
	dialog: Locator,
	label: string,
	option: string,
): Promise<void> {
	const select = dialog.getByRole('combobox', { name: label })
	await select.click()
	await select.fill(option)
	await expect(
		page.locator('.vs__dropdown-option', { hasText: option }).first(),
	).toBeVisible({ timeout: 15_000 })
	await select.press('Enter')
	await expect(
		dialog.locator('.vs__selected', { hasText: option }).first(),
		`${label} did not take ${option}`,
	).toBeVisible()
}

/** One object trigger of a flow: the event's label and the schema's title. */
interface TriggerSpec {
	event: string
	schema: string
}

/**
 * Draw a flow on the canvas, switch it to run immediately, enable and publish it.
 *
 * @param page The page.
 * @param triggers The object triggers that start it.
 * @param writeConfig The "Write an object" step's configuration.
 * @param admin An API context, to read the saved flow back.
 * @return The flow's uuid.
 */
async function drawFlow(
	page: Page,
	triggers: TriggerSpec[],
	writeConfig: Record<string, unknown>,
	admin: APIRequestContext,
): Promise<string> {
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

	// The flow is created by whichever save comes first (the settings
	// dialog's or the toolbar's), so the create is caught from the start.
	let flowUuid = ''
	let createError = ''
	page.on('response', async (response) => {
		if (
			response.request().method() === 'POST'
			&& /\/apps\/openregister\/api(\/v1)?\/flows$/.test(
				new URL(response.url()).pathname,
			)
		) {
			const text = await response.text().catch(() => '')
			if (response.status() === 201) {
				flowUuid = String(JSON.parse(text)?.id ?? '')
			} else {
				createError = `HTTP ${response.status()}: ${text.slice(0, 300)}`
			}
		}
	})

	await page.goto('/index.php/apps/openregister/flows', {
		waitUntil: 'domcontentloaded',
	})
	const newFlow = page
		.getByTestId('cn-cta-primary')
		.filter({ hasText: 'New flow' })
	await expect(newFlow).toBeVisible({ timeout: 30_000 })
	await newFlow.click()

	const toolbar = page.getByRole('toolbar', { name: 'Flow editor' })
	const save = toolbar.getByRole('button', { name: 'Save', exact: true })
	await expect(save, 'the editor never initialised').toBeEnabled({
		timeout: 30_000,
	})

	const triggerNodes: Locator[] = []
	for (const [index, trigger] of triggers.entries()) {
		const node = await addStep(page, 'When an object changes', index)
		const form = await editNode(page, node, 'When an object changes')
		await choose(page, form, 'Event', trigger.event)
		await choose(page, form, 'Register', REGISTER)
		await choose(page, form, 'Schema', trigger.schema)
		await press(form.getByRole('button', { name: 'Done' }))
		await expect(form).toBeHidden()
		triggerNodes.push(node)
	}

	// The write step: its whole configuration in the advanced JSON pane.
	const write = await addStep(page, 'Write an object')
	const writeForm = await editNode(page, write, 'Write an object')
	await writeForm.locator('summary', { hasText: 'Advanced: edit as JSON' }).click()
	await writeForm
		.getByRole('textbox', { name: 'Configuration (JSON)' })
		.fill(JSON.stringify(writeConfig, null, 2))
	await expect(writeForm.getByText('Not valid JSON')).toHaveCount(0)
	await press(writeForm.getByRole('button', { name: 'Done' }))
	await expect(writeForm).toBeHidden()

	const end = await addStep(page, 'End')

	// A new flow opens with a manual trigger; these start on object events.
	const manual = page.locator('.cn-flow-node', { hasText: 'When someone ru' })
	await page.getByRole('button', { name: 'Fit the whole flow in view' }).click()
	await manual.click()
	await page.getByRole('menuitem', { name: 'Delete' }).click()
	await expect(manual).toHaveCount(0)

	// Connect by keyboard: `c` on the source, `c` on the target.
	for (const node of triggerNodes) {
		await node.press('c')
		await write.press('c')
	}
	await write.press('c')
	await end.press('c')
	await expect(
		page.locator('.vue-flow__edge'),
		'the connections did not reach the canvas',
	).toHaveCount(triggerNodes.length + 1)

	// Run immediately instead of queueing, from the flow's own settings.
	const menu = page.locator('.app-sidebar-header__menu button').first()
	await press(menu)
	await press(
		page.getByRole('menuitem', { name: 'Edit flow', exact: true }).first(),
	)
	const settings = page.locator('[data-testid="flow-settings-modal"]')
	await expect(settings).toBeVisible()
	await settings
		.getByRole('textbox', { name: 'Name' })
		.fill(`e2e object write ${RUN}`)
	await settings.getByText('Run immediately instead of queueing').click()
	await expect(settings.locator('input[type="checkbox"]').first()).toBeChecked()
	await page.keyboard.press('Escape')
	await expect(settings).toBeHidden()

	await press(save)
	await expect
		.poll(() => flowUuid || createError, {
			message: 'the flow was never created',
			timeout: 15_000,
		})
		.not.toBe('')
	expect(createError, 'the flow was not created').toBe('')
	expect(flowUuid).toMatch(/^[0-9a-f-]{8,}$/)
	// Settle: the saved document must carry the sync mode before it is read back.
	await expect
		.poll(
			async () =>
				(await (await admin.get(`${API}/flows/${flowUuid}`)).json())
					.executionMode,
			{ timeout: 15_000 },
		)
		.toBe('sync')

	// Saved as drawn: the write step carries the configuration typed in, and the flow runs immediately.
	const stored = await (await admin.get(`${API}/flows/${flowUuid}`)).json()
	expect(stored.executionMode, 'the flow was not saved to run immediately').toBe(
		'sync',
	)
	const storedWrite = (stored.nodes ?? []).find(
		(node: Record<string, unknown>) => node.type === 'openregister.object-write',
	)
	expect(storedWrite, 'the saved flow has no object-write step').toBeTruthy()
	expect(storedWrite.config.operation).toBe(writeConfig.operation)
	expect(storedWrite.config.match).toEqual(writeConfig.match)

	await press(menu)
	await press(page.getByRole('menuitem', { name: 'Enable', exact: true }).first())
	const updated = page.waitForResponse(
		(response) =>
			['PUT', 'PATCH'].includes(response.request().method())
			&& new RegExp(`/apps/openregister/api(/v1)?/flows/${flowUuid}`).test(
				new URL(response.url()).pathname,
			),
		{ timeout: 15_000 },
	)
	await press(save)
	expect(
		(await updated).status(),
		'switching the flow on was not saved',
	).toBeLessThan(300)

	const publish = page.locator('[data-testid="flow-publish"]')
	if (await publish.isVisible().catch(() => false)) {
		await press(publish.locator('button').first())
	} else {
		await press(menu)
		await press(
			page.getByRole('menuitem', { name: 'Publish', exact: true }).first(),
		)
	}
	const publishDialog = page.locator('[data-testid="flow-publish-dialog"]')
	await expect(publishDialog).toBeVisible({ timeout: 10_000 })
	await press(publishDialog.locator('[data-testid="flow-publish-confirm"]'))
	await expect(page.locator('[data-testid="flow-lifecycle"]')).toHaveText(
		'Published',
		{ timeout: 15_000 },
	)
	const live = await (await admin.get(`${API}/flows/${flowUuid}`)).json()
	expect(live.enabled, 'the published flow is not switched on').toBe(true)

	return flowUuid
}

/** An object id from either the `@self` envelope or a flat body. */
function idOf(body: Record<string, any>): string {
	return String(body?.['@self']?.id ?? body?.id ?? body?.uuid ?? '')
}

test.describe('or-flow-object-write-node: the seed flows, drawn on the canvas', () => {
	let admin: APIRequestContext
	let registerId = ''
	const schemas: Record<string, string> = {}
	const flows: string[] = []

	/** The records of one schema, as returned by the list. */
	async function list(
		schema: string,
		query = '',
	): Promise<Array<Record<string, any>>> {
		const res = await admin.get(
			`${API}/objects/${registerId}/${schemas[schema]}?_limit=50${query}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		return (await res.json()).results ?? []
	}

	/** Create a record and return its id. */
	async function create(
		schema: string,
		data: Record<string, unknown>,
	): Promise<string> {
		const res = await admin.post(
			`${API}/objects/${registerId}/${schemas[schema]}`,
			{ data },
		)
		expect(
			res.ok(),
			`create in ${schema} failed: ${await res.text()}`,
		).toBeTruthy()
		return idOf(await res.json())
	}

	/** The newest run of a flow: its status and error. */
	async function lastRun(
		flowUuid: string,
	): Promise<{ status: string; outcome: string; error: string }> {
		const res = await admin.get(`${API}/flow-runs?flowId=${flowUuid}&limit=1`)
		expect(res.status()).toBe(200)
		const row = ((await res.json()).results ?? [])[0] ?? {}
		return {
			status: String(row.status ?? ''),
			outcome: String(row.outcome ?? ''),
			error: String(row.error ?? ''),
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

		const reg = await admin.post(`${API}/registers`, {
			data: { title: REGISTER, description: 'e2e' },
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const shapes: Record<string, Record<string, unknown>> = {
			source: { name: { type: 'string', maxLength: 255 } },
			cache: {
				sourceId: { type: 'string' },
				sourceSystem: { type: 'string' },
				title: { type: 'string' },
			},
			retirement: { retiredId: { type: 'string' } },
			finding: {
				title: { type: 'string' },
				triageVerdict: { type: 'string' },
				triageRationale: { type: 'string' },
			},
			verdict: {
				finding: { type: 'string' },
				verdict: { type: 'string' },
				rationale: { type: 'string' },
			},
		}
		for (const [key, properties] of Object.entries(shapes)) {
			const sch = await admin.post(`${API}/schemas`, {
				data: { title: `e2e ${key} ${RUN}`, description: 'e2e', properties },
			})
			expect(
				sch.ok(),
				`schema ${key} create failed: ${await sch.text()}`,
			).toBeTruthy()
			schemas[key] = String((await sch.json()).id)
		}

		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: { title: REGISTER, schemas: Object.values(schemas).map(Number) },
		})
		expect(
			linked.ok(),
			`linking the schemas failed: ${await linked.text()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const flow of flows) {
			await admin.delete(`${API}/flows/${flow}`)
		}
		for (const schema of Object.values(schemas)) {
			await admin.delete(`${API}/schemas/${schema}`)
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		await admin.dispose()
	})

	// @e2e flow-object-write-node::upsert-inserts-when-nothing-matches
	// @e2e flow-object-write-node::upsert-updates-when-a-match-exists
	test('a composite-match upsert keeps one cache entry per source record', async ({
		page,
	}) => {
		const flow = await drawFlow(
			page,
			[
				{ event: 'An object is created', schema: `e2e source ${RUN}` },
				{ event: 'An object is updated', schema: `e2e source ${RUN}` },
			],
			{
				register: registerId,
				schema: schemas.cache,
				operation: 'upsert',
				match: [
					{ property: 'sourceId', value: '{{id}}' },
					{ property: 'sourceSystem', value: 'example-source' },
				],
				fields: {
					sourceId: '{{id}}',
					sourceSystem: 'example-source',
					title: '{{name}}',
				},
			},
			admin,
		)
		flows.push(flow)

		const source = await create('source', { name: `Alpha ${RUN}` })
		let entries = await list('cache')
		expect(entries.map((entry) => [entry.sourceId, entry.title])).toEqual([
			[source, `Alpha ${RUN}`],
		])
		expect((await lastRun(flow)).outcome, (await lastRun(flow)).error).toBe(
			'completed',
		)

		const changed = await admin.put(
			`${API}/objects/${registerId}/${schemas.source}/${source}`,
			{ data: { name: `Alpha renamed ${RUN}` } },
		)
		expect(changed.ok(), await changed.text()).toBeTruthy()
		entries = await list('cache')
		expect(
			entries.map((entry) => [entry.sourceId, entry.title]),
			'the update added an entry instead of updating it',
		).toEqual([[source, `Alpha renamed ${RUN}`]])
	})

	test('a guarded delete evicts the entry, and a re-run finds nothing and still completes', async ({
		page,
	}) => {
		const flow = await drawFlow(
			page,
			[{ event: 'An object is created', schema: `e2e retirement ${RUN}` }],
			{
				register: registerId,
				schema: schemas.cache,
				operation: 'delete',
				confirmDelete: true,
				onNoMatch: 'skip',
				match: [
					{ property: 'sourceId', value: '{{retiredId}}' },
					{ property: 'sourceSystem', value: 'example-source' },
				],
			},
			admin,
		)
		flows.push(flow)

		const [entry] = await list('cache')
		expect(entry, 'the upsert test left no cache entry to evict').toBeTruthy()

		await create('retirement', { retiredId: entry.sourceId })
		expect(await list('cache'), 'the entry was not evicted').toEqual([])
		expect((await lastRun(flow)).outcome).toBe('completed')

		// Soft-deleted, not removed: the row is still there for those who may see deleted objects.
		const gone = await admin.get(
			`${API}/objects/${registerId}/${schemas.cache}/${idOf(entry)}`,
		)
		expect(
			gone.status(),
			'a read of the evicted entry should answer as deleted',
		).toBe(404)

		await create('retirement', { retiredId: entry.sourceId })
		const rerun = await lastRun(flow)
		expect(
			rerun.outcome,
			`the second eviction did not complete: ${rerun.error}`,
		).toBe('completed')
	})

	// @e2e flow-object-write-node::unmapped-fields-survive-an-update
	// @e2e flow-object-write-node::a-single-pair-match-still-works
	test('an update records a triage verdict and leaves the unnamed title alone', async ({
		page,
	}) => {
		const flow = await drawFlow(
			page,
			[{ event: 'An object is created', schema: `e2e verdict ${RUN}` }],
			{
				register: registerId,
				schema: schemas.finding,
				operation: 'update',
				match: [{ property: 'uuid', value: '{{finding}}' }],
				fields: {
					triageVerdict: '{{verdict}}',
					triageRationale: '{{rationale}}',
				},
			},
			admin,
		)
		flows.push(flow)

		const finding = await create('finding', { title: `Example finding ${RUN}` })
		await create('verdict', {
			finding,
			verdict: 'duplicate',
			rationale: 'Matches example-finding-0001.',
		})

		const res = await admin.get(
			`${API}/objects/${registerId}/${schemas.finding}/${finding}`,
		)
		expect(res.status()).toBe(200)
		const body = await res.json()
		expect(body.triageVerdict).toBe('duplicate')
		expect(body.triageRationale).toBe('Matches example-finding-0001.')
		expect(
			body.title,
			'the update nulled a property the mapping did not name',
		).toBe(`Example finding ${RUN}`)
		expect((await lastRun(flow)).outcome).toBe('completed')
	})
})
