/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LINKING AN EXISTING MAIL TO A RECORD (integration-email).
 *
 * A record's Integrations widget has an Emails tab (CnEmailTab). A message
 * already in the user's Nextcloud Mail inbox is linked through the tab's
 * "Link existing email" picker (account, mailbox, message). The test proves:
 *
 * - the picker posts the chosen account and message to the record's emails
 *   endpoint, and the row (subject + sender, read from Mail at link time)
 *   appears in the tab without a reload and survives one;
 * - "Unlink mail" removes the row while the message stays in Mail: the
 *   picker still lists it in the same inbox;
 * - with Mail disabled the record has no Emails tab at all.
 *
 * Needs the Mail app and its cache fixture (tests/e2e/ci/seed.sh installs
 * Mail and runs fixtures/mail-cache.php: admin's account "Gemeente e2e" with
 * three messages in its INBOX). There is no IMAP server; the picker and the
 * link endpoint read Mail's cache tables, which is what the fixture fills.
 *
 * SELF-CLEANING: the object, register and schema are removed; Mail is
 * re-enabled even when the disabled-Mail test fails.
 */
import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

const ACCOUNT = 'Gemeente e2e'
const SUBJECT = 'Aanvullende stukken bezwaar Westervaart'
const SENDER = 'j.devries@burger.example'
const OTHER_SUBJECT = 'Planning hoorzitting'

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
let schemaId = ''
let schemaSlug = ''
let uuid = ''

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** Open the record and its Integrations tab; return the Integrations tab. */
async function openIntegrations(page: Page): Promise<Locator> {
	await page.goto(`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${uuid}`, { waitUntil: 'domcontentloaded' })
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
	await expect(integrations, 'no Integrations tab on the object detail page').toBeVisible({ timeout: 30_000 })
	await expect(async () => {
		await clearDialogs(page)
		await integrations.click()
		await expect(integrations).toHaveAttribute('aria-selected', 'true', { timeout: 2_000 })
		await expect(page.locator('[data-testid^="cn-integration-widget-tab-"]').first()).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
	return integrations
}

/** Open the record's Emails tab; return the panel. */
async function openEmails(page: Page): Promise<Locator> {
	await openIntegrations(page)
	const panel = page.locator('.cn-integration-widget__panel .cn-email-tab')
	await expect(async () => {
		await clearDialogs(page)
		await page.getByTestId('cn-integration-widget-tab-email').click({ timeout: 5_000 })
		await expect(panel).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
	await expect(panel.locator('.cn-sidebar-tab__loading')).toHaveCount(0, { timeout: 15_000 })
	return panel
}

/** The message rows of the Emails panel. */
function rows(panel: Locator): Locator {
	return panel.locator('.cn-email-tab__item')
}

/** Open the picker and walk to the INBOX of the fixture account; return the dialog. */
async function pickerAtInbox(page: Page, panel: Locator): Promise<Locator> {
	await panel.getByRole('button', { name: 'Link existing email' }).click()
	const picker = page.getByTestId('cn-email-picker')
	await expect(picker).toBeVisible()
	await picker.getByRole('button', { name: new RegExp(ACCOUNT) }).click()
	await picker.getByRole('button', { name: /^INBOX/ }).click()
	await expect(picker.locator('.cn-email-picker__list--messages')).toBeVisible({ timeout: 15_000 })
	return picker
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('linking an existing mail to a record', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const apps = await api.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json')
		const enabled: string[] = apps.ok() ? (await apps.json()).ocs?.data?.apps ?? [] : []
		expect(enabled, 'the Mail app must be enabled (tests/e2e/ci/seed.sh)').toContain('mail')

		const schema = await api.post(`${API}/schemas`, {
			data: { title: `Bezwaar ${RUN}`, slug: `bezwaar-email-${RUN}`, properties: { titel: { type: 'string' } } },
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: { title: `Email ${RUN}`, slug: `email-${RUN}`, schemas: [Number(schemaId)] },
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const object = await api.post(`${API}/objects/${registerSlug}/${schemaSlug}`, { data: { titel: 'Bezwaar Westervaart' } })
		expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
		const body = await object.json()
		uuid = body.id ?? body['@self']?.id
	})

	test.afterAll(async () => {
		await api.post('/ocs/v1.php/cloud/apps/mail').catch(() => {})
		if (uuid) {
			await api.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`).catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api.dispose()
	})

	// @spec openspec/specs/integration-email/spec.md#scenario-link-an-existing-email-via-picker
	test('a message picked from the inbox is linked with its subject and sender, without a reload', async ({ page }) => {
		const panel = await openEmails(page)
		await expect(rows(panel)).toHaveCount(0)
		await expect(panel).toContainText('No linked emails yet')

		const picker = await pickerAtInbox(page, panel)
		const messages = picker.locator('.cn-email-picker__list--messages .cn-email-picker__row')
		await expect(messages).toHaveCount(3)
		await expect(messages.filter({ hasText: SUBJECT })).toContainText(SENDER)

		await messages.filter({ hasText: SUBJECT }).getByRole('button').click()
		const posted = page.waitForRequest((r) => r.method() === 'POST' && r.url().includes(`/objects/${registerSlug}/${schemaSlug}/${uuid}/emails`))
		let documentLoads = 0
		page.on('load', () => { documentLoads++ })
		await picker.getByRole('button', { name: 'Link message' }).click()

		const body = (await posted).postDataJSON()
		expect(Number(body.mailAccountId), 'the picker posts the chosen Mail account').toBeGreaterThan(0)
		expect(Number(body.messageId), 'the picker posts the chosen Mail message').toBeGreaterThan(0)

		await expect(picker).toBeHidden()
		await expect(rows(panel)).toHaveCount(1, { timeout: 15_000 })
		await expect(rows(panel).first()).toContainText(SUBJECT)
		await expect(rows(panel).first()).toContainText(SENDER)
		await expect(rows(panel).filter({ hasText: OTHER_SUBJECT })).toHaveCount(0)
		expect(documentLoads, 'the row appears without a page reload').toBe(0)

		const reloaded = await openEmails(page)
		await expect(rows(reloaded)).toHaveCount(1)
		await expect(rows(reloaded).first()).toContainText(SUBJECT)
		await expect(rows(reloaded).first()).toContainText(SENDER)
	})

	// @spec openspec/specs/integration-email/spec.md#scenario-unlink-preserves-the-email
	test('unlinking removes the row and leaves the message in Mail', async ({ page }) => {
		const panel = await openEmails(page)
		await expect(rows(panel)).toHaveCount(1)

		await rows(panel).first().getByRole('button', { name: 'More actions for this mail' }).click()
		await page.getByRole('menuitem', { name: 'Unlink mail' }).click()
		await expect(rows(panel)).toHaveCount(0, { timeout: 15_000 })
		await expect(panel).toContainText('No linked emails yet')

		// The message itself is still in the inbox Mail holds.
		const picker = await pickerAtInbox(page, panel)
		const messages = picker.locator('.cn-email-picker__list--messages .cn-email-picker__row')
		await expect(messages).toHaveCount(3)
		await expect(messages.filter({ hasText: SUBJECT })).toContainText(SENDER)
		await picker.getByRole('button', { name: 'Cancel' }).click()

		const reloaded = await openEmails(page)
		await expect(rows(reloaded)).toHaveCount(0)
	})

	// @spec openspec/specs/integration-email/spec.md#scenario-provider-hidden-when-mail-is-missing
	test('without the Mail app the record has no Emails tab', async ({ page }) => {
		await openIntegrations(page)
		await expect(page.getByTestId('cn-integration-widget-tab-email')).toBeVisible()

		const disabled = await api.delete('/ocs/v1.php/cloud/apps/mail')
		expect(disabled.ok(), `disable mail: ${disabled.status()}`).toBeTruthy()
		try {
			await openIntegrations(page)
			await expect(page.locator('[data-testid^="cn-integration-widget-tab-"]').first()).toBeVisible()
			await expect(page.getByTestId('cn-integration-widget-tab-email')).toHaveCount(0)
		} finally {
			const enabled = await api.post('/ocs/v1.php/cloud/apps/mail')
			expect(enabled.ok(), `re-enable mail: ${enabled.status()}`).toBeTruthy()
		}

		await openIntegrations(page)
		await expect(page.getByTestId('cn-integration-widget-tab-email')).toBeVisible()
	})
})
