/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pure grid functions of the Rights tab, branch by branch.
 */

import {
	cellKey,
	findingsByCell,
	gridFromSchema,
	isGridRow,
	MATRIX_ACTIONS,
	refusalText,
	rowsFromGrid,
} from './rightsMatrix.js'

describe('isGridRow', () => {
	it('accepts a plain value, group and actions row', () => {
		expect(isGridRow({ value: 'a', group: 'g', actions: [] })).toBe(true)
	})

	it.each([
		['null', null],
		['a string', 'row'],
		['an array', [{ value: 'a' }]],
		['an extra key', { value: 'a', group: 'g', actions: [], where: {} }],
		['a non-string value', { value: 1, group: 'g', actions: [] }],
		['a non-string group', { value: 'a', group: null, actions: [] }],
		['actions that are no list', { value: 'a', group: 'g', actions: 'read' }],
		['a missing key', { value: 'a', group: 'g' }],
	])('refuses %s', (_label, row) => {
		expect(isGridRow(row)).toBe(false)
	})
})

describe('gridFromSchema', () => {
	it('returns an empty grid for a schema without a matrix', () => {
		expect(gridFromSchema(undefined)).toEqual({
			field: '',
			userSource: null,
			values: [],
			groups: [],
			actions: MATRIX_ACTIONS,
			cells: {},
			kept: [],
		})
	})

	it('ignores a non-string field and non-list rows', () => {
		const grid = gridFromSchema({
			authorization: { matrix: { field: 3, rows: 'x', userSource: { a: 1 } } },
		})
		expect(grid.field).toBe('')
		expect(grid.userSource).toEqual({ a: 1 })
		expect(grid.kept).toEqual([])
	})

	it('stringifies enum values, appends unknown values, actions and groups in first-seen order and merges duplicate cells', () => {
		const schema = {
			properties: { dept: { enum: [1, 'b'] } },
			authorization: {
				matrix: {
					field: 'dept',
					rows: [
						{ value: 'c', group: 'g2', actions: ['read', 'approve'] },
						{ value: '1', group: 'g1', actions: ['update'] },
						{ value: 'c', group: 'g2', actions: ['approve', 'delete'] },
						{ value: 'b', group: 'g1', actions: [], until: 'x' },
					],
				},
			},
		}
		const grid = gridFromSchema(schema)
		expect(grid.values).toEqual(['1', 'b', 'c'])
		expect(grid.groups).toEqual(['g2', 'g1'])
		expect(grid.actions).toEqual([...MATRIX_ACTIONS, 'approve'])
		expect(grid.cells).toEqual({
			[cellKey('c', 'g2')]: ['read', 'approve', 'delete'],
			[cellKey('1', 'g1')]: ['update'],
		})
		expect(grid.kept).toEqual([
			{ value: 'b', group: 'g1', actions: [], until: 'x' },
		])
		expect(rowsFromGrid(grid).cellsByRow).toEqual([
			null,
			cellKey('1', 'g1'),
			cellKey('c', 'g2'),
		])
	})

	it('does not share the enum array or the action list with the schema', () => {
		const enumValues = ['a']
		const grid = gridFromSchema({
			properties: { f: { enum: enumValues } },
			authorization: {
				matrix: {
					field: 'f',
					rows: [{ value: 'z', group: 'g', actions: ['x'] }],
				},
			},
		})
		expect(enumValues).toEqual(['a'])
		expect(MATRIX_ACTIONS).toEqual(['read', 'update', 'handle', 'delete'])
		expect(grid.actions).not.toBe(MATRIX_ACTIONS)
	})
})

describe('findingsByCell', () => {
	it('keeps findings general when no row is named, the row is kept or out of range', () => {
		const text =
			'authorization.matrix: Field is missing. Row 0 grants no action. Row 9 is odd.'
		expect(findingsByCell(text, [null, 'k'])).toEqual({
			general: [
				'Field is missing.',
				'Row 0 grants no action.',
				'Row 9 is odd.',
			],
			cells: {},
		})
	})

	it('collects several findings on one cell', () => {
		expect(findingsByCell('Row 1 a. Row 1 b.', [null, 'k'])).toEqual({
			general: [],
			cells: { k: ['Row 1 a.', 'Row 1 b.'] },
		})
	})

	it('returns nothing for an empty refusal', () => {
		expect(findingsByCell('', [])).toEqual({ general: [], cells: {} })
	})
})

describe('refusalText', () => {
	it.each([
		[{ response: { data: { error: 'e' } } }, 'e'],
		[{ response: { data: { message: 'm' } } }, 'm'],
		[{ message: 'thrown' }, 'thrown'],
		[{ response: { data: { error: { a: 1 } } } }, ''],
		[null, ''],
	])('reads %j as %j', (error, text) => {
		expect(refusalText(error)).toBe(text)
	})
})
