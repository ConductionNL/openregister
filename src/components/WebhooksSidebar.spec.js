/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import WebhooksSidebar from './WebhooksSidebar.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcTextField: {
			name: 'NcTextField',
			props: ['modelValue', 'placeholder'],
			emits: ['update:modelValue'],
			render() {
				return render('input', {
					class: 'search',
					placeholder: this.placeholder,
					value: this.modelValue,
				})
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'value', 'type'],
			emits: ['update:modelValue'],
			render() {
				return render(
					'label',
					{
						class: 'radio',
						'data-id': this.value,
						'data-checked': String(this.modelValue),
						onClick: () => this.$emit('update:modelValue', true),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcButton: {
			name: 'NcButton',
			props: ['variant'],
			emits: ['click'],
			render() {
				return render(
					'button',
					{ class: 'clear', onClick: (e) => this.$emit('click', e) },
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/Magnify.vue', () => ({
	name: 'Magnify',
	render: () => null,
}))
jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))

describe('WebhooksSidebar', () => {
	it('offers all, enabled and disabled webhooks under Status, with all checked by default', () => {
		const wrapper = mount(WebhooksSidebar)
		expect(wrapper.classes()).toContain('webhooks-sidebar')
		expect(wrapper.find('h3').text()).toBe('Search webhooks')
		expect(wrapper.find('.search').attributes('placeholder')).toBe(
			'Search by name or URL',
		)
		expect(wrapper.find('h4').text()).toBe('Status')
		const radios = wrapper.findAll('.radio')
		expect(
			radios.map((r) => [
				r.attributes('data-id'),
				r.text(),
				r.attributes('data-checked'),
			]),
		).toEqual([
			['all', 'All webhooks', 'true'],
			['enabled', 'Enabled', 'false'],
			['disabled', 'Disabled', 'false'],
		])
	})

	it('emits update:enabled with the chosen value', async () => {
		const wrapper = mount(WebhooksSidebar, { props: { enabled: true } })
		expect(wrapper.findAll('.radio')[1].attributes('data-checked')).toBe('true')
		await wrapper.findAll('.radio')[2].trigger('click')
		expect(wrapper.emitted('update:enabled')).toEqual([[false]])
	})

	it('passes the search on', async () => {
		const wrapper = mount(WebhooksSidebar, { props: { search: 'hook' } })
		await wrapper.find('.clear').trigger('click')
		expect(wrapper.emitted('update:search')).toEqual([['']])
		expect(wrapper.emitted('update:enabled')).toEqual([[null]])
	})
})
