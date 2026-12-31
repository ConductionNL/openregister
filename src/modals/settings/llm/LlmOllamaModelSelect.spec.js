/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import LlmOllamaModelSelect from './LlmOllamaModelSelect.vue'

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
	id: 'ollama-model',
	options: [
		{ id: 'llama3', name: 'llama3', description: '8B' },
		{ id: 'x', name: 'x' },
	],
	label: 'Model',
	inputLabel: 'Ollama model',
}

function mountWith() {
	return mount(LlmOllamaModelSelect, {
		props,
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('LlmOllamaModelSelect', () => {
	it('draws each known model with its description when it has one, and the typing hint', () => {
		const wrapper = mountWith()
		expect(wrapper.find('label').attributes('for')).toBe('ollama-model')
		expect(wrapper.find('.select').attributes('data-placeholder')).toBe(
			'Select model',
		)
		const options = wrapper.findAll('.model-option')
		expect(options[0].text()).toBe('llama38B')
		expect(options[1].find('small').exists()).toBe(false)
		expect(wrapper.find('.form-group > small').text()).toBe(
			'Select a model or type a custom model name',
		)
	})

	it('lets a typed model name become an option', () => {
		const select = mountWith().findComponent({ name: 'NcSelect' })
		expect(select.props('taggable')).toBe(true)
		expect(select.props('createOption')('mistral:7b')).toEqual({
			id: 'mistral:7b',
			name: 'mistral:7b',
		})
	})

	it('emits the chosen model', () => {
		const wrapper = mountWith()
		wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', { id: 'x', name: 'x' })
		expect(wrapper.emitted('update:modelValue')).toEqual([
			[{ id: 'x', name: 'x' }],
		])
	})
})
