/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The platform administration dialogs on the OpenRegister admin page
 * (openspec/specs/platform-administration-modals/spec.md): the LLM
 * configuration dialog reads the stored settings on open and stays open when
 * a save fails; the clear-cache dialog tells the user it worked, closes, and
 * opens again idle.
 *
 * Every settings read and write these tests make is answered by
 * `page.route()`, so nothing on the instance changes: the LLM settings and the
 * caches are never really written or cleared.
 */

import type { Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const ADMIN = '/index.php/settings/admin/openregister'
const LLM_API = /\/apps\/openregister\/api\/(v1\/)?settings\/llm(\?|$)/
const CACHE_API = /\/apps\/openregister\/api\/(v1\/)?settings\/cache(\?|$)/

/** The stored LLM settings the dialog is answered with. */
const STORED_LLM = {
	enabled: true,
	embeddingProvider: 'openai',
	chatProvider: 'ollama',
	openaiConfig: {
		apiKey: '',
		model: 'text-embedding-3-small',
		organizationId: 'org-e2e-stored',
	},
	ollamaConfig: {
		url: 'http://ollama.e2e.invalid:11434',
		model: 'nomic-embed-text',
		chatModel: 'llama3',
	},
	enabledFeatures: [],
}

/** Cache statistics for the cache section, so it renders without the real cache. */
const CACHE_STATS = {
	unavailable: false,
	overview: {
		totalCacheSize: 2048,
		totalCacheEntries: 12,
		overallHitRate: 50,
		averageResponseTime: 3,
		cacheEfficiency: 50,
	},
	services: {
		object: { entries: 4, hits: 2, requests: 4, memoryUsage: 1024 },
		schema: { entries: 4, hits: 2, requests: 4, memoryUsage: 512 },
		facet: { entries: 4, hits: 2, requests: 4, memoryUsage: 512 },
	},
	performance: {
		averageHitTime: 1,
		averageMissTime: 4,
		performanceGain: 3,
		optimalHitRate: 90,
	},
	distributed: {
		type: 'local',
		backend: 'APCu',
		available: true,
		keyCount: 12,
		size: 2048,
	},
	names: {
		cache_size: 0,
		hit_rate: 0,
		hits: 0,
		misses: 0,
		warmups: 0,
		enabled: true,
	},
	lastUpdated: '2026-12-07T12:00:00Z',
}

/**
 * A toast with exactly this message. @nextcloud/dialogs 8 styles toasts with
 * CSS-module classes (no `.toast-success` / `.toast-error`), and its live
 * region repeats the text with a "Success: " / "Error: " prefix, so the exact
 * message picks the toast itself.
 *
 * @param page The page.
 * @param message The toast's message.
 */
function toast(page: Page, message: string) {
	return page.getByText(message, { exact: true })
}

/**
 * Open one tab of the OpenRegister admin page.
 *
 * @param page The page.
 * @param tab The tab id, which the page keeps in the address fragment.
 */
async function openTab(page: Page, tab: string): Promise<void> {
	await page.goto(`${ADMIN}#${tab}`, { waitUntil: 'domcontentloaded' })
}

/**
 * Open the LLM configuration dialog from the LLM section's actions menu.
 *
 * @param page The page.
 */
async function openLlmDialog(page: Page): Promise<void> {
	await page
		.locator('#section-llm')
		.getByRole('button', { name: 'Actions' })
		.click()
	await page.getByRole('menuitem', { name: 'LLM configuration' }).click()
	await expect(
		page.getByRole('dialog', { name: 'LLM configuration' }),
	).toBeVisible({ timeout: 30_000 })
}

test.describe('platform administration dialogs', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1440, height: 1000 },
	})
	test.setTimeout(120_000)

	/**
	 * Opening the dialog reads the stored settings and fills the form with
	 * them: the two providers, the OpenAI organisation and the Ollama
	 * address. The organisation field is the stored value, not the empty
	 * default, so the form was filled from the response.
	 *
	 * @e2e platform-administration-modals::llm-modal-loads-existing-settings-on-open
	 */
	test('the LLM dialog opens with the stored settings in its form', async ({
		page,
	}) => {
		const reads: Request[] = []
		await page.route(LLM_API, (route) => {
			if (route.request().method() === 'GET') {
				reads.push(route.request())
				return route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify(STORED_LLM),
				})
			}
			return route.fulfill({ status: 500, body: 'unexpected write' })
		})
		await openTab(page, 'search')
		const before = reads.length
		await openLlmDialog(page)

		const dialog = page.getByRole('dialog', { name: 'LLM configuration' })
		await expect
			.poll(() => reads.length, {
				message: 'opening the dialog reads the LLM settings',
			})
			.toBeGreaterThan(before)
		await expect(
			dialog.getByRole('heading', { name: 'OpenAI embedding configuration' }),
		).toBeVisible()
		await expect(dialog.locator('#openai-org')).toHaveValue('org-e2e-stored')
		await expect(
			dialog.getByRole('heading', { name: 'Ollama chat settings' }),
		).toBeVisible()
		await expect(dialog.locator('#ollama-chat-url')).toHaveValue(
			STORED_LLM.ollamaConfig.url,
		)
	})

	/**
	 * A save the server refuses leaves the dialog open with an error, keeps
	 * Save available, and a second Save sends the same settings again; when
	 * that one succeeds the dialog closes. Nothing claims success before.
	 *
	 * @e2e platform-administration-modals::settings-save-preserves-modal-on-backend-failure
	 */
	test('a refused LLM save keeps the dialog open with an error, and Save tries again', async ({
		page,
	}) => {
		const writes: Array<Record<string, unknown>> = []
		await page.route(LLM_API, (route) => {
			const req = route.request()
			if (req.method() === 'GET') {
				return route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify(STORED_LLM),
				})
			}
			writes.push(req.postDataJSON())
			if (writes.length === 1) {
				return route.fulfill({
					status: 500,
					contentType: 'application/json',
					body: JSON.stringify({ error: 'Settings store is read-only' }),
				})
			}
			return route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify(STORED_LLM),
			})
		})
		await openTab(page, 'search')
		await openLlmDialog(page)
		const dialog = page.getByRole('dialog', { name: 'LLM configuration' })
		await expect(dialog.locator('#openai-org')).toHaveValue('org-e2e-stored')
		await dialog.locator('#openai-org').fill('org-e2e-edited')

		const save = dialog.getByRole('button', { name: 'Save configuration' })
		await save.click()
		await expect(
			toast(page, 'Failed to save configuration: Settings store is read-only'),
		).toBeVisible({ timeout: 15_000 })
		await expect(dialog).toBeVisible()
		await expect(
			dialog.locator('#openai-org'),
			'the edit is still in the form',
		).toHaveValue('org-e2e-edited')
		await expect(save).toBeEnabled()
		await expect(
			toast(page, 'LLM configuration saved successfully'),
		).toHaveCount(0)
		expect(writes).toHaveLength(1)

		await save.click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })
		await expect(
			toast(page, 'LLM configuration saved successfully'),
		).toBeVisible()
		expect(writes).toHaveLength(2)
		expect(writes[1], 'the retry sends the same settings').toEqual(writes[0])
		expect(
			(writes[1].openaiConfig as Record<string, unknown>).organizationId,
		).toBe('org-e2e-edited')
	})

	/**
	 * Clearing the cache sends the chosen type, says it worked, and closes
	 * the dialog; opened again, it is idle (its confirm button reads "Clear
	 * cache" and can be pressed). A refusal says why and does not claim
	 * success.
	 *
	 * @e2e platform-administration-modals::clear-cache-returns-to-idle-on-success
	 */
	test('clearing the cache reports success, closes, and opens again idle', async ({
		page,
	}) => {
		const clears: Array<Record<string, unknown>> = []
		await page.route(CACHE_API, (route) => {
			const req = route.request()
			if (req.method() === 'GET') {
				return route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify(CACHE_STATS),
				})
			}
			if (req.method() === 'DELETE') {
				clears.push(req.postDataJSON())
				return clears.length === 1
					? route.fulfill({
							status: 200,
							contentType: 'application/json',
							body: JSON.stringify({
								success: true,
								message: 'Cache cleared',
							}),
						})
					: route.fulfill({
							status: 200,
							contentType: 'application/json',
							body: JSON.stringify({
								success: false,
								message: 'Distributed cache is not reachable',
							}),
						})
			}
			return route.fulfill({ status: 500, body: 'unexpected request' })
		})
		await openTab(page, 'cache')
		const open = page.getByRole('button', { name: 'Clear cache' }).first()
		await expect(open).toBeEnabled({ timeout: 30_000 })
		await open.click()

		const dialog = page.getByRole('dialog', { name: 'Clear cache' })
		await expect(dialog).toBeVisible()
		await dialog.getByText('Schema cache only').click()
		await dialog.getByRole('button', { name: 'Clear cache' }).click()

		await expect(toast(page, 'Cache cleared successfully')).toBeVisible({
			timeout: 15_000,
		})
		await expect(dialog).toBeHidden()
		expect(clears).toEqual([{ type: 'schema' }])
		await expect(toast(page, 'Cache cleared successfully')).toBeHidden({
			timeout: 20_000,
		})

		await open.click()
		await expect(dialog).toBeVisible()
		const confirm = dialog.getByRole('button', { name: 'Clear cache' })
		await expect(confirm, 'the reopened dialog is idle').toBeEnabled()
		await expect(dialog.getByRole('button', { name: 'Clearing…' })).toHaveCount(
			0,
		)

		await confirm.click()
		await expect(
			toast(page, 'Failed to clear cache: Distributed cache is not reachable'),
		).toBeVisible({ timeout: 15_000 })
		await expect(
			toast(page, 'Cache cleared successfully'),
			'a refusal claims no success',
		).toHaveCount(0)
		expect(clears).toHaveLength(2)
	})
})
