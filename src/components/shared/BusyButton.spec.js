/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import BusyButton from './BusyButton.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['variant'],
			render() {
				return render(
					'button',
					{
						class: 'nc-button',
						'data-variant': this.variant,
						onClick: (event) => this.$emit('click', event),
					},
					[
						render('span', { class: 'icon' }, this.$slots.icon?.()),
						render('span', { class: 'label' }, this.$slots.default?.()),
					],
				)
			},
		},
		NcLoadingIcon: {
			name: 'NcLoadingIcon',
			render() {
				return render('i', { class: 'loading' })
			},
		},
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name', 'description'],
			render() {
				return render('div', { class: 'empty' }, [
					render('h2', this.name),
					render('p', this.description),
					this.$slots.icon?.(),
				])
			},
		},
		NcListItem: {
			name: 'NcListItem',
			props: ['name', 'bold'],
			render() {
				return render('li', [
					render('b', this.name),
					this.$slots.icon?.(),
					render('small', this.$slots.subname?.()),
				])
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('BusyButton', () => {
	const slots = { default: 'Import', icon: '<svg class="idle-icon" />' }

	it('shows its label and idle icon when idle', () => {
		const wrapper = mount(BusyButton, { slots })
		expect(wrapper.find('.label').text()).toBe('Import')
		expect(wrapper.find('.idle-icon').exists()).toBe(true)
		expect(wrapper.find('.loading').exists()).toBe(false)
	})

	it('swaps the idle icon for a spinner while busy and keeps the label', () => {
		const wrapper = mount(BusyButton, { props: { busy: true }, slots })
		expect(wrapper.find('.loading').exists()).toBe(true)
		expect(wrapper.find('.idle-icon').exists()).toBe(false)
		expect(wrapper.find('.label').text()).toBe('Import')
	})

	it('passes the click on', async () => {
		const wrapper = mount(BusyButton, { slots })
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('click')).toHaveLength(1)
	})
})
