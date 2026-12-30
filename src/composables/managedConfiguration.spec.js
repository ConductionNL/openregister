/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	isExternalConfiguration,
	isLocalConfiguration,
	managedRowClass,
} from './managedConfiguration.js'

describe('managedConfiguration', () => {
	it.each(['github', 'gitlab', 'url'])(
		'reads a %s source as external and managed',
		(sourceType) => {
			const config = { sourceType }
			expect(isExternalConfiguration(config)).toBe(true)
			expect(isLocalConfiguration(config)).toBe(false)
			expect(managedRowClass(config)).toBe('viewTableRow--managed')
		},
	)

	it.each(['local', 'manual'])('reads a %s source as local', (sourceType) => {
		const config = { sourceType }
		expect(isExternalConfiguration(config)).toBe(false)
		expect(isLocalConfiguration(config)).toBe(true)
		expect(managedRowClass(config)).toBe('viewTableRow--local')
	})

	it('falls back to the isLocal flag without a known source type', () => {
		expect(managedRowClass({ isLocal: false })).toBe('viewTableRow--managed')
		expect(managedRowClass({ isLocal: true })).toBe('viewTableRow--local')
	})

	it('gives no class to a configuration it cannot place, or none', () => {
		expect(managedRowClass({ sourceType: 'other' })).toBe('')
		expect(managedRowClass(null)).toBe('')
		expect(isExternalConfiguration(undefined)).toBe(false)
		expect(isLocalConfiguration(undefined)).toBe(false)
	})
})
