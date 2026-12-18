/**
 * The settings store's object settings actions: the read FileConfiguration
 * uses on load and the save that changes one key without resetting the rest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useSettingsStore } from './settings.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), patch: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({
	__esModule: true,
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))

beforeEach(() => {
	setActivePinia(createPinia())
	axios.get.mockReset()
	axios.patch.mockReset()
	jest.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
	console.error.mockRestore()
})

describe('settings store object settings', () => {
	it('reads the stored object settings from the data envelope', async () => {
		axios.get.mockResolvedValue({
			data: {
				success: true,
				data: { objectExtractionMode: 'cron', batchSize: 5 },
			},
		})

		const settings = await useSettingsStore().getObjectSettings()

		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/settings/objects',
		)
		expect(settings).toEqual({ objectExtractionMode: 'cron', batchSize: 5 })
	})

	it('answers null when the read fails', async () => {
		axios.get.mockRejectedValue(new Error('down'))

		await expect(useSettingsStore().getObjectSettings()).resolves.toBeNull()
	})

	it('saves a change over the stored settings, so the other keys keep their value', async () => {
		axios.get.mockResolvedValue({
			data: {
				success: true,
				data: {
					objectExtractionMode: 'background',
					vectorizationEnabled: true,
					batchSize: 5,
				},
			},
		})
		axios.patch.mockResolvedValue({ data: { success: true } })

		await useSettingsStore().saveObjectSettings({
			objectExtractionMode: 'manual',
		})

		expect(axios.patch).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/settings/objects/vectorize',
			{
				objectExtractionMode: 'manual',
				vectorizationEnabled: true,
				batchSize: 5,
			},
		)
	})

	it('lets a failed save reach the caller', async () => {
		axios.get.mockResolvedValue({ data: { data: {} } })
		axios.patch.mockRejectedValue(new Error('refused'))

		await expect(
			useSettingsStore().saveObjectSettings({ objectExtractionMode: 'cron' }),
		).rejects.toThrow('refused')
	})
})
