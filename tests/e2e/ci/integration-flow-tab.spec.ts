import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Locator,
	Page,
} from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE FLOW TAB OF AN OBJECT, THROUGH THE BROWSER.
 *
 * integration-flow (openspec/specs/integration-flow/spec.md): an object's Flow
 * tab lists the Nextcloud Flow (workflowengine) automations linked to it. The
 * suite creates a real Flow rule with an operation that ships with Nextcloud
 * (files_versions' "Block file versioning", admin scope), links it to one of
 * its own objects through the object's flow link endpoint, and reads the tab on
 * the object page's Integrations surface:
 *
 *   - as an administrator: one list of the linked automation with its name,
 *     operation type, trigger event and enabled state, the link button and the
 *     unlink action, and no OpenRegister workflow-rules section;
 *   - as a non-administrator: the same automation, with no link button and no
 *     unlink action.
 *
 * HERMETIC: it creates its own register, schema, object and Flow rule, and
 * removes them. The non-administrator is the CI seed's `e2e-other`.
 */
import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const OTHER = 'e2e-other'
const OTHER_PASS = 'E2e-Share-Pass-123'
const API = '/index.php/apps/openregister/api'
const WORKFLOWS = '/ocs/v2.php/apps/workflowengine/api/v1/workflows/global'
const RUN = Math.random().toString(36).slice(2, 8)
const RULE = `Block versions of probe ${RUN}`

let api: APIRequestContext
let registerId: string
let schemaId: string
let objectId: string
let operationId: number | undefined

/** A browser context signed in through the login form. */
async function signedIn(
	browser: Browser,
	user: string,
	password: string,
): Promise<BrowserContext> {
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {},
		viewport: { width: 1600, height: 1000 },
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', password)
	await page.locator('#password').press('Enter')
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30_000,
	})
	await page.close()
	return context
}

/** Open the test object's Integrations tab and its Flow tab; answers the Flow panel. */
async function openFlowTab(page: Page): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(page.getByRole('heading', { name: objectId })).toBeVisible({
		timeout: 30_000,
	})
	await page.getByRole('tab', { name: 'Integrations', exact: true }).click()
	const surface = page.locator(
		'.cn-integration-widget[data-surface="detail-page"]',
	)
	const tab = surface.getByRole('tab', { name: 'Flow', exact: true })
	await tab.click()
	await expect(tab).toHaveAttribute('aria-selected', 'true')
	const panel = surface.getByRole('tabpanel')
	await expect(panel.locator('.cn-flow-tab')).toBeVisible()
	return panel
}

test.describe.configure({ mode: 'serial', timeout: 120_000 })

test.describe('the Flow tab of an object', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Flow tab ${RUN}`,
				slug: `flowtab${RUN}`,
				properties: { naam: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Flow tab ${RUN}`,
				slug: `flowtab${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)
		const object = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { naam: 'met automatisering' },
		})
		expect(object.status(), await object.text()).toBe(201)
		objectId = (await object.json())['@self'].id

		// A real Flow rule, with an operation every Nextcloud ships (files_versions).
		const rule = await api.post(WORKFLOWS, {
			data: {
				class: 'OCA\\Files_Versions\\BlockVersioningOperation',
				name: RULE,
				checks: [
					{
						class: 'OCA\\WorkflowEngine\\Check\\FileName',
						operator: 'is',
						value: `probe-${RUN}.txt`,
					},
				],
				operation: '',
				entity: 'OCA\\WorkflowEngine\\Entity\\File',
				events: ['\\OCP\\Files::postCreate'],
			},
		})
		expect(rule.ok(), await rule.text()).toBe(true)
		operationId = Number((await rule.json()).ocs.data.id)

		const link = await api.post(
			`${API}/objects/${registerId}/${schemaId}/${objectId}/flow`,
			{ data: { operationId } },
		)
		expect(link.ok(), await link.text()).toBe(true)
	})

	test.afterAll(async () => {
		if (operationId !== undefined) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}/flow/${operationId}`,
			)
			await api.delete(`${WORKFLOWS}/${operationId}`)
		}
		if (registerId !== undefined) {
			await api.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== undefined) {
			await api.delete(`${API}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	/**
	 * @e2e integration-flow::tab-lists-the-linked-flow-automations-only
	 */
	test('an administrator sees one list of the linked automation with its name, entity, trigger and state', async ({
		page,
	}) => {
		const panel = await openFlowTab(page)

		const rows = panel.locator('.cn-flow-tab__row')
		await expect(rows).toHaveCount(1)
		const row = rows.first()
		await expect(row).toContainText(RULE)
		await expect(row).toContainText('Type: BlockVersioningOperation')
		await expect(row).toContainText('Entity: File')
		await expect(row).toContainText('1 condition')
		await expect(row.locator('.cn-flow-tab__chip')).toHaveText(['postCreate'])
		await expect(row.locator('.cn-flow-tab__enabled')).toHaveText('Enabled')

		// One list only: no OpenRegister workflow rules beside it.
		await expect(panel.locator('.cn-flow-tab__list')).toHaveCount(1)
		await expect(
			panel.getByText(/OR workflow rules|OpenRegister workflow rules/i),
		).toHaveCount(0)

		// An administrator manages the links here.
		await expect(panel.getByTestId('cn-flow-tab-link')).toBeVisible()
		await expect(row.getByTestId('cn-flow-tab-unlink')).toBeVisible()
		await expect(row.getByTestId('cn-flow-tab-unlink')).toHaveAccessibleName(
			'Unlink automation',
		)
	})

	/**
	 * @e2e integration-flow::non-admin-user-sees-a-read-only-flow-tab
	 */
	test('a non-administrator sees the linked automation without a link button or an unlink action', async ({
		browser,
	}) => {
		const context = await signedIn(browser, OTHER, OTHER_PASS)
		const page = await context.newPage()
		await seedFirstVisitOverlaysSeen(page)
		try {
			const panel = await openFlowTab(page)
			const rows = panel.locator('.cn-flow-tab__row')
			await expect(rows).toHaveCount(1)
			await expect(rows.first()).toContainText(RULE)
			await expect(panel.getByTestId('cn-flow-tab-link')).toHaveCount(0)
			await expect(panel.getByText('Link existing automation')).toHaveCount(0)
			await expect(page.getByTestId('cn-flow-tab-unlink')).toHaveCount(0)
			await expect(
				page.getByRole('button', { name: 'Unlink automation' }),
			).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
