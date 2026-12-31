/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the audit trail modals print a logged value.
 *
 * @spec exclude Unit test of client-side display formatting.
 */

import { printableValue } from './auditValues.js'

describe('printableValue', () => {
	it('prints an object as indented JSON', () => {
		expect(printableValue({ a: 1 })).toBe('{\n  "a": 1\n}')
		expect(printableValue([1, 2])).toBe('[\n  1,\n  2\n]')
	})

	it('prints anything else as its string form', () => {
		expect(printableValue('text')).toBe('text')
		expect(printableValue(12)).toBe('12')
		expect(printableValue(false)).toBe('false')
		expect(printableValue(undefined)).toBe('undefined')
	})

	it('prints null as null, not as an error', () => {
		expect(printableValue(null)).toBe('null')
	})

	it('falls back to the string form of an object that cannot be serialised', () => {
		const circular = {}
		circular.self = circular

		expect(printableValue(circular)).toBe('[object Object]')
	})
})
