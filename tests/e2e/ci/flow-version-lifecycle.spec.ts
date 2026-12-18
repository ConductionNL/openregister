import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A flow's versions on screen: the canvas of a published version is
 * read-only, and a run names the version it is pinned to.
 *
 * The spec builds one flow start -> end, publishes it as version 1 and runs
 * it, so the run is pinned to version 1. It then creates a draft and
 * publishes that as version 2, which deprecates version 1.
 *
 * @e2e flow-definition-versioning::a-published-flows-canvas-is-read-only
 * @e2e flow-definition-versioning::a-run-shows-its-pinned-version
 * @e2e flow-semantic-versions::a-run-still-pins-the-ordinal
 *
 * HERMETIC BY CONSTRUCTION. It creates its own flow and removes it. It needs
 * no `occ` and no worker: the run is started with `sync`.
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

test.describe('a flow version on screen', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: APIRequestContext
	let flowId = ''
	let runUuid = ''
	let pinnedLabel = ''
	let headLabel = ''

	/**
	 * Close the first-run dialog when the instance shows it.
	 *
	 * @param page The page.
	 */
	async function closeWelcome(page: Page): Promise<void> {
		const modal = page.locator('[data-testid="cn-modal"]')
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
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

		const created = await admin.post(`${API}/flows`, {
			data: {
				name: `Versies ${RUN}`,
				description: 'Created by the flow-version-lifecycle e2e spec.',
				trigger: 'manual',
				enabled: true,
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{ id: 'done', type: 'openregister.end', config: {} },
				],
				edges: [{ id: 'e1', from: 'start', to: 'done' }],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		flowId = String((await created.json()).id)

		// Version 1 is published (a new flow may already be; publishing a
		// published flow is refused, so only a draft is published here).
		const head = await (await admin.get(`${API}/flows/${flowId}`)).json()
		if (head.lifecycleStatus !== 'published') {
			const published = await admin.post(`${API}/flows/${flowId}/publish`, {
				data: {},
			})
			expect(published.status(), await published.text()).toBeLessThan(300)
		}

		// The run is pinned to version 1.
		const run = await admin.post(`${API}/flows/${flowId}/run`, {
			data: { sync: true },
		})
		expect(run.status(), await run.text()).toBeLessThan(300)
		runUuid = String((await run.json()).uuid)

		// Version 2 is published, which deprecates version 1.
		const draft = await admin.post(`${API}/flows/${flowId}/draft`, { data: {} })
		expect(draft.status(), await draft.text()).toBeLessThan(300)
		const second = await admin.post(`${API}/flows/${flowId}/publish`, {
			data: {},
		})
		expect(second.status(), await second.text()).toBeLessThan(300)

		const versions = await (
			await admin.get(`${API}/flows/${flowId}/versions`)
		).json()
		const statuses = Object.fromEntries(
			(versions.results ?? []).map(
				(row: { version: number; status: string }) => [
					row.version,
					row.status,
				],
			),
		)
		expect(statuses).toMatchObject({ 1: 'deprecated', 2: 'published' })
		const semver = Object.fromEntries(
			(versions.results ?? []).map(
				(row: { version: number; semver: string | null }) => [
					row.version,
					row.semver,
				],
			),
		)
		pinnedLabel = `v${semver[1] ?? 1}`
		headLabel = `v${semver[2] ?? 2}`
		expect(pinnedLabel).not.toBe(headLabel)

		// The run still names the ordinal it was pinned to, not the new head.
		const pinned = await (await admin.get(`${API}/flow-runs/${runUuid}`)).json()
		expect(pinned.flowVersion).toBe(1)
	})

	test.afterAll(async () => {
		if (flowId !== '') {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin.dispose()
	})

	test('a run pinned to a deprecated version names that version and marks it deprecated', async ({
		page,
	}) => {
		await page.goto(`${APP}/flow-runs/${runUuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await closeWelcome(page)

		await expect(page.getByTestId('run-detail-title')).toContainText(
			`Versies ${RUN}`,
			{ timeout: 30_000 },
		)
		const badges = page.locator('.runPage__badges')
		// The run's own version, not the flow's head (version 2).
		await expect(badges).toContainText(pinnedLabel)
		await expect(badges).not.toContainText(headLabel)
		// And it says that version no longer backs new runs.
		await expect(page.getByTestId('run-detail-version-retired')).toHaveText(
			'Deprecated',
		)
	})

	test('the canvas of a published version is read-only and offers a draft', async ({
		page,
	}) => {
		await page.goto(`${APP}/flows/${flowId}`, { waitUntil: 'domcontentloaded' })
		await closeWelcome(page)

		// The version number and the lifecycle status are on screen.
		await expect(page.getByTestId('flow-lifecycle').first()).toHaveText(
			'Published',
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId('flow-version').first()).toContainText(
			/^v\s*\S+/,
		)

		// The graph is locked: Save is disabled and the page says why.
		await expect(page.getByTestId('flow-save-button')).toBeDisabled()
		const lockNote = page.locator('.cn-flow-canvas-messages__text', {
			hasText: 'This version is read-only.',
		})
		await expect(lockNote).toBeVisible()

		// "Create draft version" is offered, and pressing it opens a draft
		// that can be saved again.
		await page.getByRole('button', { name: 'Create draft version' }).click()
		await expect(page.getByTestId('flow-lifecycle').first()).toHaveText('Draft')
		await expect(lockNote).toHaveCount(0)
		await expect(page.getByTestId('flow-save-button')).toBeEnabled()

		const head = await (await admin.get(`${API}/flows/${flowId}`)).json()
		expect(head.lifecycleStatus).toBe('draft')
	})
})
