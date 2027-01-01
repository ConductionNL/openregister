/*!
 * The calculation trial's parsing of the expression and the sample.
 *
 * @spec exclude Client-side schema property form handling.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { parseCalculationTrial } from './calculationTrial.js'

describe('parseCalculationTrial', () => {
	it('parses the expression and the sample', () => {
		expect(parseCalculationTrial('{"+":[1,2]}', '{"a":1}')).toEqual({
			expression: { '+': [1, 2] },
			sample: { a: 1 },
		})
	})

	it('reads empty fields as no expression and an empty sample', () => {
		expect(parseCalculationTrial('', '')).toEqual({
			expression: null,
			sample: {},
		})
	})

	it('gives null when either is not valid JSON', () => {
		expect(parseCalculationTrial('{', '{}')).toBeNull()
		expect(parseCalculationTrial('1', 'nope')).toBeNull()
	})
})
