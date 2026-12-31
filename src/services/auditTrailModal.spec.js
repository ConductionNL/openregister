/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { auditTrailStore, navigationStore } from '../store/store.js'
import mixin from './auditTrailModal.js'

jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('../store/store.js', () => ({
	auditTrailStore: { auditTrailItem: null },
	navigationStore: { setDialog: jest.fn() },
}))

const { hasChanges } = mixin.computed
const { closeDialog, formatChanges, formatDate, copyChanges } = mixin.methods
const ctx = { t: (app, text) => text, formatChanges }

describe('auditTrailModal', () => {
	beforeEach(() => {
		jest.clearAllMocks()
		auditTrailStore.auditTrailItem = null
	})

	it.each([
		[undefined, false],
		[null, false],
		[[], false],
		[{}, false],
		['', false],
		[[1], true],
		[{ a: 1 }, true],
		['x', true],
	])('hasChanges for %j is %s', (changed, expected) => {
		auditTrailStore.auditTrailItem = { changed }
		expect(hasChanges()).toBe(expected)
	})

	it('has no changes while no trail item is open', () => {
		expect(hasChanges()).toBe(false)
	})

	it('closes the dialog through the navigation store', () => {
		closeDialog()
		expect(navigationStore.setDialog).toHaveBeenCalledWith(false)
	})

	it('shows a dash for a missing date and a locale string otherwise', () => {
		expect(formatDate('')).toBe('-')
		expect(formatDate(null)).toBe('-')
		expect(formatDate('2026-01-02T03:04:05Z')).toBe(
			new Date('2026-01-02T03:04:05Z').toLocaleString(),
		)
	})

	it('pretty-prints a JSON string, keeps other text, and prints objects indented', () => {
		expect(formatChanges('{"a":1}')).toBe('{\n  "a": 1\n}')
		expect(formatChanges('not json')).toBe('not json')
		expect(formatChanges({ a: [1] })).toBe(JSON.stringify({ a: [1] }, null, 2))
		expect(formatChanges(null)).toBe('')
	})

	it('falls back to String() for changes that cannot be serialised', () => {
		const circular = {}
		circular.self = circular
		expect(formatChanges(circular)).toBe('[object Object]')
	})

	it('copies the formatted changes and says so', async () => {
		const writeText = jest.fn().mockResolvedValue()
		Object.assign(navigator, { clipboard: { writeText } })
		auditTrailStore.auditTrailItem = { changed: { a: 1 } }
		await copyChanges.call(ctx)
		expect(writeText).toHaveBeenCalledWith('{\n  "a": 1\n}')
		expect(showSuccess).toHaveBeenCalledWith('Changes copied to clipboard')
		expect(showError).not.toHaveBeenCalled()
	})

	it('says so when the clipboard refuses', async () => {
		Object.assign(navigator, {
			clipboard: { writeText: jest.fn().mockRejectedValue(new Error('no')) },
		})
		auditTrailStore.auditTrailItem = { changed: { a: 1 } }
		await copyChanges.call(ctx)
		expect(showError).toHaveBeenCalledWith('Failed to copy changes')
		expect(showSuccess).not.toHaveBeenCalled()
	})
})
