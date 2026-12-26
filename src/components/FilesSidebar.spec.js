/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import FilesSidebar from './FilesSidebar.vue'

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

describe('FilesSidebar', () => {
	it('offers the extraction statuses and the risk levels, each with an all option', () => {
		const wrapper = mount(FilesSidebar)
		expect(wrapper.findAll('h4').map((h) => h.text())).toEqual([
			'Extraction status',
			'Risk level',
		])
		expect(
			wrapper.findAll('.radio').map((r) => r.attributes('data-id')),
		).toEqual([
			'all',
			'pending',
			'processing',
			'completed',
			'failed',
			'all',
			'none',
			'low',
			'medium',
			'high',
			'very_high',
		])
		expect(wrapper.findAll('.radio').map((r) => r.text())).toContain('Very high')
	})

	it('checks the current status and risk level and emits each change under its own event', async () => {
		const wrapper = mount(FilesSidebar, {
			props: { status: 'failed', riskLevel: 'high' },
		})
		const radios = wrapper.findAll('.radio')
		expect(radios[4].attributes('data-checked')).toBe('true')
		expect(radios[9].attributes('data-checked')).toBe('true')
		await radios[1].trigger('click')
		await radios[6].trigger('click')
		expect(wrapper.emitted('update:status')).toEqual([['pending']])
		expect(wrapper.emitted('update:riskLevel')).toEqual([['none']])
	})
})
