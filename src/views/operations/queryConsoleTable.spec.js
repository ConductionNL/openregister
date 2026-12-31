/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { firstList, flatten, tableOf } from './queryConsoleTable.js'

describe('queryConsoleTable', () => {
	it('finds the first list in an answer: connection edges, a plain array or facet groups', () => {
		expect(
			firstList({
				total: 3,
				zaken: { edges: [{ node: { id: 1 } }, { id: 2 }] },
			}),
		).toEqual([{ id: 1 }, { id: 2 }])
		expect(firstList({ items: [{ id: 3 }] })).toEqual([{ id: 3 }])
		expect(firstList({ facets: { groups: [{ key: 'a' }] } })).toEqual([
			{ key: 'a' },
		])
	})

	it('finds no list in a scalar, an answer without one, or nothing', () => {
		expect(firstList({ count: 2, meta: { page: 1 } })).toBeNull()
		expect(firstList(null)).toBeNull()
		expect(firstList('text')).toBeNull()
	})

	it('flattens nested fields into dotted columns and lists into JSON', () => {
		expect(
			flatten({
				id: 1,
				owner: { name: 'Ann', org: { id: 7 } },
				tags: ['a', 'b'],
				gone: null,
			}),
		).toEqual({
			id: 1,
			'owner.name': 'Ann',
			'owner.org.id': 7,
			tags: '["a","b"]',
			gone: null,
		})
	})

	it('makes a table whose columns are every field seen, in first-seen order', () => {
		const result = {
			data: {
				zaken: [
					{ id: 1, title: 'A' },
					{ id: 2, status: { code: 'open' } },
				],
			},
		}
		expect(tableOf(result)).toEqual({
			columns: ['id', 'title', 'status.code'],
			rows: [
				{ id: 1, title: 'A' },
				{ id: 2, 'status.code': 'open' },
			],
		})
	})

	it('makes no table when the answer holds no list', () => {
		expect(tableOf({ data: { count: 1 } })).toBeNull()
		expect(tableOf(undefined)).toBeNull()
	})
})
