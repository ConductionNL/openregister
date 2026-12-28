import type { APIRequestContext } from '@playwright/test'
import type { FakeCall } from './_fake-provider.ts'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * UPDATE AN IMPORTED SCHEMA FROM ITS SOURCE.
 *
 * openspec/changes/schema-import-external-sources task 6.5. A schema carrying
 * `configuration.importSource` shows the Source panel. "Check for updates"
 * marks it "Update available"; "Update from source" opens the dialog, which
 * lists `beschrijving` as added and `postcode` as a breaking change, decides
 * the conflict on `naam`, and keeps "Apply breaking update" disabled until
 * the acknowledgement is ticked. Applying posts the decisions, the
 * acknowledgement and the change notice.
 *
 * The schema is real (created through the API, removed at the end); the
 * source-update check and the reimport are answered by the fake
 * (./_fake-provider.ts), so no request reaches a provider. The version bump
 * and changelog row are PHPUnit's (Check/SourceReimportTest).
 *
 * @e2e openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#update-from-source-through-the-dialog
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { SchemaDetails } from '../_page-routes.ts'
import { resolveBaseUrl } from '../base-url.ts'
import { API_PATH, axeViolations, serveFake } from './_fake-provider.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const RUN = Math.random().toString(36).slice(2, 8)

let api: APIRequestContext
let schemaId: string | null = null

test.describe.configure({ mode: 'serial' })

test.describe('updating an imported schema from its source', () => {
	test.use({ storageState: STORAGE_STATE })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const res = await api.post(`${API_PATH}/schemas`, {
			data: {
				title: `Fake adres ${RUN}`,
				slug: `fake-adres-${RUN}`,
				properties: {
					naam: { type: 'string' },
					postcode: { type: 'string' },
				},
				configuration: {
					importSource: {
						dialect: 'json-schema',
						provider: 'fake-don',
						reference: 'adres',
						upstream: {
							url: 'https://fake.invalid/schemas/adres.json',
							version: '2026-11-01',
						},
						license: { spdx: 'EUPL-1.2' },
						importedAt: '2026-11-02T09:00:00Z',
						importedBy: ADMIN,
						baseline: {
							naam: { type: 'string' },
							postcode: { type: 'string' },
						},
					},
				},
			},
		})
		expect(res.status(), await res.text()).toBe(201)
		schemaId = String((await res.json()).id)
	})

	test.afterAll(async () => {
		if (schemaId !== null) {
			await api.delete(`${API_PATH}/schemas/${schemaId}`)
		}
		await api.dispose()
	})

	test('checks, shows the classified diff and applies a breaking update', async ({
		page,
	}) => {
		const calls: FakeCall[] = await serveFake(page, (call) => {
			if (
				call.method === 'GET'
				&& call.path === `/schemas/${schemaId}/source-update`
			) {
				return {
					status: 200,
					body: {
						upstream: {
							version: '2026-12-20',
							fetchedAt: '2026-12-23T03:00:00Z',
							changed: true,
						},
						classification: 'breaking',
						diff: { added: ['beschrijving'], changed: ['postcode'] },
						breaking: [{ kind: 'changed', property: 'postcode' }],
					},
				}
			}
			if (
				call.method === 'POST'
				&& call.path === `/schemas/${schemaId}/reimport`
			) {
				if (call.body?.apply === true) {
					return {
						status: 200,
						body: { schema: { id: schemaId, version: '1.0.0' } },
					}
				}
				return {
					status: 200,
					body: {
						upstream: { version: '2026-12-20' },
						classification: 'breaking',
						diff: {
							conflicts: ['naam'],
							changed: ['postcode'],
							added: ['beschrijving'],
						},
						breaking: [{ kind: 'changed', property: 'postcode' }],
					},
				}
			}
			return null
		})

		await page.goto(
			`/index.php/apps/openregister${SchemaDetails(schemaId as string)}`,
		)
		const card = page.getByTestId('schema-source-card')
		await expect(card).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('schema-source-provider')).toHaveText(
			'fake-don',
		)
		await expect(page.getByTestId('schema-source-badge')).toHaveText(
			'Not checked yet',
		)

		await page.getByTestId('schema-source-check').click()
		await expect(page.getByTestId('schema-source-badge')).toHaveText(
			'Update available',
		)

		await page.getByTestId('schema-source-update').click()
		const dialog = page.getByRole('dialog', { name: 'Update from source' })
		await expect(dialog).toBeVisible()
		await expect(dialog.getByTestId('source-update-versions')).toHaveText(
			'Imported version: 2026-11-01. Source version: 2026-12-20.',
		)
		await expect(dialog.locator('[data-property="beschrijving"]')).toContainText(
			'Added at the source',
		)
		const postcode = dialog.locator('[data-property="postcode"]')
		await expect(postcode).toContainText('Breaking')
		await expect(postcode).toHaveClass(/or-source-update__row--breaking/)

		const apply = dialog.getByRole('button', { name: 'Apply breaking update' })
		await expect(apply).toBeDisabled()

		// The conflict decided, still not without the acknowledgement.
		await dialog
			.locator('[data-property="naam"]')
			.getByText('Take upstream')
			.click()
		await expect(apply).toBeDisabled()
		await dialog
			.getByText('I understand this update can break existing objects')
			.click()
		await dialog
			.getByRole('textbox', {
				name: 'Change notice for the people who use this schema',
			})
			.fill(`Postcode is stricter (${RUN})`)
		await expect(apply).toBeEnabled()
		expect(
			await axeViolations(page, '.or-source-update'),
			'axe on the dialog',
		).toEqual([])

		await apply.click()
		await expect(
			dialog.getByText('The schema is updated from its source.'),
		).toBeVisible()

		const applied = calls.find((c) => c.body?.apply === true)
		expect(applied, 'the dialog posted the update').toBeTruthy()
		expect(applied?.body?.acknowledgeBreaking).toBe(true)
		expect(applied?.body?.changeNotice).toBe(`Postcode is stricter (${RUN})`)
		expect(JSON.stringify(applied?.body?.resolvedConflicts)).toContain('naam')
	})
})
