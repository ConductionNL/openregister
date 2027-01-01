import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A GOLDEN RECORD IS MATERIALISED ON SAVE, AND A STEWARD OVERRIDES ONE
 * ATTRIBUTE OF IT FROM THE CONFLICT DIALOG.
 *
 * @e2e mdm-survivorship::golden-record-materialised-on-save
 * @e2e mdm-survivorship::setting-an-override-recomputes-the-golden-record
 *
 * A survivorship-enabled schema whose objects embed their source records. One
 * person, two sources that disagree on the name. Saving the object writes its
 * golden record and provenance; the Master entities page lists it, and its
 * golden record shows the name the resolver chose and which source gave it.
 * The steward opens Resolve conflicts, picks the other source's name as a
 * one-off for this record and saves: the stored golden record now holds that
 * name, the stored override names the steward, and the provenance row reads
 * "Manual override (admin)". The attribute the sources agree on is not offered.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema and object,
 * and removes them. It needs no `occ`, no docker and no pipelinq.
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

/** A short unique suffix so repeated runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'

const SCHEMA_SLUG = `golden-party-${RUN}`
const REGISTER_SLUG = `golden-${RUN}`

/** What each source system says about the one person. */
const CRM_NAME = 'Anna de Vries'
const BRP_NAME = 'Anna de Vries-Jansen'

/**
 * Dismiss the first-run setup wizard if it is open: its modal wrapper takes the
 * pointer events of everything under it.
 *
 * @param page The page.
 */
async function dismissSetupWizard(page: Page): Promise<void> {
	const modal = page.locator('[data-testid="cn-modal"]')
	if ((await modal.count()) === 0) {
		return
	}

	await modal.first().getByRole('button', { name: 'Close' }).click()
	await expect(modal).toHaveCount(0, { timeout: 15_000 })
}

test.describe('a golden record is materialised on save and a steward overrides one attribute', () => {
	test.describe.configure({ mode: 'serial' })

	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let person = ''

	/** The person object, read fresh from the object API. */
	async function stored(): Promise<Record<string, any>> {
		const res = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${person}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		return res.json()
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

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Golden party ${RUN}`,
				slug: SCHEMA_SLUG,
				properties: {
					name: { type: 'string' },
					sources: { type: 'array', items: { type: 'object' } },
					goldenRecord: { type: 'object' },
					attributeProvenance: { type: 'object' },
					attributeOverrides: { type: 'object' },
				},
				configuration: {
					'x-openregister-survivorship': {
						sourceLinkField: 'sources',
						overridesField: 'attributeOverrides',
						tierOrder: ['discard', 'bronze', 'silver', 'gold'],
						defaultTier: 'bronze',
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Golden ${RUN}`,
				slug: REGISTER_SLUG,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = String((await register.json()).id)

		const created = await admin.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{
				data: {
					name: `person-${RUN}`,
					sources: [
						{
							sourceSystem: 'crm',
							values: { name: CRM_NAME, city: 'Utrecht' },
						},
						{
							sourceSystem: 'brp',
							values: { name: BRP_NAME, city: 'Utrecht' },
						},
					],
				},
			},
		)
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		person = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (!admin) {
			return
		}

		if (person) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${person}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	test('saving the object materialised its golden record, and the page shows where each value came from', async ({
		page,
	}) => {
		const object = await stored()
		const chosen = object.goldenRecord?.name
		expect([CRM_NAME, BRP_NAME]).toContain(chosen)
		expect(object.goldenRecord?.city).toBe('Utrecht')
		const chosenSource = object.attributeProvenance?.name?.sourceSystem
		expect(chosenSource).toBe(chosen === CRM_NAME ? 'crm' : 'brp')

		await page.goto(
			`${APP}/master-entities?register=${registerId}&schema=${schemaId}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		await dismissSetupWizard(page)

		const row = page
			.getByTestId('mdm-master-entity-row')
			.filter({ hasText: person })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.getByTestId('mdm-view-golden-record').click()

		const provenance = page.getByTestId('provenance-table')
		await expect(provenance).toBeVisible({ timeout: 20_000 })
		await expect(
			provenance.getByRole('row').filter({ hasText: 'name' }).first(),
		).toContainText(chosenSource)
		await expect(
			provenance.getByRole('row').filter({ hasText: 'city' }).first(),
		).toBeVisible()
	})

	test('a one-off choice in Resolve conflicts overrides the name and recomputes the golden record', async ({
		page,
	}) => {
		const before = await stored()
		const losing =
			before.goldenRecord.name === CRM_NAME
				? { name: BRP_NAME, system: 'brp' }
				: { name: CRM_NAME, system: 'crm' }

		await page.goto(
			`${APP}/master-entities?register=${registerId}&schema=${schemaId}`,
			{
				waitUntil: 'domcontentloaded',
			},
		)
		await dismissSetupWizard(page)

		const row = page
			.getByTestId('mdm-master-entity-row')
			.filter({ hasText: person })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await row.getByTestId('mdm-view-golden-record').click()
		await page.getByTestId('mdm-resolve-conflicts').click()

		// Only the attribute the sources disagree on is offered; city is not.
		const conflicts = page.getByTestId('conflict-row')
		await expect(conflicts).toHaveCount(1, { timeout: 20_000 })
		await expect(
			conflicts.first().getByRole('heading', { level: 4 }),
		).toHaveText('name')

		const save = page.getByTestId('mdm-conflict-save')
		await conflicts.first().getByTestId('mdm-conflict-source-select').click()
		await page
			.locator('.vs__dropdown-menu')
			.getByText(`${losing.name} (${losing.system})`, { exact: true })
			.click()
		await conflicts.first().getByText('One-off (this record only)').click()
		await expect(save).toBeEnabled()
		await save.click()
		await expect(conflicts).toHaveCount(0, { timeout: 30_000 })

		// The page now says the name was set by hand, by the steward.
		const provenance = page.getByTestId('provenance-table')
		await expect(
			provenance.getByRole('row').filter({ hasText: 'name' }).first(),
		).toContainText(`Manual override (${ADMIN})`, { timeout: 20_000 })

		// Read back: the golden record holds the chosen name, the override names
		// the steward, and the attribute the sources agree on is untouched.
		const after = await stored()
		expect(after.goldenRecord.name).toBe(losing.name)
		expect(after.goldenRecord.city).toBe('Utrecht')
		expect(
			after.attributeOverrides?.name?.value ?? after.attributeOverrides?.name,
		).toBe(losing.name)
		expect(after.attributeOverrides?.name?.overriddenBy).toBe(ADMIN)
	})
})
