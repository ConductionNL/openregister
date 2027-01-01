/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { vectorizationModalComponents } from './vectorizationModalComponents.js'

jest.mock('@conduction/nextcloud-vue', () => ({ CnDialog: { name: 'CnDialog' } }))
jest.mock('@nextcloud/vue', () => ({
	NcCheckboxRadioSwitch: { name: 'NcCheckboxRadioSwitch' },
}))

describe('vectorizationModalComponents', () => {
	it('registers the dialog, the switch and the six vectorization parts under their own names', () => {
		const components = vectorizationModalComponents
		expect(Object.keys(components).sort()).toEqual([
			'CnDialog',
			'NcCheckboxRadioSwitch',
			'VectorizationActions',
			'VectorizationModeChoice',
			'VectorizationNumberField',
			'VectorizationPrediction',
			'VectorizationProgress',
			'VectorizationScope',
		])
		for (const [name, component] of Object.entries(components)) {
			expect(component.name).toBe(name)
		}
	})
})
