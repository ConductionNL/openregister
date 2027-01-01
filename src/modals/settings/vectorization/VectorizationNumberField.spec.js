/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationNumberField from './VectorizationNumberField.vue'

const props = {
	modelValue: 50,
	id: 'batch',
	label: 'Batch size',
	hint: 'Objects per batch',
	min: '1',
	max: '500',
}

describe('VectorizationNumberField', () => {
	it('is a labelled number input within its bounds, the hint as placeholder', () => {
		const wrapper = mount(VectorizationNumberField, { props })
		expect(wrapper.find('label').attributes('for')).toBe('batch')
		expect(wrapper.find('label').text()).toBe('Batch size')
		const input = wrapper.find('input')
		expect(input.attributes()).toMatchObject({
			id: 'batch',
			type: 'number',
			min: '1',
			max: '500',
			placeholder: 'Objects per batch',
		})
		expect(input.element.value).toBe('50')
		expect(wrapper.find('small').text()).toBe('Objects per batch')
	})

	it('uses its own placeholder when given one', () => {
		expect(
			mount(VectorizationNumberField, {
				props: { ...props, placeholder: '100' },
			})
				.find('input')
				.attributes('placeholder'),
		).toBe('100')
	})

	it('emits the typed value as a number', async () => {
		const wrapper = mount(VectorizationNumberField, { props })
		await wrapper.find('input').setValue('75')
		expect(wrapper.emitted('update:modelValue')).toEqual([[75]])
	})
})
