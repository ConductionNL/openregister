import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Calendar tab of the schema detail page: an administrator enables the
 * calendar provider for a schema and the form offers that schema's own date
 * properties and placeholders.
 *
 * @e2e calendar-provider::calendar-provider-tab-appears-on-schema-detail
 * @e2e calendar-provider::toggle-to-enable-disable-calendar-provider
 * @e2e calendar-provider::configuration-form-shows-available-properties
 *
 * HERMETIC BY CONSTRUCTION. It creates its own schema and removes it.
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

let admin: APIRequestContext
let schemaId = ''

test.describe('the calendar provider tab of a schema', () => {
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
		const res = await admin.post(`${API}/schemas`, {
			data: {
				slug: `cal-${RUN}`,
				title: `Calendar tab ${RUN}`,
				properties: {
					startdatum: {
						type: 'string',
						format: 'date',
						title: 'Startdatum',
					},
					einddatum: {
						type: 'string',
						format: 'date',
						title: 'Einddatum',
					},
					titel: { type: 'string', title: 'Titel' },
					status: { type: 'string', title: 'Status' },
				},
			},
		})
		expect(res.status(), 'seeding the schema').toBeLessThanOrEqual(201)
		schemaId = String((await res.json()).id)
	})

	test.afterAll(async () => {
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`, {
				failOnStatusCode: false,
			})
		}
		await admin.dispose()
	})

	test('the Calendar tab shows the form, the switch reveals the fields and they name the schema properties', async ({
		page,
	}) => {
		await page.goto(`${APP}/schemas/${schemaId}`)

		// A first-run wizard may sit over the page on a fresh instance.
		const wizard = page.getByRole('dialog', { name: /Set up/i })
		if (await wizard.isVisible({ timeout: 3000 }).catch(() => false)) {
			await wizard.getByRole('button', { name: 'Cancel' }).click()
		}

		const tab = page.locator('button').filter({ hasText: /^\s*Calendar\s*$/ })
		await expect(tab).toBeVisible()
		await tab.click()
		await expect(
			page.getByRole('heading', { name: 'Calendar provider configuration' }),
		).toBeVisible()

		// Off by default: the fields stay hidden until the switch is on.
		await expect(page.getByLabel('Start date field')).toHaveCount(0)
		await page.getByText('Enable calendar provider').click()
		await expect(page.getByLabel('Start date field')).toBeVisible()

		// Only the date properties are offered as start date.
		await page.getByLabel('Start date field').click()
		const options = page.getByRole('option')
		await expect(options.filter({ hasText: 'startdatum' })).toHaveCount(1)
		await expect(options.filter({ hasText: 'einddatum' })).toHaveCount(1)
		await expect(options.filter({ hasText: 'titel' })).toHaveCount(0)
		await page.keyboard.press('Escape')

		// The title template lists every property as a placeholder.
		for (const property of ['startdatum', 'einddatum', 'titel', 'status']) {
			await expect(
				page.locator('.placeholder', { hasText: `{${property}}` }),
			).toBeVisible()
		}

		// Switching off hides the fields again.
		await page.getByText('Enable calendar provider').click()
		await expect(page.getByLabel('Start date field')).toHaveCount(0)
	})
})
