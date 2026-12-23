import { mount } from '@vue/test-utils'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { h } from 'vue'
import YesNoOptions from './YesNoOptions.vue'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

function inSelect(choice) {
	return mount({ render: () => h('select', [h(YesNoOptions, { choice })]) })
}

describe('YesNoOptions', () => {
	it('offers a disabled placeholder before Yes and No while nothing is chosen', () => {
		const options = inSelect('').findAll('option')
		expect(options.map((o) => o.text())).toEqual([
			'Choose yes or no',
			'Yes',
			'No',
		])
		expect(options[0].attributes('value')).toBe('')
		expect(options[0].attributes('disabled')).toBeDefined()
		expect(options[1].attributes('value')).toBe('true')
		expect(options[2].attributes('value')).toBe('false')
	})

	it('drops the placeholder once a choice is made', () => {
		expect(
			inSelect('false')
				.findAll('option')
				.map((o) => o.text()),
		).toEqual(['Yes', 'No'])
	})
})
