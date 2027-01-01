/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import LlmModelSelect from './LlmModelSelect.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcSelect: {
			name: 'NcSelect',
			props: [
				'modelValue',
				'options',
				'placeholder',
				'inputLabel',
				'taggable',
				'createOption',
				'label',
				'labelOutside',
			],
			emits: ['update:modelValue'],
			render() {
				return render(
					'div',
					{ class: 'select', 'data-placeholder': this.placeholder },
					this.options.map((o) =>
						render('div', { class: 'opt' }, this.$slots.option?.(o)),
					),
				)
			},
		},
	}
})

const props = {
	labelFor: 'openai-model',
	modelValue: null,
	options: [{ id: 'gpt-x', name: 'GPT X', ctx: '128k' }],
	label: 'Model',
	inputLabel: 'OpenAI model',
	placeholder: 'Select a model',
}

describe('LlmModelSelect', () => {
	it('labels the select and draws each model name with the detail slot under it', () => {
		const wrapper = mount(LlmModelSelect, {
			props,
			slots: {
				detail: '<template #detail="o">Context {{ o.ctx }}</template>',
			},
		})
		expect(wrapper.find('label').attributes('for')).toBe('openai-model')
		expect(wrapper.find('label').text()).toBe('Model')
		const select = wrapper.findComponent({ name: 'NcSelect' })
		expect(select.props()).toMatchObject({
			inputLabel: 'OpenAI model',
			label: 'name',
			placeholder: 'Select a model',
			labelOutside: true,
		})
		expect(wrapper.find('.model-option strong').text()).toBe('GPT X')
		expect(wrapper.find('.model-option small').text()).toBe('Context 128k')
	})

	it('emits the chosen model', () => {
		const wrapper = mount(LlmModelSelect, { props })
		wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', props.options[0])
		expect(wrapper.emitted('update:modelValue')).toEqual([[props.options[0]]])
	})
})
