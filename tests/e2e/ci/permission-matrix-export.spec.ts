/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An administrator downloads the authorisation matrix from the permissions page
 * (rights-administration-hardening 1.3, REQ-RAH-001).
 *
 * The unit tests prove the exporter's rows and the controller's gate. This spec
 * proves the download is reachable from the page an administrator works on: the
 * button on the Access tab starts a real download, the file is the CSV export
 * with its provenance header, and a deny written on a schema is a row of it.
 *
 * Hermetic: it creates its own group, register and schema and removes them.
 *
 * @e2e rbac-scopes::an-administrator-exports-the-full-authorisation-matrix
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const PAGE = '/index.php/settings/admin/openregister#access'

const RUN = Math.random().toString(36).slice(2, 10)
const GROUP = `e2e-matrix-${RUN}`
const SCHEMA_SLUG = `e2e-matrix-schema-${RUN}`

test.describe('permission matrix export', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const group = await admin.post('/ocs/v2.php/cloud/groups', {
			form: { groupid: GROUP },
		})
		expect(group.ok(), `group create failed: ${await group.text()}`).toBeTruthy()

		const schema = await admin.post('/index.php/apps/openregister/api/schemas', {
			data: {
				title: `e2e matrix schema ${RUN}`,
				slug: SCHEMA_SLUG,
				properties: {
					key: { type: 'string', title: 'Key', maxLength: 255 },
				},
				authorization: {
					// Granted broadly, taken away from the one group: a grant and a
					// deny to the same rule at one level is refused on save.
					read: ['authenticated'],
					update: ['authenticated'],
					deny: { update: [GROUP] },
				},
			},
		})
		expect(
			schema.ok(),
			`schema create failed: ${await schema.text()}`,
		).toBeTruthy()
		schemaId = String((await schema.json()).id)

		const register = await admin.post(
			'/index.php/apps/openregister/api/registers',
			{
				data: {
					title: `e2e matrix register ${RUN}`,
					schemas: [Number(schemaId)],
				},
			},
		)
		expect(
			register.ok(),
			`register create failed: ${await register.text()}`,
		).toBeTruthy()
		registerId = String((await register.json()).id)
	})

	test.afterAll(async () => {
		if (registerId !== '')
			await admin.delete(
				`/index.php/apps/openregister/api/registers/${registerId}`,
			)
		if (schemaId !== '')
			await admin.delete(
				`/index.php/apps/openregister/api/schemas/${schemaId}`,
			)
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}`)
		await admin.dispose()
	})

	test('the download button gives the CSV, and the deny is a row of it', async ({
		page,
	}) => {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const button = page.getByRole('link', {
			name: 'Download permission matrix (CSV)',
		})
		await expect(button).toBeVisible({ timeout: 30_000 })

		const [download] = await Promise.all([
			page.waitForEvent('download'),
			button.click(),
		])
		expect(download.suggestedFilename()).toMatch(
			/^permission-matrix-group-[0-9a-f]{12}\.csv$/,
		)

		const file = await download.path()
		const csv = fs.readFileSync(file, 'utf8')
		expect(csv, 'the provenance header names the level').toContain('group')

		const lines = csv.split(/\r?\n/)
		const header = lines.find((line) => line.startsWith('subjectType'))
		expect(
			header,
			`no column row in the export:\n${csv.slice(0, 600)}`,
		).toBeTruthy()
		const columns = (header as string).split(',')
		const at = (name: string): number => columns.indexOf(name)

		const denyRow = lines
			.map((line) => line.split(','))
			.find(
				(cells) =>
					cells[at('subject')] === GROUP
					&& cells[at('action')] === 'update'
					&& cells[at('schema')]?.includes(SCHEMA_SLUG),
			)
		expect(denyRow, `no update row for ${GROUP} on ${SCHEMA_SLUG}`).toBeTruthy()
		// Below enforcing the deny is named as staged; enforcing, it refuses.
		expect(['deny', 'deny-staged']).toContain((denyRow as string[])[at('rule')])
	})
})
