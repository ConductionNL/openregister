/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import PushStatus from './PushStatus.vue'

jest.mock('vue-material-design-icons/AlertCircle.vue', () => ({
	name: 'AlertCircle',
	render: () => require('vue').h('i', { class: 'AlertCircle' }),
}))
jest.mock('vue-material-design-icons/AlertOutline.vue', () => ({
	name: 'AlertOutline',
	render: () => require('vue').h('i', { class: 'AlertOutline' }),
}))
jest.mock('vue-material-design-icons/CheckCircle.vue', () => ({
	name: 'CheckCircle',
	render: () => require('vue').h('i', { class: 'CheckCircle' }),
}))
jest.mock('vue-material-design-icons/InformationOutline.vue', () => ({
	name: 'InformationOutline',
	render: () => require('vue').h('i', { class: 'InformationOutline' }),
}))

describe('PushStatus', () => {
	it.each([
		['info', 'InformationOutline'],
		['error', 'AlertCircle'],
		['warning', 'AlertOutline'],
		['success', 'CheckCircle'],
	])('draws the %s tone with its icon', (tone, icon) => {
		const wrapper = mount(PushStatus, {
			props: { tone, label: 'Push is ' + tone },
		})
		expect(wrapper.classes()).toContain('push-status--' + tone)
		expect(wrapper.find('.push-status__badge i').classes()).toContain(icon)
		expect(wrapper.find('.push-status__badge span').text()).toBe(
			'Push is ' + tone,
		)
	})

	it('puts the explanation below the badge', () => {
		const wrapper = mount(PushStatus, {
			props: { tone: 'info', label: 'x' },
			slots: { default: '<p class="why">No VAPID keys yet</p>' },
		})
		expect(wrapper.find('.why').text()).toBe('No VAPID keys yet')
	})

	it('accepts only a known tone', () => {
		const { validator } = PushStatus.props.tone
		expect(validator('success')).toBe(true)
		expect(validator('fatal')).toBe(false)
	})
})
