import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A data-subject request on the GDPR page's Cases tab, against the real
 * dataSubjectRequest register (no page.route stubs): the state a new request
 * starts in and the legal deadline it gets, the lifecycle buttons, and the
 * overdue flag.
 *
 * @e2e gdpr-data-subject-rights::a-new-data-subject-request-starts-in-the-received-state
 * @e2e gdpr-data-subject-rights::the-lifecycle-annotation-governs-allowed-status-transitions
 * @e2e gdpr-data-subject-rights::overdue-detection
 * @e2e dsar-policy-pack::a-denial-ground-shows-jurisdiction-wording-from-the-pack
 * @e2e gdpr-data-subject-rights::a-single-extension-adds-two-months
 * @e2e gdpr-data-subject-rights::a-handler-extends-a-cases-deadline-once
 * @e2e dsar-deadline-tracking::extension-moves-the-effective-deadline
 * @e2e dsar-deadline-tracking::days-remaining-and-overdue-reflect-the-effective-deadline
 * @e2e dsar-deadline-tracking::escalation-tier-is-derived-from-days-remaining
 * @e2e dsar-case-api::transition-endpoint-drives-the-declared-lifecycle
 * @e2e dsar-case-api::a-handler-acts-only-on-their-own-cases
 * @e2e dsar-case-lifecycle::finalise-denial-is-blocked-without-a-regulator-reference
 * @e2e dsar-case-lifecycle::finalise-denial-succeeds-once-the-reference-is-recorded
 * @e2e dsar-case-lifecycle::drafting-a-denial-does-not-require-the-reference
 * @e2e dsar-case-entity::a-denied-case-records-ground-and-regulator-reference
 *
 * The GIVEN is a request created through POST /api/v1/gdpr/cases, the door a
 * consuming app (pipelinq) uses; the page has no create button. The request
 * carries a receivedAt and NO dueAt and NO status: the received state and the
 * deadline the tab shows must come from the server. Before this change the
 * create stored no dueAt, so the tab read '—' for the deadline and no
 * request could ever turn overdue.
 *
 * Every subject is suffixed with this run's id, so the rows this file leaves
 * behind never collide with a re-run and name nobody real.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const APP = '/index.php/apps/openregister'
const RUN = Date.now().toString(36)
const DAY = 24 * 60 * 60 * 1000

let api: APIRequestContext

/** Create a request with only subject, type and receivedAt; return its uuid. */
async function createRequest(
	subjectId: string,
	receivedAt: Date,
	extra: Record<string, string> = {},
): Promise<string> {
	const response = await api.post(`${APP}/api/v1/gdpr/cases`, {
		data: {
			subjectId,
			type: 'access',
			receivedAt: receivedAt.toISOString(),
			...extra,
		},
	})
	expect(response.status(), await response.text()).toBe(201)
	const body = await response.json()
	return body?.['@self']?.id ?? body.uuid ?? body.id
}

/** Open the GDPR page on its Cases tab. */
async function openCases(page: Page) {
	await page.goto(`${APP}/avg`, { waitUntil: 'domcontentloaded' })
	await page
		.locator('.avgTabBar')
		.getByRole('button', { name: 'Cases' })
		.click({ timeout: 30_000 })
}

/** The list row of one subject. */
function row(page: Page, subjectId: string) {
	return page.locator('.avgTable tbody tr', { hasText: subjectId })
}

/** Open the detail of one subject's request. */
async function openRequest(page: Page, subjectId: string) {
	await row(page, subjectId)
		.getByRole('button', { name: 'Open', exact: true })
		.click()
	const detail = page.locator('.caseDetail')
	await expect(detail.locator('.caseDetailHeader h2')).toHaveText(subjectId)
	return detail
}

/** The value of the fact labelled `label` in the detail. */
function fact(page: Page, label: string) {
	return page
		.locator('.caseFacts > div', {
			has: page.locator('dt', { hasText: new RegExp(`^\\s*${label}\\s*$`) }),
		})
		.locator('dd')
}

test.describe('gdpr-data-subject-rights: a request on the Cases tab', () => {
	test.use({ storageState: STORAGE_STATE, actionTimeout: 15_000 })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		await api?.dispose()
	})

	test('a new request starts received, with its deadline one month after receipt', async ({
		page,
	}) => {
		const subject = `received-${RUN}@example.org`
		const receivedAt = new Date(Date.now() - 3 * DAY)
		await createRequest(subject, receivedAt)
		const dueAt = new Date(receivedAt)
		dueAt.setUTCMonth(dueAt.getUTCMonth() + 1)
		const daysLeft = Math.round((dueAt.getTime() - Date.now()) / DAY)

		await openCases(page)
		const listed = row(page, subject)
		await expect(listed.locator('.badge')).toHaveText('Received')
		// The list counts down from the stamped deadline, not '—'.
		await expect(listed).toContainText(
			new RegExp(
				`(${daysLeft - 1}|${daysLeft}|${daysLeft + 1}) day\\(s\\) left`,
			),
		)

		const detail = await openRequest(page, subject)
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Received',
		)
		const shown = await page.evaluate(
			(iso) => new Date(iso).toLocaleString(),
			dueAt.toISOString(),
		)
		await expect(fact(page, 'Effective deadline')).toHaveText(shown)
		await expect(fact(page, 'Days remaining')).toContainText('day(s) remaining')
	})

	test('a declared transition moves the request; a final state offers no way back into the work', async ({
		page,
	}) => {
		const subject = `lifecycle-${RUN}@example.org`
		// Only the case's handler (or the configured officer group) may act on
		// it (CaseAccessControl, fail closed), so the request is assigned to
		// the administrator who drives the page.
		await createRequest(subject, new Date(Date.now() - DAY), { handler: ADMIN })

		await openCases(page)
		const detail = await openRequest(page, subject)
		const actions = detail.locator('.caseActionsRow')
		await actions
			.getByRole('button', { name: 'Start Verifying', exact: true })
			.click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Verifying',
		)

		await actions.getByRole('button', { name: 'Fulfil', exact: true }).click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Fulfilled',
		)
		// From the final state none of the working transitions is offered.
		for (const name of [
			'Start Verifying',
			'Start Progress',
			'Fulfil',
			'Refuse',
			'Close',
		]) {
			await expect(
				actions.getByRole('button', { name, exact: true }),
			).toHaveCount(0)
		}

		// And the server holds it there: a reload reads the stored state.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await openCases(page)
		await expect(row(page, subject).locator('.badge')).toHaveText('Fulfilled')
	})

	test('a request past its deadline is overdue, one within it is not', async ({
		page,
	}) => {
		const late = `overdue-${RUN}@example.org`
		const fresh = `on-time-${RUN}@example.org`
		await createRequest(late, new Date(Date.now() - 45 * DAY))
		await createRequest(fresh, new Date(Date.now() - 2 * DAY))

		await openCases(page)
		await expect(row(page, late)).toContainText('Overdue')
		// A passed deadline puts the request in the breached escalation tier;
		// one well inside it is not breached.
		await expect(row(page, late).locator('.tier-breached')).toHaveCount(1)
		await expect(row(page, fresh).locator('.tier-breached')).toHaveCount(0)
		await expect(row(page, fresh)).not.toContainText('Overdue')
		await expect(row(page, fresh)).toContainText('day(s) left')

		await page.locator('.caseFilters').getByText('Overdue only').click()
		await expect(row(page, late)).toHaveCount(1)
		await expect(row(page, fresh)).toHaveCount(0)

		const detail = await openRequest(page, late)
		await expect(fact(page, 'Days remaining')).toContainText(
			/Overdue by \d+ day\(s\)/,
		)
		await expect(
			fact(page, 'Escalation tier').locator('.tier-breached'),
		).toHaveCount(1)
		await expect(detail).toBeVisible()
	})

	test('a handler moves their own request, and is refused on a request assigned to someone else', async ({
		page,
	}) => {
		const own = `own-${RUN}@example.org`
		const other = `others-${RUN}@example.org`
		await createRequest(own, new Date(Date.now() - DAY), { handler: ADMIN })
		await createRequest(other, new Date(Date.now() - DAY), {
			handler: `someone-else-${RUN}`,
		})

		await openCases(page)
		let detail = await openRequest(page, other)
		const refused = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST' && r.url().includes('/transition'),
		)
		await detail
			.locator('.caseActionsRow')
			.getByRole('button', { name: 'Start Verifying', exact: true })
			.click()
		expect((await refused).status()).toBe(403)
		await expect(
			page
				.locator('.notecard--error, .notecard.error, [class*="notecard"]')
				.filter({ hasText: 'not authorised to act on this case' }),
		).toBeVisible()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Received',
		)

		await page.reload({ waitUntil: 'domcontentloaded' })
		await openCases(page)
		await expect(row(page, other).locator('.badge')).toHaveText('Received')
		detail = await openRequest(page, own)
		await detail
			.locator('.caseActionsRow')
			.getByRole('button', { name: 'Start Verifying', exact: true })
			.click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Verifying',
		)
	})

	test('a handler extends an overdue request once by two months, and a second extension is refused', async ({
		page,
	}) => {
		const subject = `extended-${RUN}@example.org`
		const reason = 'Complex request across several systems'
		// Received 45 days ago: the one-month deadline has passed. Assigned to
		// the administrator, who may act on it (CaseAccessControl).
		const receivedAt = new Date(Date.now() - 45 * DAY)
		const uuid = await createRequest(subject, receivedAt, { handler: ADMIN })
		const dueAt = new Date(receivedAt)
		dueAt.setUTCMonth(dueAt.getUTCMonth() + 1)
		const extendedUntil = new Date(dueAt)
		extendedUntil.setUTCMonth(extendedUntil.getUTCMonth() + 2)

		await openCases(page)
		await expect(row(page, subject)).toContainText('Overdue')
		const detail = await openRequest(page, subject)
		await expect(fact(page, 'Days remaining')).toContainText(
			/Overdue by \d+ day\(s\)/,
		)

		// The action stays off until a reason is typed.
		const extend = detail.getByRole('button', {
			name: 'Extend deadline by two months',
		})
		await expect(extend).toBeDisabled()
		await detail.getByLabel('Reason for the extension').fill(reason)
		await expect(extend).toBeEnabled()
		const extended = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& r.url().includes(`/gdpr/cases/${uuid}/extend`),
		)
		await extend.click()
		expect((await extended).status()).toBe(200)

		// THEN the effective deadline is exactly two months after the base due date,
		const shown = await page.evaluate(
			(iso) => new Date(iso).toLocaleString(),
			extendedUntil.toISOString(),
		)
		await expect(fact(page, 'Effective deadline')).toHaveText(shown)
		// the reason is on the case, and the request counts against the new date: no longer overdue.
		await expect(fact(page, 'Extension reason')).toHaveText(reason)
		await expect(fact(page, 'Days remaining')).toContainText(
			/^\s*\d+ day\(s\) remaining/,
		)
		// AND no further extend action is offered.
		await expect(
			detail.getByText(
				'The deadline was extended once and cannot be extended again.',
			),
		).toBeVisible()
		await expect(extend).toHaveCount(0)

		// The server holds it: a second extension is refused with 409 and changes nothing.
		const again = await api.post(`${APP}/api/gdpr/cases/${uuid}/extend`, {
			data: { reason: 'Once more' },
		})
		expect(again.status(), await again.text()).toBe(409)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await openCases(page)
		await expect(row(page, subject)).not.toContainText('Overdue')
		await expect(row(page, subject)).toContainText('day(s) left')
		await openRequest(page, subject)
		await expect(fact(page, 'Effective deadline')).toHaveText(shown)
		await expect(fact(page, 'Extension reason')).toHaveText(reason)
	})

	test("a denial ground on a case reads its wording and citation from that case's jurisdiction pack", async ({
		page,
	}) => {
		// The seeded nl-example pack maps manifestly-unfounded to Dutch wording;
		// the default pack maps the same key to English. The case names its
		// jurisdiction, so only the Dutch label and citation may appear.
		const subject = `denial-${RUN}@example.org`
		const uuid = await createRequest(subject, new Date(Date.now() - DAY), {
			handler: ADMIN,
			jurisdiction: 'nl-example',
		})

		await openCases(page)
		const detail = await openRequest(page, subject)
		await detail
			.locator('.caseActionsRow')
			.getByRole('button', { name: 'Start Verifying', exact: true })
			.click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Verifying',
		)

		await detail.getByRole('button', { name: 'Compose denial' }).click()
		const dialog = page.getByRole('dialog', { name: 'Compose denial' })
		await dialog.getByRole('combobox', { name: 'Denial ground' }).click()
		const options = page.getByRole('option')
		await expect(options).toHaveText([
			'Kennelijk ongegrond of buitensporig verzoek',
		])
		await options.first().click()
		await expect(dialog.locator('.denialCitation')).toContainText(
			'AVG art. 12 lid 5 (illustratief)',
		)
		await expect(dialog).not.toContainText('GDPR Art 12(5)')

		await dialog.getByRole('button', { name: 'Draft denial' }).click()
		await expect(dialog).toHaveCount(0)
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Denial drafted',
		)
		await expect(fact(page, 'Recorded ground')).toHaveText(
			'Kennelijk ongegrond of buitensporig verzoek',
		)

		// Without a regulator reference the page offers no finalise, and the
		// server refuses one sent anyway: the case stays a drafted denial.
		const finalise = detail
			.locator('.caseActionsRow')
			.getByRole('button', { name: 'Finalise Denial', exact: true })
		await expect(finalise).toBeDisabled()
		await expect(
			detail.getByText(
				'Finalising a denial is blocked until a regulator reference is recorded on the case.',
			),
		).toBeVisible()
		const early = await api.post(`${APP}/api/gdpr/cases/${uuid}/transition`, {
			data: { action: 'finaliseDenial' },
		})
		expect(early.status(), await early.text()).toBeGreaterThanOrEqual(400)
		await page.reload({ waitUntil: 'domcontentloaded' })
		await openCases(page)
		await openRequest(page, subject)
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Denial drafted',
		)

		// The same one-field write records the regulator reference (it was a
		// whole-object PUT, refused as missing subjectId/type/receivedAt), and
		// only then may the denial be finalised.
		await detail
			.getByRole('textbox', { name: 'Record a regulator reference' })
			.fill(`AP-${RUN}`)
		await detail.getByRole('button', { name: 'Save reference' }).click()
		await expect(fact(page, 'Regulator reference')).toHaveText(`AP-${RUN}`)
		await detail
			.locator('.caseActionsRow')
			.getByRole('button', { name: 'Finalise Denial', exact: true })
			.click()
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Refused',
		)
		// Ground and reference stay on the refused case after a reload.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await openCases(page)
		await openRequest(page, subject)
		await expect(detail.locator('.caseDetailHeader .badge')).toHaveText(
			'Refused',
		)
		await expect(fact(page, 'Recorded ground')).toHaveText(
			'Kennelijk ongegrond of buitensporig verzoek',
		)
		await expect(fact(page, 'Regulator reference')).toHaveText(`AP-${RUN}`)
	})
})
