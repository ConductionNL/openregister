/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	activityPeriodOptions,
	auditActionOptions,
	searchSuccessOptions,
} from './trailOptions.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('trailOptions', () => {
	it('offers the audit actions with the reveal action the collector writes', () => {
		const options = auditActionOptions()
		expect(options.map((option) => option.value)).toEqual([
			'create',
			'read',
			'update',
			'delete',
			'property.revealed',
		])
		expect(
			options.find((option) => option.value === 'property.revealed').label,
		).toBe('Reveal')
	})

	it('offers the search success filter as the string booleans the API takes', () => {
		expect(searchSuccessOptions()).toEqual([
			{ label: 'Successful', value: 'true' },
			{ label: 'Failed', value: 'false' },
		])
	})

	it('offers the activity periods from hourly to monthly', () => {
		expect(activityPeriodOptions().map((option) => option.value)).toEqual([
			'hourly',
			'daily',
			'weekly',
			'monthly',
		])
	})

	it('returns fresh arrays so a caller mutating one cannot change the next', () => {
		const first = auditActionOptions()
		first.pop()
		expect(auditActionOptions()).toHaveLength(5)
	})
})
