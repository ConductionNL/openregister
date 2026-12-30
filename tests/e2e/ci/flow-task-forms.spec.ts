import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The form a task asks for, filled in on the task's own page.
 *
 * A task whose step declares fields of its subject shows those fields, in the
 * declared order, with the declaration's required flags. Completing it without
 * a required field is refused naming the field, the typed values stay, and the
 * task stays open in the inbox. A field the schema dropped later shows as a
 * disabled row saying why. A mandatory checklist item that is unchecked refuses
 * the completion naming the item. Editing the flow does not change the form of
 * a task that is already open. A form may mix subject fields and answers: the
 * subject field lands on the subject, the answer stays on the task. A form of
 * answers only needs no subject and no write right: a colleague answers it on
 * the task page and the flow routes on `answers.<field>`.
 *
 * @e2e flow-task-forms::a-step-with-no-form-still-completes
 * @e2e flow-task-forms::a-transition-required-field-renders-as-required
 * @e2e flow-task-forms::a-missing-required-field-is-named-and-the-task-stays-open
 * @e2e flow-task-forms::a-field-the-schema-dropped-later-is-visible-as-broken
 * @e2e flow-task-forms::an-unchecked-mandatory-item-refuses-the-completion
 * @e2e flow-task-forms::editing-the-flow-leaves-an-open-tasks-form-alone
 * @e2e flow-task-forms::a-new-task-gets-the-new-form
 * @e2e flow-task-forms::subject-fields-and-answers-in-one-form
 * @e2e flow-task-forms::an-answer-field-steers-the-flow-without-touching-the-subject
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema, objects,
 * tasks, flows and user over the OpenRegister and OCS APIs, and removes the
 * flows and the user afterwards.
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
const PERFORMER = `pieter${RUN}`
const PERFORMER_PASS = `Antwoord-${RUN}-e2e!`

let admin: APIRequestContext
let registerId = 0
let schemaId = 0
const flows: string[] = []

type FormField = { field: string; required?: boolean; answer?: boolean }

/**
 * A new subject object in the spec's register.
 *
 * @param title Its title.
 * @return The object's uuid.
 */
async function subject(title: string): Promise<string> {
	const made = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
		data: { title },
	})
	expect(made.status(), await made.text()).toBeLessThan(300)
	const body = await made.json()
	return String(body.id ?? body['@self']?.id)
}

/**
 * A run-less task for the admin, on a subject, carrying its own form.
 *
 * @param title The task title.
 * @param fields The declared fields; none for a task without a form.
 * @param extra Further task fields (checklist, requireChecklist).
 * @return The task uuid.
 */
async function task(
	title: string,
	fields: FormField[] | null,
	extra: {
		checklist?: Array<{ id: string; label: string }>
		requireChecklist?: boolean
	} = {},
): Promise<string> {
	const objectUuid = await subject(`Aanvraag ${title}`)
	const metadata =
		fields === null
			? {}
			: {
					form: {
						kind: 'fields',
						schema: schemaId,
						fields,
						requireChecklist: extra.requireChecklist === true,
					},
				}
	const made = await admin.post(`${API}/flow-tasks`, {
		data: {
			title,
			assignee: ADMIN,
			objectUuid,
			registerId,
			schemaId,
			metadata,
			...(extra.checklist ? { checklist: extra.checklist } : {}),
		},
	})
	expect(made.status(), await made.text()).toBeLessThan(300)
	return String((await made.json()).uuid)
}

/**
 * Open a task page and close the first-visit dialogs that sit over it.
 *
 * @param page The page.
 * @param uuid The task.
 * @param title The title the page must show.
 */
async function openTask(page: Page, uuid: string, title: string): Promise<void> {
	await page.goto(`${APP}/flow-tasks/${uuid}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByTestId('task-title')).toContainText(title, {
		timeout: 30_000,
	})
	for (const dialog of await page.getByRole('dialog').all()) {
		await dialog.getByRole('button', { name: 'Close' }).first().click()
	}
}

/**
 * The input of one declared field on the task page.
 *
 * @param page The page.
 * @param field The field name.
 * @return The input.
 */
function fieldInput(page: Page, field: string) {
	return page.locator(`#task-form-field-${field}`)
}

/**
 * The field names the form shows, top to bottom.
 *
 * @param page The page.
 * @return The names.
 */
async function shownFields(page: Page): Promise<string[]> {
	const ids = await page
		.getByTestId('task-form')
		.locator('input[id^="task-form-field-"], textarea[id^="task-form-field-"]')
		.evaluateAll((inputs) =>
			inputs.map((input) => input.id.replace('task-form-field-', '')),
		)
	return ids
}

/**
 * A browser page signed in as the spec's performer, not the admin.
 *
 * @param browser The browser.
 * @return The page.
 */
async function signedInAsPerformer(browser: Browser): Promise<Page> {
	// Its own credentials, stated outright: the suite's config sends the
	// admin's Authorization header from every context unless replaced here.
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${PERFORMER}:${PERFORMER_PASS}`).toString('base64')}`,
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
	expect(me).toBe(PERFORMER)
	return page
}

test.describe('a task form filled in on the task page', () => {
	test.describe.configure({ mode: 'serial', timeout: 120_000 })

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
		const register = await admin.post(`${API}/registers`, {
			data: { title: `Taakformulier ${RUN}`, slug: `taakformulier-${RUN}` },
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = Number((await register.json()).id)
		// Nothing is required by the schema itself: a required flag on the
		// form comes from the declaration alone.
		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Aanvraag ${RUN}`,
				slug: `aanvraag-${RUN}`,
				required: [],
				properties: {
					title: { type: 'string' },
					motivatie: { type: 'string' },
					bedrag: { type: 'string' },
					toelichting: { type: 'string' },
					kenmerk: { type: 'string' },
					returnToStep: { type: 'string' },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = Number((await schema.json()).id)
		const linked = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				title: `Taakformulier ${RUN}`,
				slug: `taakformulier-${RUN}`,
				schemas: [schemaId],
			},
		})
		expect(linked.status(), await linked.text()).toBeLessThan(300)
		const user = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: PERFORMER, password: PERFORMER_PASS },
		})
		expect(user.ok(), await user.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const id of flows) {
			await admin.delete(`${API}/flows/${id}`).catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${PERFORMER}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	test('a task with no form completes with an outcome and a comment alone', async ({
		page,
	}) => {
		const title = `Zonder formulier ${RUN}`
		const uuid = await task(title, null)
		await openTask(page, uuid, title)

		await expect(page.getByTestId('task-form')).toHaveCount(0)
		await page
			.getByRole('textbox', { name: 'Comment' })
			.fill('Gezien en akkoord.')
		await page.getByTestId('task-complete').click()

		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await expect(page.getByTestId('task-complete')).toHaveCount(0)
	})

	test('a task form marks a declared-required field as required, in the declared order', async ({
		page,
	}) => {
		const title = `Verplicht ${RUN}`
		// Declared neither alphabetically nor in the schema's order.
		const uuid = await task(title, [
			{ field: 'toelichting', required: false },
			{ field: 'motivatie', required: true },
			{ field: 'bedrag', required: false },
		])
		await openTask(page, uuid, title)

		await expect(page.getByTestId('task-form')).toBeVisible()
		expect(await shownFields(page)).toEqual([
			'toelichting',
			'motivatie',
			'bedrag',
		])
		await expect(fieldInput(page, 'motivatie')).toHaveAttribute('required', '')
		await expect(fieldInput(page, 'bedrag')).not.toHaveAttribute(
			'required',
			/.*/,
		)
		await expect(fieldInput(page, 'toelichting')).not.toHaveAttribute(
			'required',
			/.*/,
		)
	})

	test('a task form missing a required field refuses, keeps the typing and stays in the inbox', async ({
		page,
	}) => {
		const title = `Ontbreekt ${RUN}`
		const uuid = await task(title, [
			{ field: 'motivatie', required: true },
			{ field: 'bedrag', required: false },
		])
		await openTask(page, uuid, title)

		await fieldInput(page, 'bedrag').fill('250')
		await page.getByTestId('task-complete').click()

		// Refused, naming the field, beside the field itself.
		await expect(page.getByTestId('task-form-refusal')).toContainText(
			'motivatie',
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('task-state')).toHaveText('Available')
		await expect(fieldInput(page, 'bedrag')).toHaveValue('250')
		await expect(
			page.getByTestId('task-form').locator('[class*="error"]').first(),
		).toBeVisible()

		// Still the assignee's to answer: in the inbox, with no completion audited.
		await expect(
			page.getByTestId('task-audit').locator('tr[data-action="complete"]'),
		).toHaveCount(0)
		await page.goto(`${APP}/flow-tasks`, { waitUntil: 'domcontentloaded' })
		// Narrowed by the inbox's own search box: a busy inbox pages.
		const box = page.getByRole('textbox', { name: 'Search', exact: true })
		await expect(
			page.getByRole('button', { name: 'Search and columns' }).or(box).first(),
		).toBeVisible({ timeout: 30_000 })
		if (!(await box.isVisible())) {
			await page
				.getByTestId('cn-actions-bar-filter-button')
				.or(page.getByRole('button', { name: 'Search and columns' }))
				.first()
				.click()
		}
		await box.fill(title)
		await expect(page.getByText(title, { exact: true }).first()).toBeVisible({
			timeout: 30_000,
		})

		// Filling it in completes the task.
		await openTask(page, uuid, title)
		await fieldInput(page, 'motivatie').fill('Nodig voor de aanvraag')
		await page.getByTestId('task-complete').click()
		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
	})

	test('a task form whose schema drifted shows the missing field as broken', async ({
		page,
	}) => {
		const title = `Verschoven ${RUN}`
		const uuid = await task(title, [
			{ field: 'motivatie', required: false },
			{ field: 'kenmerk', required: true },
		])

		// The schema drops `kenmerk` after the task was made.
		const current = await (await admin.get(`${API}/schemas/${schemaId}`)).json()
		const properties = { ...current.properties }
		delete properties.kenmerk
		const changed = await admin.put(`${API}/schemas/${schemaId}`, {
			data: {
				title: current.title,
				slug: current.slug,
				required: [],
				properties,
				acknowledgeBreaking: true,
			},
		})
		expect(changed.status(), await changed.text()).toBeLessThan(300)

		await openTask(page, uuid, title)
		const broken = page.getByTestId('task-form-field-broken-row')
		await expect(broken).toHaveCount(1)
		await expect(broken.locator('input')).toBeDisabled()
		await expect(broken).toContainText(/kenmerk/)
		await expect(broken).toContainText(
			'Ask the person who set up this step to fix it.',
		)
		await expect(fieldInput(page, 'motivatie')).toBeEnabled()

		// Put the property back for the tests after this one.
		const restored = await admin.put(`${API}/schemas/${schemaId}`, {
			data: {
				title: current.title,
				slug: current.slug,
				required: [],
				properties: current.properties,
			},
		})
		expect(restored.status(), await restored.text()).toBeLessThan(300)
	})

	test('a task with an unchecked mandatory checklist item refuses completion', async ({
		page,
	}) => {
		const title = `Checklist ${RUN}`
		const uuid = await task(title, [{ field: 'motivatie', required: false }], {
			checklist: [{ id: 'identiteit', label: 'Identiteit gecontroleerd' }],
			requireChecklist: true,
		})
		await openTask(page, uuid, title)

		const item = () =>
			page
				.getByTestId('task-checklist')
				.getByRole('checkbox', { name: 'Identiteit gecontroleerd' })
		await expect(page.getByTestId('task-checklist')).toContainText(
			'Check every item before you complete the task.',
		)
		await page.getByTestId('task-complete').click()

		await expect(page.getByTestId('task-form-refusal')).toContainText(
			'identiteit',
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('task-state')).toHaveText('Available')

		// Checking the item is task state, then completion goes through.
		await expect(item()).not.toBeChecked()
		await page
			.getByTestId('task-checklist')
			.getByText('Identiteit gecontroleerd')
			.click()
		await expect(item()).toBeChecked()
		await page.reload({ waitUntil: 'domcontentloaded' })
		await expect(item()).toBeChecked({ timeout: 30_000 })
		await page.getByTestId('task-complete').click()
		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
	})

	test('editing a flow does not change an already-open task form', async ({
		page,
	}) => {
		const graph = (fields: FormField[]) => ({
			name: `Formulier ${RUN}`,
			description: 'Created by the flow-task-forms e2e spec.',
			trigger: 'manual',
			enabled: true,
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				{
					id: 'ask',
					type: 'openregister.user-task',
					label: 'Vul aan',
					config: {
						title: `Vul aan ${RUN}`,
						assignee: { type: 'user', id: ADMIN },
						formKind: 'fields',
						formSchema: schemaId,
						formFields: fields,
					},
				},
				{ id: 'end', type: 'openregister.end', config: {} },
			],
			edges: [
				{ id: 'e1', from: 'start', to: 'ask' },
				{ id: 'e2', from: 'ask', to: 'end' },
			],
		})
		const created = await admin.post(`${API}/flows`, {
			data: graph([
				{ field: 'motivatie', required: true },
				{ field: 'bedrag' },
			]),
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const flowId = String((await created.json()).id)
		flows.push(flowId)
		expect(
			(
				await admin.post(`${API}/flows/${flowId}/publish`, { data: {} })
			).status(),
		).toBeLessThan(300)

		const runTask = async (): Promise<string> => {
			const started = await admin.post(`${API}/flows/${flowId}/run`, {
				data: { sync: true },
			})
			expect(started.status(), await started.text()).toBeLessThan(300)
			const runUuid = String((await started.json()).uuid)
			const rows =
				(
					await (
						await admin.get(`${API}/flow-tasks?runUuid=${runUuid}`)
					).json()
				).results ?? []
			expect(rows).toHaveLength(1)
			return String(rows[0].uuid)
		}
		const openUuid = await runTask()

		// A new version declares four fields on that step.
		expect(
			(
				await admin.post(`${API}/flows/${flowId}/draft`, { data: {} })
			).status(),
		).toBeLessThan(300)
		const saved = await admin.put(`${API}/flows/${flowId}`, {
			data: graph([
				{ field: 'motivatie', required: true },
				{ field: 'bedrag' },
				{ field: 'toelichting' },
				{ field: 'kenmerk' },
			]),
		})
		expect(saved.status(), await saved.text()).toBeLessThan(300)
		const republished = await admin.post(`${API}/flows/${flowId}/publish`, {
			data: {},
		})
		expect(republished.status(), await republished.text()).toBeLessThan(300)

		await openTask(page, openUuid, `Vul aan ${RUN}`)
		await expect(page.getByTestId('task-form')).toBeVisible()
		expect(await shownFields(page)).toEqual(['motivatie', 'bedrag'])

		// A run of the new version asks for all four.
		const newUuid = await runTask()
		await openTask(page, newUuid, `Vul aan ${RUN}`)
		await expect(fieldInput(page, 'kenmerk')).toBeVisible()
		expect(await shownFields(page)).toEqual([
			'motivatie',
			'bedrag',
			'toelichting',
			'kenmerk',
		])
	})

	test('a form with a subject field and an answer writes only the subject field', async ({
		page,
	}) => {
		const title = `Antwoord ${RUN}`
		const uuid = await task(title, [
			{ field: 'title', required: true },
			{ field: 'returnToStep', required: false, answer: true },
		])
		const before = await (await admin.get(`${API}/flow-tasks/${uuid}`)).json()
		await openTask(page, uuid, title)

		await fieldInput(page, 'title').fill(`Herzien ${RUN}`)
		await fieldInput(page, 'returnToStep').fill('1')
		await page.getByTestId('task-complete').click()
		await expect(page.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})

		// The subject's title changed and nothing else landed on it; the
		// answer is kept on the task.
		const object = await (
			await admin.get(
				`${API}/objects/${registerId}/${schemaId}/${before.objectUuid}`,
			)
		).json()
		expect(object.title).toBe(`Herzien ${RUN}`)
		expect(object.returnToStep ?? null).toBeNull()
		const after = await (await admin.get(`${API}/flow-tasks/${uuid}`)).json()
		expect(after.responses).toMatchObject({ returnToStep: '1' })
	})

	test('an answer field on a subject-less step steers the flow and writes nothing', async ({
		browser,
		page,
	}) => {
		const name = `Terugsturen ${RUN}`
		// A colleague with no right on any object answers a step that has no
		// subject at all; the switch after it routes on the answer.
		const created = await admin.post(`${API}/flows`, {
			data: {
				name,
				description: 'Created by the flow-task-forms e2e spec.',
				trigger: 'manual',
				enabled: true,
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{
						id: 'ask',
						type: 'openregister.user-task',
						label: 'Kies vervolgstap',
						config: {
							title: `Kies vervolgstap ${RUN}`,
							assignee: { type: 'user', id: PERFORMER },
							formKind: 'fields',
							formSchema: schemaId,
							formFields: [
								{
									field: 'returnToStep',
									required: true,
									answer: true,
								},
							],
							advance: 'all',
						},
					},
					{
						id: 'route',
						type: 'openregister.switch',
						label: 'Op antwoord',
						config: {},
						exits: [
							{
								id: 'back',
								condition: {
									'==': [
										{ var: 'json.task.answers.returnToStep' },
										'1',
									],
								},
							},
							// An exclusive switch needs an else.
							{ id: 'onward' },
						],
					},
					{
						id: 'back',
						type: 'openregister.set-fields',
						label: 'Terug naar stap 1',
						config: { set: { vervolg: 'terug' } },
					},
					{
						id: 'onward',
						type: 'openregister.set-fields',
						label: 'Door naar besluit',
						config: { set: { vervolg: 'door' } },
					},
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [
					{ id: 'e1', from: 'start', to: 'ask' },
					{ id: 'e2', from: 'ask', to: 'route' },
					{ id: 'e3', from: 'route', fromExit: 'back', to: 'back' },
					{ id: 'e4', from: 'route', fromExit: 'onward', to: 'onward' },
					{ id: 'e5', from: 'back', to: 'end' },
					{ id: 'e6', from: 'onward', to: 'end' },
				],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const flowId = String((await created.json()).id)
		flows.push(flowId)
		const published = await admin.post(`${API}/flows/${flowId}/publish`, {
			data: {},
		})
		expect(published.status(), await published.text()).toBeLessThan(300)
		const started = await admin.post(`${API}/flows/${flowId}/run`, {
			data: { sync: true },
		})
		expect(started.status(), await started.text()).toBeLessThan(300)
		const runUuid = String((await started.json()).uuid)
		const rows =
			(await (await admin.get(`${API}/flow-tasks?runUuid=${runUuid}`)).json())
				.results ?? []
		expect(rows).toHaveLength(1)
		const taskUuid = String(rows[0].uuid)
		expect(rows[0].objectUuid ?? null).toBeNull()

		const performer = await signedInAsPerformer(browser)
		await openTask(performer, taskUuid, `Kies vervolgstap ${RUN}`)
		await expect(fieldInput(performer, 'returnToStep')).toHaveAttribute(
			'required',
			'',
		)
		await fieldInput(performer, 'returnToStep').fill('1')
		await performer.getByTestId('task-complete').click()
		await expect(performer.getByTestId('task-state')).toHaveText('Completed', {
			timeout: 30_000,
		})
		await expect(performer.getByTestId('task-form-refusal')).toHaveCount(0)
		await performer.context().close()

		// The answer is kept on the task, and the run went the way it said.
		const after = await (await admin.get(`${API}/flow-tasks/${taskUuid}`)).json()
		expect(after.responses).toMatchObject({ returnToStep: '1' })
		await page.goto(`${APP}/flow-runs/${runUuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(name, {
			timeout: 30_000,
		})
		await expect(page.getByTestId('run-detail-status')).toHaveText('Completed', {
			timeout: 30_000,
		})
		const step = (label: string) =>
			page
				.getByTestId('run-detail-steps')
				.locator('li')
				.filter({
					has: page.locator('strong').getByText(label, { exact: true }),
				})
		await expect(step('Terug naar stap 1')).not.toContainText('Not reached')
		await expect(step('Door naar besluit')).toContainText('Not reached')
	})
})
