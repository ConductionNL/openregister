/*!
 * ActionMenu mounts the plain dots menu (a table row's) on demand: a stand-in
 * trigger until the menu is pointed at, focused or activated.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { mount } from '@vue/test-utils'
import { h } from 'vue'
import ActionMenu from './ActionMenu.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcActions: {
			name: 'NcActions',
			props: ['primary', 'forceName', 'inline', 'menuName'],
			data: () => ({ opened: false }),
			render() {
				return render('div', { class: 'action-item' }, [
					render('button', {
						class: 'action-item__menutoggle',
						'aria-label': 'Actions',
						onClick: () => {
							this.opened = true
						},
					}),
					this.opened
						? render('ul', { class: 'menu' }, this.$slots.default?.())
						: null,
				])
			},
		},
		NcActionButton: {
			name: 'NcActionButton',
			emits: ['click'],
			render() {
				return render(
					'li',
					{ class: 'entry', onClick: () => this.$emit('click') },
					this.$slots.default?.(),
				)
			},
		},
	}
})

const actions = [
	{ label: 'View details', icon: { render: () => h('i') }, run: jest.fn() },
	{ label: 'Delete', icon: { render: () => h('i') }, run: jest.fn() },
]

/**
 * Mount the menu inside a table cell, attached so focus works.
 *
 * @param {object} [props] Extra props
 * @return {object} The wrapper
 */
function mountMenu(props = {}) {
	const host = document.createElement('div')
	document.body.appendChild(host)
	return mount(
		{
			render: () =>
				h('td', { class: 'cell' }, [h(ActionMenu, { actions, ...props })]),
		},
		{ attachTo: host },
	)
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('ActionMenu on demand', () => {
	afterEach(() => {
		document.body.innerHTML = ''
	})

	it('renders a stand-in trigger and no menu before it is needed', () => {
		const wrapper = mountMenu()
		const standIn = wrapper.find('button.actionMenuStandIn')
		expect(standIn.exists()).toBe(true)
		expect(standIn.attributes('aria-label')).toBe('Actions')
		expect(standIn.attributes('aria-haspopup')).toBe('menu')
		expect(wrapper.findComponent({ name: 'NcActions' }).exists()).toBe(false)
		wrapper.unmount()
	})

	it('mounts the menu when the stand-in is pointed at, without opening it', async () => {
		const wrapper = mountMenu()
		await wrapper.find('button.actionMenuStandIn').trigger('pointerenter')
		await flush()
		expect(wrapper.find('button.actionMenuStandIn').exists()).toBe(false)
		expect(wrapper.findComponent({ name: 'NcActions' }).exists()).toBe(true)
		expect(wrapper.find('ul.menu').exists()).toBe(false)
		wrapper.unmount()
	})

	it('moves focus from the stand-in to the real trigger', async () => {
		const wrapper = mountMenu()
		wrapper.find('button.actionMenuStandIn').element.focus()
		await flush()
		await flush()
		expect(document.activeElement?.className).toBe('action-item__menutoggle')
		expect(wrapper.find('ul.menu').exists()).toBe(false)
		wrapper.unmount()
	})

	it('opens the menu when the stand-in is activated directly', async () => {
		const wrapper = mountMenu()
		await wrapper.find('button.actionMenuStandIn').trigger('click')
		await flush()
		await flush()
		expect(wrapper.findAll('li.entry').map((entry) => entry.text())).toEqual([
			'View details',
			'Delete',
		])
		expect(document.activeElement?.className).toBe('action-item__menutoggle')
		wrapper.unmount()
	})

	it('mounts the menu when asked without an event, and only once', async () => {
		const wrapper = mountMenu()
		const menu = wrapper.findComponent(ActionMenu)
		await menu.vm.mountMenu(undefined, 'open')
		await flush()
		expect(wrapper.findComponent({ name: 'NcActions' }).exists()).toBe(true)
		expect(wrapper.find('ul.menu').exists()).toBe(false)
		await menu.vm.mountMenu({ currentTarget: null }, 'open')
		expect(wrapper.find('ul.menu').exists()).toBe(false)
		wrapper.unmount()
	})

	it('mounts primary, inline and opted-out menus at once', () => {
		for (const props of [{ primary: true }, { inline: true }, { eager: true }]) {
			const wrapper = mountMenu(props)
			expect(wrapper.find('button.actionMenuStandIn').exists()).toBe(false)
			expect(wrapper.findComponent({ name: 'NcActions' }).exists()).toBe(true)
			wrapper.unmount()
		}
	})
})
