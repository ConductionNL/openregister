/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import FormCheckboxField from './FormCheckboxField.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			inheritAttrs: false,
			render() {
				return render(
					'label',
					{
						class: 'switch',
						'data-checked': String(this.$attrs.modelValue),
						onClick: () =>
							this.$attrs['onUpdate:modelValue']?.(
								!this.$attrs.modelValue,
							),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})

describe('FormCheckboxField', () => {
	it('passes its attributes to the switch, not to its own wrapper', () => {
		const wrapper = mount(FormCheckboxField, {
			attrs: { modelValue: true, id: 'x' },
		})
		expect(wrapper.find('.switch').attributes('data-checked')).toBe('true')
		expect(wrapper.attributes('id')).toBeUndefined()
	})

	it('renders the slot as the switch label and the hint below it', () => {
		const wrapper = mount(FormCheckboxField, {
			props: { hint: 'Only for admins' },
			slots: { default: 'Enabled' },
		})
		expect(wrapper.find('.switch').text()).toBe('Enabled')
		expect(wrapper.find('.field-hint').text()).toBe('Only for admins')
	})

	it('forwards the switch update listener', async () => {
		const update = jest.fn()
		const wrapper = mount(FormCheckboxField, {
			attrs: { modelValue: false, 'onUpdate:modelValue': update },
		})
		await wrapper.find('.switch').trigger('click')
		expect(update).toHaveBeenCalledWith(true)
	})
})
