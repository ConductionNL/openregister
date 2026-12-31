/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	addDateRange,
	addScope,
	addStrings,
	csvValues,
	queriesEqual,
	routeDate,
} from './routeQuery.js'

describe('routeQuery', () => {
	it('adds the register and schema ids as strings, skipping one without an id', () => {
		const query = {}
		addScope(query, { register: { id: 4 }, schema: { title: 'no id' } })
		expect(query).toEqual({ register: '4' })
		addScope(query, { register: null, schema: { id: 9 } })
		expect(query).toEqual({ register: '4', schema: '9' })
	})

	it('adds a date range as ISO timestamps, and null for a date it cannot read', () => {
		const query = {}
		addDateRange(query, {
			dateFrom: '2026-01-02T00:00:00Z',
			dateTo: 'not a date',
		})
		expect(query).toEqual({ dateFrom: '2026-01-02T00:00:00.000Z', dateTo: null })
		const empty = {}
		addDateRange(empty, {})
		expect(empty).toEqual({})
	})

	it('adds only the strings that have a value', () => {
		const query = {}
		addStrings(query, [
			['search', 'zaak'],
			['action', ''],
			['user', null],
			['limit', 20],
		])
		expect(query).toEqual({ search: 'zaak', limit: '20' })
	})

	it('compares two queries by their keys and their values as strings', () => {
		expect(queriesEqual({ a: 1, b: 'x' }, { b: 'x', a: '1' })).toBe(true)
		expect(queriesEqual({ a: 1 }, { a: 2 })).toBe(false)
		expect(queriesEqual({ a: 1 }, { a: 1, b: 2 })).toBe(false)
		expect(queriesEqual({ a: 1 }, { b: 1 })).toBe(false)
		expect(queriesEqual({ a: 'undefined' }, { b: 1 })).toBe(false)
		expect(queriesEqual(null, undefined)).toBe(true)
	})

	it('reads a route date, or null for an empty or unreadable one', () => {
		expect(routeDate('2026-05-01T00:00:00Z')).toEqual(
			new Date('2026-05-01T00:00:00Z'),
		)
		expect(routeDate('')).toBeNull()
		expect(routeDate('garbage')).toBeNull()
	})

	it('splits comma separated values, trimming and dropping empty ones', () => {
		expect(csvValues(' a, b ,,c ,')).toEqual(['a', 'b', 'c'])
		expect(csvValues('')).toEqual([])
	})
})
