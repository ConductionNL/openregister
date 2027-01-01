/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { invalidJsonText } from './ruleJson.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) => text.replace('{reason}', vars.reason),
}))

describe('invalidJsonText', () => {
	it('names the parse failure the editor reports', () => {
		let failure
		try {
			JSON.parse('{"a":')
		} catch (error) {
			failure = error
		}
		expect(invalidJsonText(failure)).toBe(
			'That is not valid JSON: ' + failure.message,
		)
	})
})
