/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { scopeCounts } from './scopeCounts.js'

describe('scopeCounts', () => {
	const lists = { registerList: [{}, {}, {}] }
	const schemaLists = { schemaList: [{}, {}, {}, {}, {}] }

	it('counts every register and schema without a selection', () => {
		expect(scopeCounts(lists, schemaLists)).toEqual({ registers: 3, schemas: 5 })
	})

	it('counts the selected register and its schemas', () => {
		const registers = { ...lists, registerItem: { id: 1, schemas: [{}, {}] } }
		expect(scopeCounts(registers, schemaLists)).toEqual({
			registers: 1,
			schemas: 2,
		})
		expect(scopeCounts({ registerItem: { id: 1 } }, schemaLists)).toEqual({
			registers: 1,
			schemas: 0,
		})
	})

	it('counts one schema when a schema is selected, with or without a register', () => {
		const schemas = { ...schemaLists, schemaItem: { id: 9 } }
		expect(
			scopeCounts(
				{ ...lists, registerItem: { id: 1, schemas: [{}, {}] } },
				schemas,
			),
		).toEqual({ registers: 1, schemas: 1 })
		expect(scopeCounts(lists, schemas)).toEqual({ registers: 3, schemas: 1 })
	})

	it('counts zero when the lists are not loaded', () => {
		expect(scopeCounts({}, {})).toEqual({ registers: 0, schemas: 0 })
		expect(scopeCounts({ registerList: null }, { schemaList: null })).toEqual({
			registers: 0,
			schemas: 0,
		})
	})
})
