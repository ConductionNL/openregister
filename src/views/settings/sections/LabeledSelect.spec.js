/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import LabeledSelect from './LabeledSelect.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcSelect: {
			name: 'NcSelect',
			inheritAttrs: false,
			render() {
				return render(
					'div',
					{
						class: 'select',
						'data-input-id': this.$attrs.inputId,
						'data-input-label': this.$attrs.inputLabel,
					},
					(this.$attrs.options || []).map((o) => this.$slots.option?.(o)),
				)
			},
		},
	}
})
jest.mock('../../../components/shared/LabeledOption.vue', () => ({
	name: 'LabeledOption',
	props: ['label', 'description', 'icon', 'withIcon'],
	render() {
		return require('vue').h(
			'span',
			{
				class: 'option',
				'data-icon': this.icon,
				'data-with-icon': String(this.withIcon),
			},
			this.label + '|' + this.description,
		)
	},
}))

const options = [{ label: 'Text', description: 'Plain text', icon: 'icon-text' }]

describe('LabeledSelect', () => {
	it('passes its attributes to the select and draws each option label and description', () => {
		const wrapper = mount(LabeledSelect, {
			props: { inputLabel: 'Mode' },
			attrs: { inputId: 'mode', options },
		})
		expect(wrapper.find('.select').attributes('data-input-id')).toBe('mode')
		expect(wrapper.find('.select').attributes('data-input-label')).toBe('Mode')
		const option = wrapper.find('.option')
		expect(option.text()).toBe('Text|Plain text')
		expect(option.attributes('data-with-icon')).toBe('false')
		expect(option.attributes('data-icon')).toBe('')
	})

	it('draws the option icon only when asked to', () => {
		const option = mount(LabeledSelect, {
			props: { inputLabel: 'Mode', withIcon: true },
			attrs: { options },
		}).find('.option')
		expect(option.attributes('data-icon')).toBe('icon-text')
		expect(option.attributes('data-with-icon')).toBe('true')
	})
})
