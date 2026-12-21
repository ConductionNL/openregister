/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { showError, showSuccess } from '@nextcloud/dialogs'
import { chunkBatchSizeHint, saveSettings } from './vectorizationSettings.js'

jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars ? text.replace('{error}', vars.error) : text,
}))

describe('saveSettings', () => {
	beforeEach(() => jest.clearAllMocks())

	it('saves, says it is done, closes the modal and stops saving', async () => {
		const modal = { saving: false, $emit: jest.fn() }
		let during
		const send = jest.fn(async () => {
			during = modal.saving
		})
		await saveSettings(modal, { send, done: 'Saved' })
		expect(during).toBe(true)
		expect(showSuccess).toHaveBeenCalledWith('Saved')
		expect(modal.$emit).toHaveBeenCalledWith('closing')
		expect(modal.saving).toBe(false)
	})

	it('keeps the modal open and shows the server error when saving fails', async () => {
		const modal = { saving: false, $emit: jest.fn() }
		const send = jest
			.fn()
			.mockRejectedValue({
				response: { data: { error: 'quota' } },
				message: 'x',
			})
		await saveSettings(modal, { send, done: 'Saved' })
		expect(showError).toHaveBeenCalledWith('Failed to save configuration: quota')
		expect(showSuccess).not.toHaveBeenCalled()
		expect(modal.$emit).not.toHaveBeenCalled()
		expect(modal.saving).toBe(false)
	})

	it('falls back to the error message when the server gives none', async () => {
		const modal = { saving: false, $emit: jest.fn() }
		await saveSettings(modal, {
			send: jest.fn().mockRejectedValue(new Error('offline')),
			done: 'Saved',
		})
		expect(showError).toHaveBeenCalledWith(
			'Failed to save configuration: offline',
		)
	})
})

describe('chunkBatchSizeHint', () => {
	it('recommends 10-50 chunks per call', () => {
		expect(chunkBatchSizeHint()).toContain('Recommended: 10-50.')
	})
})
