/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import LlmOllamaUrlField from './LlmOllamaUrlField.vue'

function mountWith(props) {
	return mount(LlmOllamaUrlField, {
		props,
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('LlmOllamaUrlField', () => {
	it('labels the URL input and shows the example address and the hint', () => {
		const wrapper = mountWith({
			id: 'ollama-url',
			modelValue: 'http://ollama:11434',
		})
		expect(wrapper.find('label').attributes('for')).toBe('ollama-url')
		expect(wrapper.find('label').text()).toBe('Ollama URL')
		const input = wrapper.find('input')
		expect(input.attributes('id')).toBe('ollama-url')
		expect(input.attributes('placeholder')).toBe('http://localhost:11434')
		expect(input.element.value).toBe('http://ollama:11434')
		expect(wrapper.find('small').text()).toBe('URL where Ollama is running')
	})

	it('emits the typed URL', async () => {
		const wrapper = mountWith({ id: 'u' })
		await wrapper.find('input').setValue('http://gpu:11434')
		expect(wrapper.emitted('update:modelValue')).toEqual([['http://gpu:11434']])
	})
})
