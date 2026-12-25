/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The entity field-copy helper: fallbacks for falsy values, COPY as is, the
 * table's keys in its order, and fresh fallback objects.
 *
 * @spec exclude Unit test of an entity model helper.
 */

import { COPY, NO_QUOTA, NO_USAGE, withFallbacks } from './withFallbacks.js'

describe('withFallbacks', () => {
	it('takes the fallback wherever the input value is falsy', () => {
		expect(
			withFallbacks(
				{ a: 0, b: '', c: null, d: 'kept' },
				{ a: 1, b: 'x', c: 'y', d: 'z', e: 'w' },
			),
		).toEqual({ a: 1, b: 'x', c: 'y', d: 'kept', e: 'w' })
	})

	it('copies a COPY field as it is, falsy values included', () => {
		expect(withFallbacks({ a: 0, b: undefined }, { a: COPY, b: COPY })).toEqual({
			a: 0,
			b: undefined,
		})
	})

	it('reads nothing from a missing input', () => {
		expect(withFallbacks(null, { a: 'x', b: COPY })).toEqual({
			a: 'x',
			b: undefined,
		})
		expect(withFallbacks(undefined, { a: 1 })).toEqual({ a: 1 })
	})

	it('returns the keys of the table in its order and drops other input fields', () => {
		const result = withFallbacks({ z: 1, b: 2, a: 3 }, { a: 0, b: 0 })

		expect(Object.keys(result)).toEqual(['a', 'b'])
	})

	it('gives each result its own copy of an object or array fallback', () => {
		const fallbacks = { list: [], map: { n: { deep: 1 } } }
		const first = withFallbacks({}, fallbacks)
		const second = withFallbacks({}, fallbacks)

		first.list.push('x')
		first.map.n.deep = 2

		expect(second.list).toEqual([])
		expect(second.map.n.deep).toBe(1)
		expect(fallbacks.list).toEqual([])
	})

	it('has a quota that limits nothing and a usage that counts nothing', () => {
		expect(Object.keys(NO_QUOTA)).toEqual([
			'storage',
			'bandwidth',
			'requests',
			'users',
			'groups',
		])
		expect(Object.values(NO_QUOTA).every((v) => v === null)).toBe(true)
		expect(Object.keys(NO_USAGE)).toEqual(Object.keys(NO_QUOTA))
		expect(Object.values(NO_USAGE).every((v) => v === 0)).toBe(true)
	})
})
