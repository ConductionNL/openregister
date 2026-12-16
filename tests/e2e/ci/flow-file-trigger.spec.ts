import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A flow wired to a file being created: a person uploads a file in the Files
 * app, and the run it queued carries the file on its Context tab.
 *
 * @e2e flow-native-triggers::a-file-event-fires-with-its-payload
 *
 * HERMETIC BY CONSTRUCTION. It creates and publishes its own flow, uploads its
 * own file and removes both. It needs no `occ` and no worker: the run is
 * queued by the upload itself, and a queued run already carries its payload.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as os from 'os'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const FILE_NAME = `aanvraag-${RUN}.txt`

test.describe('a flow on a file being created', () => {
	let admin: APIRequestContext
	let flowId = ''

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
				name: `Bestand binnen ${RUN}`,
				description: 'Created by the flow-file-trigger e2e spec.',
				trigger: 'file.created',
				enabled: true,
				nodes: [
					{ id: 'start', type: 'openregister.trigger-manual', config: {} },
					{ id: 'end', type: 'openregister.end', config: {} },
				],
				edges: [{ id: 'e1', from: 'start', to: 'end' }],
			},
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		flowId = String((await created.json()).id)

		// A trigger starts only a published flow.
		const published = await admin.post(`${API}/flows/${flowId}/publish`, {
			data: {},
		})
		expect(published.status(), await published.text()).toBeLessThan(300)
	})

	test.afterAll(async () => {
		await admin.delete(`/remote.php/dav/files/${ADMIN}/${FILE_NAME}`)
		if (flowId !== '') {
			await admin.delete(`${API}/flows/${flowId}`)
		}
		await admin.dispose()
	})

	test('an upload in Files queues a run whose context names the file', async ({
		page,
	}) => {
		const local = path.join(
			fs.mkdtempSync(path.join(os.tmpdir(), 'flow-file-')),
			FILE_NAME,
		)
		fs.writeFileSync(local, 'Aanvraag omgevingsvergunning, fictief.')

		await page.goto('/index.php/apps/files/files', {
			waitUntil: 'domcontentloaded',
		})
		const modal = page
			.locator('[data-testid="cn-modal"], .modal-mask')
			.filter({ has: page.getByRole('button', { name: 'Close' }) })
		if ((await modal.count()) > 0) {
			await modal.first().getByRole('button', { name: 'Close' }).click()
		}
		await expect(page.getByRole('button', { name: 'New' })).toBeVisible({
			timeout: 30_000,
		})
		await page.locator('input[type="file"]').first().setInputFiles(local)
		await expect(
			page.getByRole('row').filter({ hasText: FILE_NAME.replace('.txt', '') }),
		).toBeVisible({ timeout: 30_000 })

		// The run the upload queued.
		let runUuid = ''
		await expect
			.poll(
				async () => {
					const runs = await admin.get(`${API}/flow-runs`, {
						params: { flowId },
					})
					const rows = ((await runs.json()).results ?? []) as Array<
						Record<string, any>
					>
					const mine = rows.find(
						(row) => row.context?.payload?.name === FILE_NAME,
					)
					runUuid = String(mine?.uuid ?? '')
					return runUuid
				},
				{ timeout: 20_000 },
			)
			.not.toBe('')

		await page.goto(`${APP}/flow-runs/${runUuid}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page.getByTestId('run-detail-title')).toContainText(
			`Bestand binnen ${RUN}`,
			{ timeout: 30_000 },
		)
		await expect(
			page
				.locator('dt', { hasText: 'How it started' })
				.locator('xpath=following-sibling::dd[1]'),
		).not.toHaveText('')
		await page.getByRole('tab', { name: 'Context' }).click()
		const panel = page.getByRole('tabpanel', { name: 'Context' })
		await expect(panel).toContainText(FILE_NAME)
		await expect(panel).toContainText(`/${ADMIN}/files/${FILE_NAME}`)
		await expect(panel).toContainText('text/plain')
		await expect(panel).toContainText('fileId')
	})
})
