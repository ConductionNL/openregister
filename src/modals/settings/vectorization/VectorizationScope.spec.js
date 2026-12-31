/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationScope from './VectorizationScope.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'type'],
			emits: ['update:modelValue'],
			render() {
				return render(
					'label',
					{
						class: 'all',
						'data-checked': String(this.modelValue),
						onClick: () =>
							this.$emit('update:modelValue', !this.modelValue),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/InformationOutline.vue', () => ({
	name: 'InformationOutline',
	render: () => null,
}))

describe('VectorizationScope', () => {
	const props = {
		modelValue: true,
		title: 'Scope',
		info: 'Every object is vectorized.',
		allLabel: 'All objects',
	}

	it('shows the title, the info and the all switch, then the selection slot', () => {
		const wrapper = mount(VectorizationScope, {
			props,
			slots: { default: '<div class="pick">Pick schemas</div>' },
		})
		expect(wrapper.find('h3').text()).toBe('Scope')
		expect(wrapper.find('.info-box p').text()).toBe(
			'Every object is vectorized.',
		)
		expect(wrapper.find('.all').text()).toBe('All objects')
		expect(wrapper.find('.all').attributes('data-checked')).toBe('true')
		expect(wrapper.find('.pick').exists()).toBe(true)
	})

	it('emits the switched value', async () => {
		const wrapper = mount(VectorizationScope, { props })
		await wrapper.find('.all').trigger('click')
		expect(wrapper.emitted('update:modelValue')).toEqual([[false]])
	})
})
