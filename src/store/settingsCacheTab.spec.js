/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * loadCacheStats clears the initial "unavailable" state when the server
 * answered with figures, and keeps it (with the server's reason) when the
 * server said it could not gather them. Before, the initial
 * `unavailable: true` survived every load, so the Cache tab always showed
 * "statistics unavailable" and kept Clear cache disabled. clearCache
 * accepts the server clear report, which has no success flag; before, every
 * successful clear was reported as "Failed to clear cache: Unknown error".
 */

import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useSettingsStore } from './settings.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: {
		get: jest.fn(),
		post: jest.fn(),
		put: jest.fn(),
		patch: jest.fn(),
		delete: jest.fn(),
	},
}))
jest.mock('@nextcloud/dialogs', () => ({
	__esModule: true,
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: jest.fn((app, text) => text),
	translatePlural: jest.fn((app, one) => one),
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path) => path),
}))

describe('settings store loadCacheStats', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	it('starts unavailable until the figures arrive', () => {
		expect(useSettingsStore().cacheStats.unavailable).toBe(true)
	})

	it('a successful answer makes the statistics available', async () => {
		axios.get.mockResolvedValue({
			data: {
				overview: { totalCacheEntries: 4 },
				distributed: { available: true },
			},
		})
		const store = useSettingsStore()
		await store.loadCacheStats()
		expect(store.cacheStats.unavailable).toBe(false)
		expect(store.cacheStats.errorMessage).toBe('')
		expect(store.cacheStats.overview.totalCacheEntries).toBe(4)
	})

	it('an answer carrying an error stays unavailable and keeps the reason', async () => {
		axios.get.mockResolvedValue({
			data: { error: 'Cache statistics unavailable: boom' },
		})
		const store = useSettingsStore()
		await store.loadCacheStats()
		expect(store.cacheStats.unavailable).toBe(true)
		expect(store.cacheStats.errorMessage).toBe(
			'Cache statistics unavailable: boom',
		)
	})
})

describe('settings store clearCache', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	it('the server clear report (no success flag) counts as cleared', async () => {
		const { showSuccess, showError } = jest.requireMock('@nextcloud/dialogs')
		axios.delete.mockResolvedValue({
			data: { type: 'all', results: {}, errors: [], totalCleared: 0 },
		})
		axios.get.mockResolvedValue({ data: {} })
		await useSettingsStore().clearCache()
		expect(axios.delete).toHaveBeenCalledWith(
			expect.stringContaining('settings/cache'),
			{ data: { type: 'all' } },
		)
		expect(showSuccess).toHaveBeenCalledWith('Cache cleared successfully')
		expect(showError).not.toHaveBeenCalled()
	})

	it('an explicit success: false is still a refusal', async () => {
		const { showSuccess, showError } = jest.requireMock('@nextcloud/dialogs')
		axios.delete.mockResolvedValue({
			data: { success: false, message: 'Not allowed' },
		})
		await useSettingsStore().clearCache('object')
		expect(showSuccess).not.toHaveBeenCalled()
		expect(showError).toHaveBeenCalled()
	})
})
