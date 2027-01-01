/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { failedTransfer } from './transferResult.js'

describe('failedTransfer', () => {
	it('reports the error message as the one error of a failed transfer', () => {
		expect(
			failedTransfer(
				new Error('Target register is locked'),
				'Transfer failed',
			),
		).toEqual({ success: false, errors: ['Target register is locked'] })
	})

	it('falls back to the given text when the error has no message', () => {
		expect(failedTransfer({}, 'Transfer failed')).toEqual({
			success: false,
			errors: ['Transfer failed'],
		})
	})
})
