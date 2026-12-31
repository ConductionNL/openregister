/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	bulkDialog,
	BulkSelectionDialog,
	reviewStateOf,
	runBulkAction,
} from './bulkDialog.js'
import * as selection from './bulkSelection.js'

jest.mock('./BulkSelectionDialog.vue', () => ({ name: 'BulkSelectionDialog' }))

describe('bulkDialog', () => {
	it('re-exports the dialog frame and the shared helpers', () => {
		expect(BulkSelectionDialog.name).toBe('BulkSelectionDialog')
		expect(reviewStateOf).toBe(selection.reviewStateOf)
		expect(runBulkAction).toBe(selection.runBulkAction)
	})

	it('builds a dialog mixin from the shared data, lifecycle and methods', () => {
		const mixin = bulkDialog('restoreMultiple')
		expect(mixin.data).toBe(selection.bulkDialogData)
		const lifecycle = selection.bulkDialogLifecycle('restoreMultiple')
		expect(Object.keys(mixin).sort()).toEqual(
			['data', 'methods', ...Object.keys(lifecycle)].sort(),
		)
		expect(Object.keys(mixin.methods).sort()).toEqual(
			Object.keys(selection.bulkDialogMethods).sort(),
		)
		expect(mixin.methods).not.toBe(selection.bulkDialogMethods)
	})
})
