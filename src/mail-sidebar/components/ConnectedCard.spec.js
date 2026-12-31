/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A connected item's card: kind, number, title link, status, and one actions
 * menu instead of three text buttons and a separate unlink button.
 *
 * @spec exclude Unit test of the client-side mail sidebar card.
 */

import { mount } from '@vue/test-utils'
import ConnectedCard from './ConnectedCard.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (m, key) => (key in vars ? vars[key] : m)),
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = jest.requireActual('vue')
	return {
		NcActions: {
			name: 'NcActions',
			props: ['ariaLabel'],
			render() {
				return h(
					'div',
					{ class: 'nc-actions', 'aria-label': this.ariaLabel },
					this.$slots.default?.(),
				)
			},
		},
		NcActionButton: {
			name: 'NcActionButton',
			props: ['closeAfterClick'],
			emits: ['click'],
			render() {
				return h(
					'button',
					{
						class: 'nc-action-button',
						onClick: () => this.$emit('click'),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcActionSeparator: { name: 'NcActionSeparator', render: () => h('hr') },
	}
})
jest.mock('./ObjectStatus.vue', () => ({
	name: 'ObjectStatus',
	props: ['status', 'handler'],
	render() {
		return null
	},
}))

const PROPS = {
	kind: 'Zaak',
	identifier: 'MVZ-2026-4021',
	name: 'Nota hoofdlijnen Wdto',
	status: 'In behandeling',
	handler: 'Annemiek Vos',
	href: '/apps/dossiq/cases/u-1',
}

describe('ConnectedCard', () => {
	it('shows kind, number and the title as the link that opens the item', () => {
		const wrapper = mount(ConnectedCard, { props: PROPS })
		expect(wrapper.find('.or-mail-object-card__schema').text()).toBe('Zaak')
		expect(wrapper.find('.or-mail-object-card__id').text()).toBe(
			'#MVZ-2026-4021',
		)
		expect(wrapper.find('a').attributes('href')).toBe('/apps/dossiq/cases/u-1')
		expect(wrapper.find('a').text()).toBe('Nota hoofdlijnen Wdto')
	})

	it('has one actions menu named after the item: note, task, card, separator, disconnect', () => {
		const wrapper = mount(ConnectedCard, { props: PROPS })
		expect(wrapper.findAll('.nc-actions')).toHaveLength(1)
		expect(wrapper.find('.nc-actions').attributes('aria-label')).toBe(
			'Actions for zaak MVZ-2026-4021',
		)
		expect(wrapper.findAll('.nc-action-button').map((b) => b.text())).toEqual([
			'Add note',
			'Add task',
			'Add card',
			'Disconnect',
		])
		expect(wrapper.find('.nc-actions').html()).toMatch(
			/Add card[\s\S]*<hr>[\s\S]*Disconnect/,
		)
		expect(wrapper.findAll('button.nc-action-button')[3].classes()).toContain(
			'danger',
		)
	})

	it('asks to add a note, a task or a card, and to disconnect', async () => {
		const wrapper = mount(ConnectedCard, { props: PROPS })
		const buttons = wrapper.findAll('.nc-action-button')
		for (const button of buttons) {
			await button.trigger('click')
		}
		expect(wrapper.emitted('add')).toEqual([['note'], ['task'], ['card']])
		expect(wrapper.emitted('unlink')).toHaveLength(1)
	})

	it('names an item without a number by its title, and says when it takes a dropped attachment', () => {
		const wrapper = mount(ConnectedCard, {
			props: { ...PROPS, identifier: '', dropTarget: true },
		})
		expect(wrapper.find('.nc-actions').attributes('aria-label')).toBe(
			'Actions for zaak Nota hoofdlijnen Wdto',
		)
		expect(wrapper.classes()).toContain('or-mail-object-card--drop-target')
		expect(wrapper.find('.or-mail-object-card__drop').text()).toBe(
			'Drop an attachment here to add it',
		)
	})
})
