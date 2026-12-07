/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The DSAR case detail on the GDPR / AVG page, driven in a real browser
 * (openspec/specs/dsar-case-detail-actions/spec.md): the deadline and
 * escalation display, the lifecycle controls and the regulator-reference
 * guard on finalising a denial.
 *
 * Hermetic: the case list, the case, the policy pack and the two writes the
 * detail makes here (PUT the case, POST a transition) are answered by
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
	statusLabels: { received: 'Ontvangen', verifying: 'In verificatie', 'denial-drafted': 'Weigering opgesteld', refused: 'Geweigerd' },
	escalationTiers: [{ tier: 'Herinnering' }, { tier: 'Escalatie' }, { tier: 'Termijn verstreken' }],
}

type CaseRow = Record<string, unknown> & { uuid: string, status: string }

/** One request the stubs saw. */
type Seen = { method: string, path: string, body: unknown }

function json(route: Route, body: unknown, status = 200) {
	return route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) })
}

/** Serve `kase` as the only case; transitions move it to `to`, a PUT merges. */
async function stubCase(page: Page, kase: CaseRow, moves: Record<string, string>): Promise<Seen[]> {
	const seen: Seen[] = []
	await page.route((url) => url.pathname.startsWith(`${API}/objects/data-subject-requests/`)
		|| url.pathname.startsWith(`${API}/objects/dsar-policy-packs/`)
		|| url.pathname.startsWith(`${API}/gdpr/cases/`), async (route) => {
		const request = route.request()
		const url = new URL(request.url())
		const p = url.pathname.slice(API.length)
		const method = request.method()
		const body = request.postDataJSON?.() ?? null
		seen.push({ method, path: p, body })
		if (method === 'GET' && p === PACKS) return json(route, { results: [PACK] })
		if (method === 'GET' && p === CASES) return json(route, { results: [kase], total: 1 })
		if (method === 'GET' && p === `${CASES}/${kase.uuid}`) return json(route, kase)
		if (method === 'PUT' && p === `${CASES}/${kase.uuid}`) {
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
	})
	return seen
}

const writes = (seen: Seen[]) => seen.filter((s) => s.method !== 'GET')

/** Open the GDPR page, its Cases tab and the one case. */
async function openCase(page: Page, subjectId: string) {
	await page.goto(`${APP}/avg`, { waitUntil: 'domcontentloaded' })
	await page.locator('.avgTabBar').getByRole('button', { name: 'Cases' }).click({ timeout: 30_000 })
	const row = page.locator('tr', { hasText: subjectId })
	await row.getByRole('button', { name: 'Open' }).click()
	const detail = page.locator('.caseDetail')
	await expect(detail.locator('.caseDetailHeader h2')).toHaveText(subjectId)
	return detail
}

/** The value of the fact labelled `label` in the detail. */
function fact(detail: ReturnType<Page['locator']>, label: string) {
	return detail.locator('.caseFacts > div', { has: detail.page().locator('dt', { hasText: label }) }).locator('dd')
}

test.describe('dsar-case-detail-actions — the case detail', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	/**
	 * @e2e dsar-case-detail-actions::detail-shows-the-case-deadline-and-escalation-tier
	 * @e2e dsar-case-detail-actions::overdue-case-is-shown-as-breached
	 */
	test('an overdue case shows days overdue and the pack\'s breached tier, by text and icon', async ({ page }) => {
		await stubCase(page, {
			uuid: 'case-overdue',
			subjectId: 'Inzageverzoek J. de Vries',
			type: 'access',
			handler: 'admin',
			status: 'verifying',
			daysRemaining: -3,
			isOverdue: true,
			escalationTier: 'breached',
			dueAt: '2026-12-04T00:00:00Z',
		}, {})
		const detail = await openCase(page, 'Inzageverzoek J. de Vries')

		await expect(fact(detail, 'Days remaining')).toHaveText('Overdue by 3 day(s)')
		await expect(fact(detail, 'Handler')).toHaveText('admin')
		await expect(fact(detail, 'Effective deadline')).not.toHaveText('—')
		const tier = fact(detail, 'Escalation tier').locator('.tier')
		await expect(tier).toHaveText('Termijn verstreken')
		await expect(tier).toHaveClass(/tier-breached/)
		// Not colour alone: the tier carries an icon next to its words.
		await expect(tier.locator('svg')).toHaveCount(1)
		await expect(detail.locator('.caseDetailHeader .tier')).toHaveText('Termijn verstreken')
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText('In verificatie')
	})

	/**
	 * @e2e dsar-case-detail-actions::advancing-a-case-posts-the-declared-transition
	 * @e2e dsar-case-detail-actions::controls-follow-the-cases-current-state
	 */
	test('the controls follow the state, and a transition posts and shows the new status', async ({ page }) => {
		const seen = await stubCase(page, {
			uuid: 'case-new',
			subjectId: 'Inzageverzoek A. Bakker',
			status: 'received',
			daysRemaining: 20,
			escalationTier: 'on-track',
		}, { assign: 'verifying' })
		const detail = await openCase(page, 'Inzageverzoek A. Bakker')

		const lifecycle = detail.locator('.caseCard', { has: page.getByRole('heading', { name: 'Lifecycle' }) })
		const controls = lifecycle.locator('.caseActionsRow button')
		// From received: the declared transitions out of it, nothing else (no
		// evidence collection, no denial yet).
		await expect(controls).toHaveText(['Start Verifying', 'Start Progress', 'Assign', 'Fulfil', 'Refuse', 'Close'])
		await expect(fact(detail, 'Days remaining')).toHaveText('20 day(s) remaining')

		await lifecycle.getByRole('button', { name: 'Assign' }).click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText('In verificatie')
		expect(writes(seen)).toEqual([{ method: 'POST', path: '/gdpr/cases/case-new/transition', body: { action: 'assign' } }])
		// From verifying, evidence collection and a denial draft open up.
		await expect(lifecycle.getByRole('button', { name: 'Collect Evidence' })).toBeVisible()
		await expect(lifecycle.getByRole('button', { name: 'Draft Denial' })).toBeVisible()
		await expect(lifecycle.getByRole('button', { name: 'Finalise Denial' })).toHaveCount(0)
		await expect(lifecycle.getByRole('button', { name: 'Retain' })).toHaveCount(0)
	})

	/**
	 * @e2e dsar-case-detail-actions::finalise-is-blocked-without-a-regulator-reference
	 * @e2e dsar-case-detail-actions::finalise-proceeds-once-the-reference-is-recorded
	 */
	test('finalising a denial waits for a regulator reference, then goes through', async ({ page }) => {
		const seen = await stubCase(page, {
			uuid: 'case-denial',
			subjectId: 'Inzageverzoek K. Smit',
			status: 'denial-drafted',
			daysRemaining: 5,
			escalationTier: 'reminder',
		}, { finaliseDenial: 'refused' })
		const detail = await openCase(page, 'Inzageverzoek K. Smit')

		const lifecycle = detail.locator('.caseCard', { has: page.getByRole('heading', { name: 'Lifecycle' }) })
		const finalise = lifecycle.getByRole('button', { name: 'Finalise Denial' })
		await expect(finalise).toBeDisabled()
		await expect(lifecycle.getByText('Finalising a denial is blocked until a regulator reference is recorded on the case.')).toBeVisible()
		await expect(fact(detail, 'Regulator reference')).toHaveText('—')

		await detail.getByRole('textbox', { name: 'Record a regulator reference' }).fill('AP-2026-0042')
		await detail.getByRole('button', { name: 'Save reference' }).click()
		await expect(fact(detail, 'Regulator reference')).toHaveText('AP-2026-0042')
		await expect(finalise).toBeEnabled()
		await expect(lifecycle.getByText('Finalising a denial is blocked', { exact: false })).toHaveCount(0)

		await finalise.click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText('Geweigerd')
		expect(writes(seen)).toEqual([
			{ method: 'PUT', path: '/objects/data-subject-requests/dataSubjectRequest/case-denial', body: { regulatorReference: 'AP-2026-0042' } },
			{ method: 'POST', path: '/gdpr/cases/case-denial/transition', body: { action: 'finaliseDenial' } },
		])
	})
})
