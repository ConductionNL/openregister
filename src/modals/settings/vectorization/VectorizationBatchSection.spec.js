/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationBatchSection from './VectorizationBatchSection.vue'

jest.mock('./VectorizationSwitchField.vue', () => ({
	name: 'VectorizationSwitchField',
	props: ['modelValue', 'label', 'hint'],
	emits: ['update:modelValue'],
	render() {
		return require('vue').h(
			'label',
			{
				class: 'retry',
				'data-checked': String(this.modelValue),
				onClick: () => this.$emit('update:modelValue', !this.modelValue),
			},
			this.label + ' / ' + this.hint,
		)
	},
}))

function mountWith(props = {}) {
	return mount(VectorizationBatchSection, {
		props: {
			batchSize: 25,
			autoRetry: false,
			hint: 'Objects per batch',
			...props,
		},
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('VectorizationBatchSection', () => {
	it('shows the batch size input in 1..100 and the auto-retry switch', () => {
		const wrapper = mountWith()
		expect(wrapper.find('h3').text()).toBe('⚡ Batch processing')
		const input = wrapper.find('#batch-size')
		expect(input.attributes()).toMatchObject({
			type: 'number',
			min: '1',
			max: '100',
			step: '1',
		})
		expect(input.element.value).toBe('25')
		expect(wrapper.find('small').text()).toBe('Objects per batch')
		expect(wrapper.find('.retry').text()).toBe(
			'Auto-retry failed vectorizations / Automatically retry failed vectorization attempts (max 3 retries)',
		)
		expect(wrapper.find('.retry').attributes('data-checked')).toBe('false')
	})

	it('emits the batch size and the retry choice under their own events', async () => {
		const wrapper = mountWith()
		await wrapper.find('#batch-size').setValue('40')
		await wrapper.find('.retry').trigger('click')
		expect(wrapper.emitted('update:batchSize')).toEqual([[40]])
		expect(wrapper.emitted('update:autoRetry')).toEqual([[true]])
	})
})
