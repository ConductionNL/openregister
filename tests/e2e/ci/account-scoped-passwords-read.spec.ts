/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The account page's scoped app password section asks for the granted app
 * passwords and nothing else, and a refused read leaves the empty-state line
 * on screen without an error line.
 *
 * @e2e account-self-service::the-account-page-shows-the-scoped-app-password-editor
 * @e2e account-self-service::the-section-reads-only-the-granted-app-passwords
 *
 * The section mounts on `/mijn-account`. Every request the page sends to the
 * OpenRegister API while it loads is recorded; the only one allowed is
 * `GET .../api/v1/tokens/grants`. A second test makes that one request fail
 * with a 500 and asserts the empty-state paragraph shows and no
 * `.section__error` line appears.
 */

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const ACCOUNT = '/index.php/apps/openregister/mijn-account'
const GRANTS = /\/apps\/openregister\/api\/v1\/tokens\/grants(\?|$)/
const EMPTY = 'No app password carries a grant yet.'

test.describe('the scoped app password section of the account page', () => {
	test('asks only for the granted app passwords', async ({ page }) => {
		const calls: string[] = []
		page.on('request', (req) => {
			const url = new URL(req.url())
			// The page shell and bundles are not data requests; the section's
			// own reads go to the OpenRegister API (and, were it to stray, /api/user/me).
			if (!/\/(apps\/openregister\/api|api\/user\/me)\b/.test(url.pathname))
				return
			calls.push(`${req.method()} ${url.pathname}`)
		})

		await page.goto(ACCOUNT, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByRole('heading', { name: 'Scoped app passwords' }),
		).toBeVisible({ timeout: 20_000 })
		await expect(
			page.getByRole('button', { name: 'Scope an app password' }),
		).toBeVisible()
		// The account page offers only the scoped app password editor: none of
		// the personal-settings actions Nextcloud itself already provides.
		for (const name of ['Change password', 'Create new token', 'Export my data']) {
			await expect(page.getByRole('button', { name })).toHaveCount(0)
		}
		// The read has settled once the empty line or a granted row shows.
		await expect(
			page
				.locator('.tokens-section__granted, .tokens-section--scoped p')
				.first(),
		).toBeVisible({ timeout: 15_000 })
		await page.waitForLoadState('domcontentloaded').catch(() => undefined)

		// The app shell loads the register and schema lists for every page; those
		// are not the section's own reads. Anything else is.
		const SHELL = /\/api\/v1\/(registers|schemas)$/
		const sectionCalls = calls.filter(
			(c) => !/\/api\/v1\/tokens\/grants$/.test(c) && !SHELL.test(c),
		)
		expect(
			calls.some(
				(c) => c.startsWith('GET ') && /\/api\/v1\/tokens\/grants$/.test(c),
			),
			calls.join('\n'),
		).toBe(true)
		expect(
			sectionCalls,
			`unexpected requests: ${sectionCalls.join(', ')}`,
		).toEqual([])
	})

	test('a refused read shows the empty-state line and no error line', async ({
		page,
	}) => {
		await page.route(GRANTS, (route) =>
			route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: JSON.stringify({ message: 'boom' }),
			}),
		)

		await page.goto(ACCOUNT, { waitUntil: 'domcontentloaded' })
		await expect(page.getByText(EMPTY)).toBeVisible({ timeout: 20_000 })
		await expect(page.locator('.section__error')).toHaveCount(0)
		await expect(page.getByText(/boom|error|failed/i)).toHaveCount(0)
	})
})
