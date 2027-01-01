/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The MDM conflict-resolution modal, opened from a master entity's golden
 * record, driven in a real browser
 * (openspec/specs/mdm-conflict-resolution-ui/spec.md).
 *
 * Hermetic: the master-entity list, the golden record, its linked sources
 * and the three writes the modal can make (a trust-configuration row, the
 * recompute PATCH, a per-object override) are answered by `page.route()`;
 * each test asserts the exact request bodies and what the panel shows after.
 * Nothing reaches the database.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const APP = '/index.php/apps/openregister'
const API = `${APP}/api/v1`

const REGISTER = { id: 9501, title: 'E2E conflict register' }
const SCHEMA = { id: 9502, title: 'E2E organisation' }
const ID = 'org-master-1'

const ENTITY = { id: ID, qualityScore: 0.6, qualityStatus: 'fair' }

/** Two sources that disagree on legalName and agree on email. */
const DISAGREEING = [
	{
		sourceSystem: 'crm',
		values: { legalName: 'Acme BV', email: 'info@acme.test' },
	},
	{
		sourceSystem: 'kvk',
		values: { legalName: 'Acme B.V.', email: 'info@acme.test' },
	},
]

/** One request the stubs saw. */
type Seen = { method: string; path: string; body: unknown }

type Answers = {
	sources: object[]
	/** The golden record's provenance before and after a successful save. */
	provenance: (saved: boolean) => object
	override?: { status: number; body: object }
}

function json(route: Route, body: unknown, status = 200) {
	return route.fulfill({
		status,
		contentType: 'application/json',
		body: JSON.stringify(body),
	})
}

async function stubMdm(page: Page, answers: Answers): Promise<Seen[]> {
	const seen: Seen[] = []
	let saved = false
	const base = new RegExp(`^${API.replace(/\//g, '\\/')}/(registers|objects)(/|$)`)
	await page.route(
		(url) => base.test(url.pathname),
		async (route) => {
			const request = route.request()
			const url = new URL(request.url())
			const p = url.pathname.slice(API.length)
			const method = request.method()
			seen.push({ method, path: p, body: request.postDataJSON?.() ?? null })
			if (method === 'GET' && p === '/registers')
				return json(route, { results: [REGISTER] })
			if (method === 'GET' && p === `/registers/${REGISTER.id}/schemas`)
				return json(route, { results: [SCHEMA] })
			if (method === 'GET' && p === `/objects/${REGISTER.id}/${SCHEMA.id}`)
				return json(route, { results: [ENTITY], total: 1 })
			if (
				method === 'GET'
				&& p === `/objects/${REGISTER.id}/${SCHEMA.id}/${ID}`
			) {
				return json(route, {
					...ENTITY,
					'@self': { register: REGISTER.id, schema: SCHEMA.id },
					attributeProvenance: answers.provenance(saved),
				})
			}
			if (method === 'GET' && p === `/objects/survivorship/${ID}/sources`)
				return json(route, { sources: answers.sources })
			if (
				method === 'POST'
				&& p === '/objects/trust-configuration/trustConfiguration'
			) {
				return json(
					route,
					{ id: 'trust-1', ...(request.postDataJSON() as object) },
					201,
				)
			}
			if (
				method === 'PATCH'
				&& p === `/objects/${REGISTER.id}/${SCHEMA.id}/${ID}`
			) {
				saved = true
				return json(route, { ...ENTITY })
			}
			if (method === 'POST' && p === `/objects/survivorship/${ID}/override`) {
				if ((answers.override?.status ?? 200) < 400) saved = true
				return json(
					route,
					answers.override?.body ?? { ...ENTITY },
					answers.override?.status ?? 200,
				)
			}
			return route.continue()
		},
	)
	return seen
}

const writes = (seen: Seen[]) => seen.filter((s) => s.method !== 'GET')

/** Open the golden record of the one master entity and its conflict modal. */
async function openConflicts(page: Page) {
	await page.goto(
		`${APP}/master-entities?register=${REGISTER.id}&schema=${SCHEMA.id}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await page.getByTestId('mdm-view-golden-record').click({ timeout: 30_000 })
	const panel = page.locator('.goldenRecordPanel')
	await expect(panel.getByTestId('provenance-table')).toBeVisible()
	await panel.getByTestId('mdm-resolve-conflicts').click()
	const dialog = page.getByRole('dialog', { name: 'Resolve conflicts' })
	await expect(dialog).toBeVisible()
	return { panel, dialog }
}

/** Pick the option of the conflict select labelled for `attribute`. */
async function pickWinner(page: Page, attribute: string, label: string) {
	await page
		.getByRole('combobox', { name: `Winning source for ${attribute}` })
		.click()
	await page.getByRole('option').filter({ hasText: label }).click()
}

const before = { legalName: { source: 'crm', confidence: 0.5 } }

test.describe('mdm-conflict-resolution-ui — resolving disagreeing sources', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e mdm-conflict-resolution-ui::only-disagreeing-attributes-are-listed
	 * @e2e mdm-conflict-resolution-ui::selecting-a-winning-source-enables-save
	 * @e2e mdm-conflict-resolution-ui::persistent-choice-writes-a-trust-configuration-row
	 * @e2e mdm-conflict-resolution-ui::persisttrustrule-creates-a-trust-configuration-object
	 */
	test('only the disagreeing attribute is listed, and a persistent choice writes a trust rule and refreshes', async ({
		page,
	}) => {
		const seen = await stubMdm(page, {
			sources: DISAGREEING,
			provenance: (saved) =>
				saved ? { legalName: { source: 'kvk', confidence: 1 } } : before,
		})
		const { panel, dialog } = await openConflicts(page)

		const rows = dialog.getByTestId('conflict-row')
		await expect(rows).toHaveCount(1)
		await expect(rows.first().locator('h4')).toHaveText('legalName')
		await expect(dialog.getByText('email', { exact: true })).toHaveCount(0)

		const save = dialog.getByTestId('mdm-conflict-save')
		await expect(save).toBeDisabled()
		await page
			.getByRole('combobox', { name: 'Winning source for legalName' })
			.click()
		const options = page.getByRole('option')
		await expect(options).toHaveCount(2)
		await expect(options.filter({ hasText: 'Acme BV (crm)' })).toHaveCount(1)
		await expect(options.filter({ hasText: 'Acme B.V. (kvk)' })).toHaveCount(1)
		await options.filter({ hasText: 'Acme B.V. (kvk)' }).click()
		await expect(rows.first()).toContainText('Acme B.V. (kvk)')
		await expect(save).toBeEnabled()

		// Persistent is the default outcome.
		await expect(
			dialog.getByRole('radio', { name: 'Persistent (trust rule)' }),
		).toBeChecked()
		await save.click()
		await expect(dialog).toBeHidden()

		expect(writes(seen)).toEqual([
			{
				method: 'POST',
				path: '/objects/trust-configuration/trustConfiguration',
				body: {
					entityType: SCHEMA.id,
					attribute: 'legalName',
					sourceSystem: 'kvk',
					trustTier: 'gold',
				},
			},
			{
				method: 'PATCH',
				path: `/objects/${REGISTER.id}/${SCHEMA.id}/${ID}`,
				body: {},
			},
		])
		// The golden record is read again and now names the kvk source.
		await expect(
			panel
				.getByTestId('provenance-table')
				.locator('tbody tr', { hasText: 'legalName' }),
		).toContainText('kvk')
	})

	/**
	 * @e2e mdm-conflict-resolution-ui::one-off-choice-sets-a-per-object-override
	 * @e2e mdm-conflict-resolution-ui::setattributeoverride-posts-to-the-override-endpoint
	 */
	test('a one-off choice posts an override for this record only and the golden record shows it', async ({
		page,
	}) => {
		const seen = await stubMdm(page, {
			sources: DISAGREEING,
			provenance: (saved) =>
				saved
					? {
							legalName: {
								override: true,
								overriddenBy: 'admin',
								rationale: 'Checked the KvK extract',
							},
						}
					: before,
		})
		const { panel, dialog } = await openConflicts(page)

		await pickWinner(page, 'legalName', 'Acme B.V. (kvk)')
		await dialog
			.getByRole('radio', { name: 'One-off (this record only)' })
			.check({ force: true })
		await expect(
			dialog.getByRole('radio', { name: 'One-off (this record only)' }),
		).toBeChecked()
		await dialog
			.getByRole('textbox', { name: 'Rationale (optional)' })
			.fill('Checked the KvK extract')
		await dialog.getByTestId('mdm-conflict-save').click()
		await expect(dialog).toBeHidden()

		// No trust rule: one override for this object and attribute.
		expect(writes(seen)).toEqual([
			{
				method: 'POST',
				path: `/objects/survivorship/${ID}/override`,
				body: {
					attribute: 'legalName',
					value: 'Acme B.V.',
					rationale: 'Checked the KvK extract',
				},
			},
		])
		const row = panel
			.getByTestId('provenance-table')
			.locator('tbody tr', { hasText: 'legalName' })
		await expect(row).toContainText('Manual override (admin)')
		await expect(row).toContainText('Checked the KvK extract')
	})

	/**
	 * @e2e mdm-conflict-resolution-ui::save-failure-surfaces-an-error-and-keeps-the-modal-open
	 */
	test('a refused save shows the error and keeps the modal open', async ({
		page,
	}) => {
		const seen = await stubMdm(page, {
			sources: DISAGREEING,
			provenance: () => before,
			override: {
				status: 403,
				body: { error: 'You may not override this attribute' },
			},
		})
		const { dialog } = await openConflicts(page)

		await pickWinner(page, 'legalName', 'Acme BV (crm)')
		await dialog
			.getByRole('radio', { name: 'One-off (this record only)' })
			.check({ force: true })
		await dialog.getByTestId('mdm-conflict-save').click()

		await expect(
			dialog.getByText('You may not override this attribute'),
		).toBeVisible()
		await expect(dialog).toBeVisible()
		await expect(dialog.getByTestId('mdm-conflict-save')).toBeEnabled()
		// Not saved: the golden record is not read again.
		const goldenReads = seen.filter(
			(s) =>
				s.method === 'GET'
				&& s.path === `/objects/${REGISTER.id}/${SCHEMA.id}/${ID}`,
		)
		expect(goldenReads).toHaveLength(1)
	})

	/**
	 * @e2e mdm-conflict-resolution-ui::no-conflicts-renders-an-empty-state
	 */
	test('sources that agree, or stand alone, give the empty state and no save', async ({
		page,
	}) => {
		await stubMdm(page, {
			sources: [
				{
					sourceSystem: 'crm',
					values: { legalName: 'Acme BV', email: 'info@acme.test' },
				},
				{
					sourceSystem: 'kvk',
					values: { legalName: 'Acme BV', phone: '010 123 4567' },
				},
			],
			provenance: () => before,
		})
		const { dialog } = await openConflicts(page)

		await expect(dialog.getByText('No conflicts to resolve')).toBeVisible()
		await expect(dialog.getByTestId('conflict-row')).toHaveCount(0)
		await expect(dialog.getByTestId('mdm-conflict-save')).toHaveCount(0)
	})
})
