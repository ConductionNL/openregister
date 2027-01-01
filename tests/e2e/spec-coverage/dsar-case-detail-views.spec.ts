/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The DSAR case detail on the GDPR / AVG page, driven in a real browser
 * (openspec/specs/dsar-case-detail-actions/spec.md): the deadline and
 * escalation display, the lifecycle controls and the regulator-reference
 * guard on finalising a denial.
 *
 * Hermetic: the case list, the case, the policy pack and the two writes the
 * detail makes here (PATCH the case, POST a transition) are answered by
 * `page.route()`; the stubbed case moves to the state the server would
 * return, and each test asserts the request bodies and what the detail shows
 * after. Nothing reaches the database. The older workflows/dsar-cases.spec.ts
 * guards its asserts on seeded data and is not admitted; this file has no
 * such guard.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

const APP = '/index.php/apps/openregister'
const API = `${APP}/api/v1`
const CASES = '/objects/data-subject-requests/dataSubjectRequest'
const PACKS = '/objects/dsar-policy-packs/dsarPolicyPack'

const PACK = {
	jurisdiction: 'default',
	statusLabels: {
		received: 'Ontvangen',
		verifying: 'In verificatie',
		'denial-drafted': 'Weigering opgesteld',
		refused: 'Geweigerd',
	},
	escalationTiers: [
		{ tier: 'Herinnering' },
		{ tier: 'Escalatie' },
		{ tier: 'Termijn verstreken' },
	],
	denialGrounds: [
		{
			key: 'manifestly-unfounded',
			label: 'Kennelijk ongegrond',
			citation: 'AVG art. 12 lid 5',
		},
		{
			key: 'rights-of-others',
			label: 'Rechten van anderen',
			citation: 'AVG art. 15 lid 4',
		},
	],
	templates: { denial: 'template:dsar-denial-letter-nl' },
}

type CaseRow = Record<string, unknown> & { uuid: string; status: string }

/** One request the stubs saw. */
type Seen = { method: string; path: string; body: unknown }

function json(route: Route, body: unknown, status = 200) {
	return route.fulfill({
		status,
		contentType: 'application/json',
		body: JSON.stringify(body),
	})
}

/** Serve `kase` as the only case; transitions move it to `to`, a PATCH merges. */
async function stubCase(
	page: Page,
	kase: CaseRow,
	moves: Record<string, string>,
): Promise<Seen[]> {
	const seen: Seen[] = []
	await page.route(
		(url) =>
			url.pathname.startsWith(`${API}/objects/data-subject-requests/`)
			|| url.pathname.startsWith(`${API}/objects/dsar-policy-packs/`)
			|| url.pathname.startsWith(`${API}/gdpr/cases/`),
		async (route) => {
			const request = route.request()
			const url = new URL(request.url())
			const p = url.pathname.slice(API.length)
			const method = request.method()
			const body = request.postDataJSON?.() ?? null
			seen.push({ method, path: p, body })
			if (method === 'GET' && p === PACKS)
				return json(route, { results: [PACK] })
			if (method === 'GET' && p === CASES)
				return json(route, { results: [kase], total: 1 })
			if (method === 'GET' && p === `${CASES}/${kase.uuid}`)
				return json(route, kase)
			if (method === 'PATCH' && p === `${CASES}/${kase.uuid}`) {
				Object.assign(kase, body)
				return json(route, kase)
			}
			if (method === 'POST' && p === `/gdpr/cases/${kase.uuid}/transition`) {
				const to = moves[(body as { action: string }).action]
				if (!to) return json(route, { error: 'Transition refused' }, 409)
				kase.status = to
				return json(route, kase)
			}
			return route.continue()
		},
	)
	return seen
}

const writes = (seen: Seen[]) => seen.filter((s) => s.method !== 'GET')

/** Open the GDPR page, its Cases tab and the one case. */
async function openCase(page: Page, subjectId: string) {
	await page.goto(`${APP}/avg`, { waitUntil: 'domcontentloaded' })
	await page
		.locator('.avgTabBar')
		.getByRole('button', { name: 'Cases' })
		.click({ timeout: 30_000 })
	const row = page.locator('tr', { hasText: subjectId })
	await row.getByRole('button', { name: 'Open' }).click()
	const detail = page.locator('.caseDetail')
	await expect(detail.locator('.caseDetailHeader h2')).toHaveText(subjectId)
	return detail
}

/** The value of the fact labelled `label` in the detail. */
function fact(detail: ReturnType<Page['locator']>, label: string) {
	return detail
		.locator('.caseFacts > div', {
			has: detail.page().locator('dt', { hasText: label }),
		})
		.locator('dd')
}

test.describe('dsar-case-detail-actions — the case detail', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e dsar-case-detail-actions::detail-shows-the-case-deadline-and-escalation-tier
	 * @e2e dsar-case-detail-actions::overdue-case-is-shown-as-breached
	 */
	test("an overdue case shows days overdue and the pack's breached tier, by text and icon", async ({
		page,
	}) => {
		await stubCase(
			page,
			{
				uuid: 'case-overdue',
				subjectId: 'Inzageverzoek J. de Vries',
				type: 'access',
				handler: 'admin',
				status: 'verifying',
				daysRemaining: -3,
				isOverdue: true,
				escalationTier: 'breached',
				dueAt: '2026-12-04T00:00:00Z',
			},
			{},
		)
		const detail = await openCase(page, 'Inzageverzoek J. de Vries')

		await expect(fact(detail, 'Days remaining')).toHaveText(
			'Overdue by 3 day(s)',
		)
		await expect(fact(detail, 'Handler')).toHaveText('admin')
		await expect(fact(detail, 'Effective deadline')).not.toHaveText('—')
		const tier = fact(detail, 'Escalation tier').locator('.tier')
		await expect(tier).toHaveText('Termijn verstreken')
		await expect(tier).toHaveClass(/tier-breached/)
		// Not colour alone: the tier carries an icon next to its words.
		await expect(tier.locator('svg')).toHaveCount(1)
		await expect(detail.locator('.caseDetailHeader .tier')).toHaveText(
			'Termijn verstreken',
		)
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'In verificatie',
		)
	})

	/**
	 * @e2e dsar-case-detail-actions::advancing-a-case-posts-the-declared-transition
	 * @e2e dsar-case-detail-actions::controls-follow-the-cases-current-state
	 */
	test('the controls follow the state, and a transition posts and shows the new status', async ({
		page,
	}) => {
		const seen = await stubCase(
			page,
			{
				uuid: 'case-new',
				subjectId: 'Inzageverzoek A. Bakker',
				status: 'received',
				daysRemaining: 20,
				escalationTier: 'on-track',
			},
			{ assign: 'verifying' },
		)
		const detail = await openCase(page, 'Inzageverzoek A. Bakker')

		const lifecycle = detail.locator('.caseCard', {
			has: page.getByRole('heading', { name: 'Lifecycle' }),
		})
		const controls = lifecycle.locator('.caseActionsRow button')
		// From received: the declared transitions out of it, nothing else (no
		// evidence collection, no denial yet).
		await expect(controls).toHaveText([
			'Start Verifying',
			'Start Progress',
			'Assign',
			'Fulfil',
			'Refuse',
			'Close',
		])
		await expect(fact(detail, 'Days remaining')).toHaveText(
			'20 day(s) remaining',
		)

		await lifecycle.getByRole('button', { name: 'Assign' }).click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'In verificatie',
		)
		expect(writes(seen)).toEqual([
			{
				method: 'POST',
				path: '/gdpr/cases/case-new/transition',
				body: { action: 'assign' },
			},
		])
		// From verifying, evidence collection and a denial draft open up.
		await expect(
			lifecycle.getByRole('button', { name: 'Collect Evidence' }),
		).toBeVisible()
		await expect(
			lifecycle.getByRole('button', { name: 'Draft Denial' }),
		).toBeVisible()
		await expect(
			lifecycle.getByRole('button', { name: 'Finalise Denial' }),
		).toHaveCount(0)
		await expect(lifecycle.getByRole('button', { name: 'Retain' })).toHaveCount(
			0,
		)
	})

	/**
	 * @e2e dsar-case-detail-actions::finalise-is-blocked-without-a-regulator-reference
	 * @e2e dsar-case-detail-actions::finalise-proceeds-once-the-reference-is-recorded
	 */
	test('finalising a denial waits for a regulator reference, then goes through', async ({
		page,
	}) => {
		const seen = await stubCase(
			page,
			{
				uuid: 'case-denial',
				subjectId: 'Inzageverzoek K. Smit',
				status: 'denial-drafted',
				daysRemaining: 5,
				escalationTier: 'reminder',
			},
			{ finaliseDenial: 'refused' },
		)
		const detail = await openCase(page, 'Inzageverzoek K. Smit')

		const lifecycle = detail.locator('.caseCard', {
			has: page.getByRole('heading', { name: 'Lifecycle' }),
		})
		const finalise = lifecycle.getByRole('button', { name: 'Finalise Denial' })
		await expect(finalise).toBeDisabled()
		await expect(
			lifecycle.getByText(
				'Finalising a denial is blocked until a regulator reference is recorded on the case.',
			),
		).toBeVisible()
		await expect(fact(detail, 'Regulator reference')).toHaveText('—')

		await detail
			.getByRole('textbox', { name: 'Record a regulator reference' })
			.fill('AP-2026-0042')
		await detail.getByRole('button', { name: 'Save reference' }).click()
		await expect(fact(detail, 'Regulator reference')).toHaveText('AP-2026-0042')
		await expect(finalise).toBeEnabled()
		await expect(
			lifecycle.getByText('Finalising a denial is blocked', { exact: false }),
		).toHaveCount(0)

		await finalise.click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Geweigerd',
		)
		expect(writes(seen)).toEqual([
			{
				method: 'PATCH',
				path: '/objects/data-subject-requests/dataSubjectRequest/case-denial',
				body: { regulatorReference: 'AP-2026-0042' },
			},
			{
				method: 'POST',
				path: '/gdpr/cases/case-denial/transition',
				body: { action: 'finaliseDenial' },
			},
		])
	})
})

test.describe('dsar-case-detail-actions — evidence, export and the seams', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	const kase = (): CaseRow => ({
		uuid: 'case-evidence',
		subjectId: 'Inzageverzoek P. Visser',
		status: 'evidence-collection',
		daysRemaining: 12,
		escalationTier: 'on-track',
		evidence: [{ sourceId: 'zaken/zaak-17', status: 'pending' }],
	})

	/**
	 * @e2e dsar-case-detail-actions::evidence-items-show-source-and-collection-status
	 * @e2e dsar-case-detail-actions::triggering-a-harvest-updates-item-status
	 */
	test('the evidence panel lists source and status, and a harvest shows the returned statuses', async ({
		page,
	}) => {
		const row = kase()
		const seen = await stubCase(page, row, {})
		await page.route(
			`**${API}/gdpr/cases/case-evidence/evidence`,
			async (route) => {
				seen.push({
					method: route.request().method(),
					path: '/gdpr/cases/case-evidence/evidence',
					body: null,
				})
				row.evidence = [
					{ sourceId: 'zaken/zaak-17', status: 'collected' },
					{ sourceId: 'contacten/contact-4', status: 'failed' },
				]
				return json(route, { collected: 1, failed: 1 })
			},
		)
		const detail = await openCase(page, 'Inzageverzoek P. Visser')

		const evidence = detail.locator('.caseCard', {
			has: page.getByRole('heading', { name: 'Evidence' }),
		})
		await expect(evidence.locator('tbody tr')).toHaveCount(1)
		await expect(evidence.locator('tbody tr').first().locator('td')).toHaveText([
			'zaken/zaak-17',
			'pending',
		])

		await evidence.getByRole('button', { name: 'Collect evidence' }).click()
		await expect(evidence.locator('tbody tr')).toHaveCount(2)
		await expect(evidence.locator('tbody tr').nth(0).locator('td')).toHaveText([
			'zaken/zaak-17',
			'collected',
		])
		await expect(evidence.locator('tbody tr').nth(1).locator('td')).toHaveText([
			'contacten/contact-4',
			'failed',
		])
		expect(writes(seen)).toEqual([
			{
				method: 'POST',
				path: '/gdpr/cases/case-evidence/evidence',
				body: null,
			},
		])
	})

	/**
	 * @e2e dsar-case-detail-actions::generating-a-bundle-yields-a-single-download
	 */
	test('generating the export bundle gives exactly one download of the one-time token', async ({
		page,
	}) => {
		const seen = await stubCase(page, kase(), {})
		await page.route(`**${API}/gdpr/cases/case-evidence/bundle`, (route) => {
			seen.push({
				method: route.request().method(),
				path: '/gdpr/cases/case-evidence/bundle',
				body: null,
			})
			return json(route, { downloadToken: 'one-time-token-1' })
		})
		await page.route(
			`**${API}/gdpr/cases/case-evidence/bundle/download**`,
			(route) => {
				const url = new URL(route.request().url())
				seen.push({
					method: route.request().method(),
					path: `/gdpr/cases/case-evidence/bundle/download${url.search}`,
					body: null,
				})
				return route.fulfill({
					status: 200,
					contentType: 'application/pdf',
					body: '%PDF-1.4 e2e bundle',
				})
			},
		)
		const detail = await openCase(page, 'Inzageverzoek P. Visser')

		const downloads: string[] = []
		page.on('download', (download) =>
			downloads.push(download.suggestedFilename()),
		)
		const download = page.waitForEvent('download')
		await detail.getByRole('button', { name: 'Generate export bundle' }).click()
		expect((await download).suggestedFilename()).toBe(
			'dsar-case-case-evidence.pdf',
		)
		// The detail reloads after the download; give a second download the chance to appear.
		await expect(detail.locator('.caseDetailHeader h2')).toHaveText(
			'Inzageverzoek P. Visser',
		)
		await page.waitForLoadState('domcontentloaded')
		expect(downloads).toHaveLength(1)
		const bundleCalls = seen.filter((s) =>
			s.path.startsWith('/gdpr/cases/case-evidence/bundle'),
		)
		expect(bundleCalls).toEqual([
			{ method: 'POST', path: '/gdpr/cases/case-evidence/bundle', body: null },
			{
				method: 'GET',
				path: '/gdpr/cases/case-evidence/bundle/download?token=one-time-token-1',
				body: null,
			},
		])
	})

	/**
	 * @e2e dsar-case-detail-actions::identity-verification-renders-the-real-result
	 * @e2e dsar-case-detail-actions::regulator-escalation-renders-performed-or-refused
	 */
	test('identity verification and regulator escalation show what the seam returned', async ({
		page,
	}) => {
		await stubCase(page, kase(), {})
		const answers = {
			identity: [
				{ status: 'needs-more', message: 'Upload a copy of an ID document' },
				{ status: 'verified' },
			],
			escalate: [
				{ status: 'refused', message: 'No regulator connection configured' },
				{ status: 'escalated', reference: 'AP-ESC-9' },
			],
		}
		await page.route(
			`**${API}/gdpr/cases/case-evidence/verify-identity`,
			(route) => json(route, answers.identity.shift()),
		)
		await page.route(`**${API}/gdpr/cases/case-evidence/escalate`, (route) =>
			json(route, answers.escalate.shift()),
		)
		const detail = await openCase(page, 'Inzageverzoek P. Visser')
		const card = detail.locator('.caseCard', {
			has: page.getByRole('heading', { name: 'Export & escalation' }),
		})

		await card.getByRole('button', { name: 'Verify identity' }).click()
		await expect(
			card.getByText(
				'Identity verification: needs-more — Upload a copy of an ID document',
			),
		).toBeVisible()
		await card.getByRole('button', { name: 'Verify identity' }).click()
		await expect(
			card.getByText('Identity verification: verified', { exact: true }),
		).toBeVisible()

		await card.getByRole('button', { name: 'Escalate to regulator' }).click()
		await expect(
			card.getByText(
				'Regulator escalation: refused — No regulator connection configured',
			),
		).toBeVisible()
		await card.getByRole('button', { name: 'Escalate to regulator' }).click()
		await expect(
			card.getByText('Regulator escalation: escalated — AP-ESC-9'),
		).toBeVisible()
	})
})

test.describe('dsar-case-detail-actions — denial composer and redaction', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e dsar-case-detail-actions::ground-options-come-from-the-pack-with-label-and-citation
	 * @e2e dsar-case-detail-actions::selecting-a-ground-records-it-on-the-case
	 * @e2e dsar-case-detail-actions::a-denial-letter-is-rendered-from-a-template-reference
	 */
	test("the composer offers the pack's grounds with citation and template, and drafting records the ground", async ({
		page,
	}) => {
		const seen = await stubCase(
			page,
			{
				uuid: 'case-compose',
				subjectId: 'Inzageverzoek L. Mulder',
				status: 'verifying',
				daysRemaining: 9,
				escalationTier: 'on-track',
			},
			{ draftDenial: 'denial-drafted' },
		)
		const detail = await openCase(page, 'Inzageverzoek L. Mulder')

		await detail.getByRole('button', { name: 'Compose denial' }).click()
		const dialog = page.getByRole('dialog', { name: 'Compose denial' })
		await expect(dialog).toBeVisible()
		await expect(dialog.locator('.denialTemplate code')).toHaveText(
			'template:dsar-denial-letter-nl',
		)
		const submit = dialog.getByRole('button', { name: 'Draft denial' })
		await expect(submit).toBeDisabled()

		await dialog.getByRole('combobox', { name: 'Denial ground' }).click()
		const options = page.getByRole('option')
		await expect(options).toHaveCount(2)
		await expect(options.nth(0)).toContainText('Kennelijk ongegrond')
		await expect(options.nth(1)).toContainText('Rechten van anderen')
		await options.filter({ hasText: 'Rechten van anderen' }).click()
		await expect(dialog.locator('.denialCitation')).toContainText(
			'AVG art. 15 lid 4',
		)

		await submit.click()
		await expect(dialog).toBeHidden()
		expect(writes(seen)).toEqual([
			{
				method: 'PATCH',
				path: '/objects/data-subject-requests/dataSubjectRequest/case-compose',
				body: { denialGround: 'rights-of-others' },
			},
			{
				method: 'POST',
				path: '/gdpr/cases/case-compose/transition',
				body: { action: 'draftDenial' },
			},
		])
		await expect(fact(detail, 'Recorded ground')).toHaveText(
			'Rechten van anderen',
		)
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Weigering opgesteld',
		)
	})

	/**
	 * @e2e dsar-case-detail-actions::applying-a-redaction-records-it-on-the-case
	 */
	test('a field-level redaction with a ground is posted and listed on the case', async ({
		page,
	}) => {
		const row: CaseRow = {
			uuid: 'case-redact',
			subjectId: 'Inzageverzoek M. de Boer',
			status: 'in-progress',
			daysRemaining: 15,
			escalationTier: 'on-track',
		}
		const seen = await stubCase(page, row, {})
		await page.route(
			`**${API}/gdpr/cases/case-redact/redactions`,
			async (route) => {
				const body = route.request().postDataJSON()
				seen.push({
					method: route.request().method(),
					path: '/gdpr/cases/case-redact/redactions',
					body,
				})
				row.redactions = [{ field: body.field, ground: body.ground }]
				return json(route, { recorded: true }, 201)
			},
		)
		const detail = await openCase(page, 'Inzageverzoek M. de Boer')
		const card = detail.locator('.caseCard', {
			has: page.getByRole('heading', { name: 'Redactions' }),
		})
		await expect(card.getByText('No redactions applied.')).toBeVisible()

		await card.getByRole('button', { name: 'Apply redaction' }).click()
		const dialog = page.getByRole('dialog', { name: 'Apply redaction' })
		const submit = dialog.getByRole('button', { name: 'Apply redaction' })
		await dialog
			.getByRole('textbox', { name: 'Field to redact *' })
			.fill('burgerservicenummer')
		await expect(submit).toBeDisabled()
		await dialog.getByRole('combobox', { name: 'Redaction ground' }).click()
		await page
			.getByRole('option')
			.filter({ hasText: 'Rechten van anderen' })
			.click()
		await submit.click()
		await expect(dialog).toBeHidden()

		expect(writes(seen)).toEqual([
			{
				method: 'POST',
				path: '/gdpr/cases/case-redact/redactions',
				body: {
					field: 'burgerservicenummer',
					after: '',
					ground: 'rights-of-others',
				},
			},
		])
		await expect(card.locator('tbody tr').first().locator('td')).toHaveText([
			'burgerservicenummer',
			'Rechten van anderen',
		])
	})
})
