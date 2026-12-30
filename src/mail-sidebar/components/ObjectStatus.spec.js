/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import ObjectStatus from './ObjectStatus.vue'

describe('ObjectStatus', () => {
	it('renders nothing when there is no status and no handler', () => {
		expect(mount(ObjectStatus).find('.or-object-status').exists()).toBe(false)
	})

	it('shows the status with its dot, and no separator, when there is no handler', () => {
		const wrapper = mount(ObjectStatus, { props: { status: 'Open' } })
		expect(wrapper.find('.or-object-status__dot').exists()).toBe(true)
		expect(wrapper.text()).toBe('Open')
	})

	it('shows only the handler, without dot or separator, when there is no status', () => {
		const wrapper = mount(ObjectStatus, { props: { handler: 'Sam' } })
		expect(wrapper.find('.or-object-status__dot').exists()).toBe(false)
		expect(wrapper.text()).toBe('Sam')
	})

	it('separates status and handler with a decorative dot', () => {
		const wrapper = mount(ObjectStatus, {
			props: { status: 'Open', handler: 'Sam' },
		})
		expect(wrapper.text()).toBe('Open·Sam')
		expect(wrapper.findAll('[aria-hidden="true"]')).toHaveLength(2)
	})
})
