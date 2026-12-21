/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { mount } from '@vue/test-utils'
import AuditActionBadge from './AuditActionBadge.vue'

describe('AuditActionBadge', () => {
	it.each(['create', 'update', 'delete', 'read'])(
		'shows the %s action upper-cased with its colour class and an icon',
		(action) => {
			const wrapper = mount(AuditActionBadge, { props: { action } })
			expect(wrapper.classes()).toEqual(
				expect.arrayContaining(['action-badge', 'action-' + action]),
			)
			expect(wrapper.text()).toBe(action.toUpperCase())
			expect(
				wrapper.element.querySelectorAll('.material-design-icon'),
			).toHaveLength(1)
		},
	)

	it('shows an unknown action without an icon', () => {
		const wrapper = mount(AuditActionBadge, {
			props: { action: 'property.revealed' },
		})
		expect(wrapper.text()).toBe('PROPERTY.REVEALED')
		expect(
			wrapper.element.querySelectorAll('.material-design-icon'),
		).toHaveLength(0)
	})

	it('renders nothing but the badge without an action', () => {
		const wrapper = mount(AuditActionBadge)
		expect(wrapper.text()).toBe('')
		expect(
			wrapper.element.querySelectorAll('.material-design-icon'),
		).toHaveLength(0)
	})
})
