/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import l10nMethods from './l10nMethods.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => app + ':' + text.toUpperCase(),
}))

describe('l10nMethods', () => {
	it('gives a template t, which is the translate of @nextcloud/l10n', () => {
		const wrapper = mount({
			mixins: [l10nMethods],
			template: "<p>{{ t('openregister', 'Save') }}</p>",
		})
		expect(wrapper.text()).toBe('openregister:SAVE')
	})
})
