/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mass validate dialog on the OpenRegister admin page's General tab
 * (openspec/specs/platform-administration-modals/spec.md, the operational-task
 * requirement): while a run is in flight the dialog cannot be closed and
 * cannot start a second run; a failed run shows the server's error in the
 * results instead of a generic message.
 *
 * The mass-validate request is answered by `page.route()`, held open until the
 * test releases it, so no object on the instance is re-saved.
 */

import type { Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const ADMIN = '/index.php/settings/admin/openregister'
const VALIDATE_API =
	/\/apps\/openregister\/api\/(v1\/)?settings\/mass-validate(\?|$)/
const PREDICTION_API =
	/\/apps\/openregister\/api\/(v1\/)?settings\/mass-validate\/memory-prediction/

/**
 * Open the mass validate dialog from the General tab.
 *
 * @param page The page.
 */
async function openDialog(page: Page): Promise<void> {
	await page.route(PREDICTION_API, (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				prediction_safe: true,
				formatted: { total_predicted: '10 MB', available: '1 GB' },
				predicted_memory: 10,
				available_memory: 1000,
			}),
		}),
	)
	await page.goto(ADMIN, { waitUntil: 'domcontentloaded' })
	const open = page.getByRole('button', { name: 'Mass validate objects' })
	await expect(open).toBeEnabled({ timeout: 30_000 })
	await open.click()
	await expect(
		page.getByRole('dialog', { name: 'Mass validate objects' }),
	).toBeVisible()
}

test.describe('mass validate dialog', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1440, height: 1000 },
	})
	test.setTimeout(120_000)

	/**
	 * Start sends one run; while it is in flight the dialog shows the
	 * running state, its Close/Cancel button is disabled, Escape does not
	 * close it and Start is gone, so no second run can be fired. When the run
	 * ends, Close works again.
	 *
	 * @e2e platform-administration-modals::mass-validation-blocks-close-while-running
	 */
	test('a running validation cannot be closed or started twice', async ({
		page,
	}) => {
		const runs: Array<Record<string, unknown>> = []
		let release: (() => void) | undefined
		const held = new Promise<void>((resolve) => {
			release = resolve
		})
		await page.route(VALIDATE_API, async (route: Route) => {
			runs.push(route.request().postDataJSON())
			await held
			await route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					success: true,
					message: 'Validated 3 objects',
					stats: {
						total_objects: 3,
						processed_objects: 3,
						successful_saves: 3,
						failed_saves: 0,
						duration_seconds: 1,
					},
					errors: [],
				}),
			})
		})
		await openDialog(page)
		const dialog = page.getByRole('dialog', { name: 'Mass validate objects' })

		await dialog.getByRole('button', { name: 'Start mass validation' }).click()
		await expect(
			dialog.getByRole('heading', { name: 'Mass validating objects…' }),
		).toBeVisible()
		await expect(
			dialog.getByRole('button', { name: 'Start mass validation' }),
		).toHaveCount(0)
		await expect(
			dialog.getByRole('button', { name: 'Close' }).last(),
		).toBeDisabled()
		await page.keyboard.press('Escape')
		await expect(
			dialog,
			'Escape does not close a running validation',
		).toBeVisible()
		expect(runs).toHaveLength(1)

		release?.()
		await expect(dialog.getByText('Validated 3 objects')).toBeVisible({
			timeout: 15_000,
		})
		expect(runs).toHaveLength(1)
		const close = dialog.getByRole('button', { name: 'Close' }).last()
		await expect(close).toBeEnabled()
		await close.click()
		await expect(dialog).toBeHidden()
	})

	/**
	 * A run the server fails shows the failure in the results with the
	 * server's own error text, not a generic message, and a toast says why.
	 *
	 * @e2e platform-administration-modals::failed-mass-validation-renders-the-server-error
	 */
	test('a failed validation shows the server error in its results', async ({
		page,
	}) => {
		await page.route(VALIDATE_API, (route) =>
			route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: JSON.stringify({
					success: false,
					message: 'Schema 7 has an invalid $ref',
				}),
			}),
		)
		await openDialog(page)
		const dialog = page.getByRole('dialog', { name: 'Mass validate objects' })
		await dialog.getByRole('button', { name: 'Start mass validation' }).click()

		await expect(
			dialog.getByRole('heading', { name: 'Error details' }),
		).toBeVisible({ timeout: 15_000 })
		await expect(dialog.locator('.error-banner .error-message')).toHaveText(
			'Schema 7 has an invalid $ref',
		)
		await expect(
			page.getByText('Mass validation failed: Schema 7 has an invalid $ref', {
				exact: true,
			}),
		).toBeVisible()
		await expect(
			page.getByText('Mass validation completed successfully', {
				exact: true,
			}),
		).toHaveCount(0)
	})
})
