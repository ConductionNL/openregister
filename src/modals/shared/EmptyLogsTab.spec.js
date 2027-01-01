/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import EmptyLogsTab from './EmptyLogsTab.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['variant', 'disabled'],
			render() {
				return render(
					'button',
					{
						'data-variant': this.variant,
						disabled: this.disabled,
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
				return render('div', [
					render('h2', this.name),
					render('p', this.description),
				])
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('EmptyLogsTab', () => {
	it.each([
		['source', 'No logs are available for this source.'],
		['configuration', 'No logs are available for this configuration.'],
	])('tells that a %s has no logs', (subject, description) => {
		const wrapper = mount(EmptyLogsTab, { props: { subject } })
		expect(wrapper.find('h2').text()).toBe('No logs found')
		expect(wrapper.find('p').text()).toBe(description)
	})

	it('only accepts a source or a configuration as its subject', () => {
		const { validator } = EmptyLogsTab.props.subject
		expect(validator('source')).toBe(true)
		expect(validator('configuration')).toBe(true)
		expect(validator('register')).toBe(false)
	})
})
