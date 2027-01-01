/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SelectOption from './SelectOption.vue'

describe('SelectOption', () => {
	it('shows the title, and the description only when there is one', () => {
		const plain = mount(SelectOption, { props: { title: 'OpenAI' } })
		expect(plain.find('.option-title').text()).toBe('OpenAI')
		expect(plain.find('.option-description').exists()).toBe(false)
		const described = mount(SelectOption, {
			props: { title: 'OpenAI', description: 'Paid' },
		})
		expect(described.find('.option-description').text()).toBe('Paid')
	})

	it('renders extra content from its slot', () => {
		const wrapper = mount(SelectOption, {
			props: { title: 'x' },
			slots: { default: '<b class="extra">cost</b>' },
		})
		expect(wrapper.find('.extra').text()).toBe('cost')
	})
})
