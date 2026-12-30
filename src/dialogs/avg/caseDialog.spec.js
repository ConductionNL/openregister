/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { caseDialogProps, groundOptions } from './caseDialog.js'

jest.mock('../../store/modules/avg.js', () => ({
	resolveGroundOptions: (pack) =>
		pack ? pack.denialGrounds.map((g) => g.key) : [],
}))

describe('caseDialog', () => {
	it('takes a required case id and an optional pack', () => {
		expect(caseDialogProps.caseId).toEqual({ type: String, required: true })
		expect(caseDialogProps.pack).toEqual({ type: Object, default: null })
	})

	it('resolves the denial grounds of the dialog pack', () => {
		expect(
			groundOptions.call({ pack: { denialGrounds: [{ key: 'art-15-4' }] } }),
		).toEqual(['art-15-4'])
		expect(groundOptions.call({ pack: null })).toEqual([])
	})
})
