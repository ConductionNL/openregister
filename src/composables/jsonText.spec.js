/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { isValidJson } from './jsonText.js'

describe('isValidJson', () => {
	it.each(['{}', '[]', '{"a": [1, 2]}', '"text"', '42', 'null'])(
		'accepts %s',
		(text) => {
			expect(isValidJson(text)).toBe(true)
		},
	)

	it.each(['', '{', "{'a': 1}", '{"a": 1,}', 'undefined'])(
		'refuses %p',
		(text) => {
			expect(isValidJson(text)).toBe(false)
		},
	)
})
