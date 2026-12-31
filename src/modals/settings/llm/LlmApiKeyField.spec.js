/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import LlmApiKeyField from './LlmApiKeyField.vue'

const props = {
	id: 'openai-key',
	modelValue: 'sk-1',
	placeholder: 'sk-...',
	hint: 'Get your key from',
	href: 'https://platform.example/keys',
	linkText: 'the platform',
}

function mountWith(extra = {}) {
	return mount(LlmApiKeyField, {
		props: { ...props, ...extra },
		global: { mocks: { t: (app, text) => text } },
	})
}

describe('LlmApiKeyField', () => {
	it('is a labelled password input with the hint linking to where the key is issued', () => {
		const wrapper = mountWith()
		expect(wrapper.find('label').attributes('for')).toBe('openai-key')
		expect(wrapper.find('label').text()).toBe('API key')
		const input = wrapper.find('input')
		expect(input.attributes('type')).toBe('password')
		expect(input.attributes('placeholder')).toBe('sk-...')
		expect(input.element.value).toBe('sk-1')
		expect(wrapper.find('small').text()).toBe('Get your key from the platform')
		const link = wrapper.find('a')
		expect(link.attributes('href')).toBe('https://platform.example/keys')
		expect(link.attributes('target')).toBe('_blank')
	})

	it('emits the typed key', async () => {
		const wrapper = mountWith()
		await wrapper.find('input').setValue('sk-2')
		expect(wrapper.emitted('update:modelValue')).toEqual([['sk-2']])
	})
})
