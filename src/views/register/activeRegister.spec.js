/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

jest.mock('../../store/store.js', () => ({
	dashboardStore: { registers: [] },
	registerStore: { getRegisterItem: null },
}))

const { isNumericId } = require('./activeRegister.js')

describe('isNumericId', () => {
	it.each([[7], ['7'], ['42'], [1001]])('takes %p as a database id', (value) => {
		expect(isNumericId(value)).toBe(true)
	})

	it.each([
		['zaken'],
		['0'],
		[0],
		['07'],
		['7a'],
		['9c1f2c4e-3b5a-4d6e-8f70-112233445566'],
		[''],
		[null],
		[undefined],
	])('does not take %p as a database id', (value) => {
		expect(isNumericId(value)).toBe(false)
	})
})
