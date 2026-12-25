/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	presetOf,
	RANGE_PRESETS,
	rangeFor,
	storedRange,
	storeRange,
} from './kpiRange.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const KEY = 'openregister:dashboard:kpi-range'

describe('kpiRange', () => {
	beforeEach(() => {
		localStorage.clear()
		jest.useFakeTimers().setSystemTime(new Date('2026-03-31T12:00:00Z'))
	})
	afterEach(() => jest.useRealTimers())

	it('offers all time and four windows', () => {
		expect(RANGE_PRESETS.map((p) => [p.id, p.days])).toEqual([
			['all', null],
			['7d', 7],
			['30d', 30],
			['90d', 90],
			['12m', 365],
		])
	})

	it('falls back to all time for an unknown preset', () => {
		expect(presetOf('12m').label).toBe('Last 12 months')
		expect(presetOf('nope').id).toBe('all')
	})

	it('turns a preset into a from and till date ending today', () => {
		expect(rangeFor('7d')).toEqual({
			from: '2026-03-24',
			till: '2026-03-31',
			preset: '7d',
		})
		expect(rangeFor('30d')).toEqual({
			from: '2026-03-01',
			till: '2026-03-31',
			preset: '30d',
		})
	})

	it('leaves all time open on both ends', () => {
		expect(rangeFor('all')).toEqual({ from: null, till: null, preset: 'all' })
	})

	it('remembers the preset, not the dates, and recomputes them on reading', () => {
		storeRange('7d')
		expect(JSON.parse(localStorage.getItem(KEY))).toEqual({ preset: '7d' })
		jest.setSystemTime(new Date('2026-04-10T12:00:00Z'))
		expect(storedRange()).toEqual({
			from: '2026-04-03',
			till: '2026-04-10',
			preset: '7d',
		})
	})

	it('reads nothing when nothing, an unknown preset or broken JSON is stored', () => {
		expect(storedRange()).toBeNull()
		localStorage.setItem(KEY, JSON.stringify({ preset: '5y' }))
		expect(storedRange()).toBeNull()
		localStorage.setItem(KEY, '{broken')
		expect(storedRange()).toBeNull()
	})

	it('does not throw when the browser refuses to store', () => {
		const spy = jest
			.spyOn(Storage.prototype, 'setItem')
			.mockImplementation(() => {
				throw new Error('QuotaExceededError')
			})
		expect(() => storeRange('7d')).not.toThrow()
		spy.mockRestore()
	})
})
