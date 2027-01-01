/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Koppelingen row: one field that searches every kind at once, the
 * magnifier, the plus, and the keyboard through the grouped matches.
 *
 * @spec exclude Unit test of the client-side mail sidebar connect row.
 */

import { mount } from '@vue/test-utils'
import ConnectRow, { SEARCH_DELAY } from './ConnectRow.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (m, key) => (key in vars ? vars[key] : m)),
}))
jest.mock('@nextcloud/vue', () => {
	const { h: render } = jest.requireActual('vue')
	return {
		NcTextField: {
			name: 'NcTextField',
			inheritAttrs: false,
			props: [
				'modelValue',
				'label',
				'placeholder',
				'showTrailingButton',
				'trailingButtonLabel',
				'disabled',
			],
			emits: ['update:modelValue', 'trailingButtonClick', 'keydown'],
			render() {
				return render('div', [
					render('label', this.label),
					render('input', {
						...this.$attrs,
						value: this.modelValue,
						placeholder: this.placeholder,
						onInput: (e) =>
							this.$emit('update:modelValue', e.target.value),
						onKeydown: (e) => this.$emit('keydown', e),
					}),
					render('button', {
						class: 'trailing',
						'aria-label': this.trailingButtonLabel,
						onClick: (e) => this.$emit('trailingButtonClick', e),
					}),
				])
			},
		},
		NcActions: {
			name: 'NcActions',
			props: ['ariaLabel', 'variant', 'disabled'],
			render() {
				return render(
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
				return render(
					'button',
					{
						class: 'nc-action-button',
						onClick: () => this.$emit('click'),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcActionCaption: {
			name: 'NcActionCaption',
			props: ['name'],
			render() {
				return render('span', { class: 'nc-action-caption' }, this.name)
			},
		},
		NcLoadingIcon: { name: 'NcLoadingIcon', render: () => null },
	}
})
jest.mock('vue-material-design-icons/Magnify.vue', () => ({ render: () => null }))
jest.mock('vue-material-design-icons/Plus.vue', () => ({ render: () => null }))

const CASE = { id: 1, title: 'Case' }
const TICKET = { id: 2, title: 'Ticket' }
const GROUPS = [
	{
		schema: CASE,
		title: 'Zaak',
		items: [
			{ id: '1:a', object: { id: 'a' }, name: 'Wdto nota' },
			{ id: '1:b', object: { id: 'b' }, name: 'Wdto advies' },
		],
	},
	{
		schema: TICKET,
		title: 'Ticket',
		items: [{ id: '2:c', object: { id: 'c' }, name: 'Wdto vraag' }],
	},
]

/**
 * Mount the row.
 *
 * @param {object} props The props
 * @return {object} The wrapper
 */
function mountRow(props = {}) {
	return mount(ConnectRow, {
		props: {
			term: 'wdto',
			groups: GROUPS,
			searched: 'wdto',
			createables: [{ schema: CASE, label: 'Nieuwe zaak' }],
			...props,
		},
	})
}

afterEach(() => {
	jest.useRealTimers()
})

describe('ConnectRow', () => {
	it('shows one field labelled "Connect to", a magnifier and a plus with the creatable kinds', () => {
		const wrapper = mountRow({ term: '', groups: [] })
		expect(wrapper.findAll('input')).toHaveLength(1)
		expect(wrapper.find('label').text()).toBe('Connect to')
		expect(wrapper.find('.trailing').attributes('aria-label')).toBe('Search')
		expect(wrapper.find('.nc-actions').attributes('aria-label')).toBe(
			'New from this email',
		)
		expect(wrapper.findAll('.nc-action-button').map((b) => b.text())).toEqual([
			'Nieuwe zaak',
		])
		expect(wrapper.find('[role="listbox"]').exists()).toBe(false)
	})

	it('has no plus when nothing can be created', () => {
		expect(mountRow({ createables: [] }).find('.nc-actions').exists()).toBe(
			false,
		)
	})

	it('asks to create the picked kind', async () => {
		const wrapper = mountRow()
		await wrapper.find('.nc-action-button').trigger('click')
		expect(wrapper.emitted('create')).toEqual([[CASE]])
	})

	it('searches once typing pauses, from two characters on', async () => {
		jest.useFakeTimers()
		const wrapper = mountRow({ term: '' })
		await wrapper.find('input').setValue('w')
		jest.advanceTimersByTime(SEARCH_DELAY)
		expect(wrapper.emitted('search')).toBeUndefined()
		await wrapper.find('input').setValue('wd')
		await wrapper.find('input').setValue('wdt')
		jest.advanceTimersByTime(SEARCH_DELAY - 1)
		expect(wrapper.emitted('search')).toBeUndefined()
		jest.advanceTimersByTime(1)
		expect(wrapper.emitted('search')).toEqual([['wdt']])
		expect(wrapper.emitted('update:term').map(([term]) => term)).toEqual([
			'w',
			'wd',
			'wdt',
		])
	})

	it('searches a short number at once on Enter and on the magnifier', async () => {
		const wrapper = mountRow({ term: '7', groups: [], searched: '' })
		await wrapper.find('input').trigger('keydown', { key: 'Enter' })
		await wrapper.find('.trailing').trigger('click')
		expect(wrapper.emitted('search')).toEqual([['7'], ['7']])
	})

	it('shows the matches as one listbox with a group per kind', () => {
		const wrapper = mountRow()
		const input = wrapper.find('input')
		const list = wrapper.find('[role="listbox"]')
		expect(input.attributes('role')).toBe('combobox')
		expect(input.attributes('aria-expanded')).toBe('true')
		expect(input.attributes('aria-controls')).toBe(list.attributes('id'))
		expect(
			wrapper.findAll('[role="group"]').map((g) => g.attributes('aria-label')),
		).toEqual(['Zaak', 'Ticket'])
		expect(wrapper.findAll('[role="option"]')).toHaveLength(3)
	})

	it('moves through the matches across groups and connects the active one on Enter', async () => {
		const wrapper = mountRow()
		const input = wrapper.find('input')
		await input.trigger('keydown', { key: 'ArrowDown' })
		await input.trigger('keydown', { key: 'ArrowDown' })
		const options = wrapper.findAll('[role="option"]')
		expect(input.attributes('aria-activedescendant')).toBe(
			options[1].attributes('id'),
		)
		expect(options[1].attributes('aria-selected')).toBe('true')
		await input.trigger('keydown', { key: 'ArrowDown' })
		await input.trigger('keydown', { key: 'ArrowDown' })
		expect(input.attributes('aria-activedescendant')).toBe(
			options[0].attributes('id'),
		)
		await input.trigger('keydown', { key: 'ArrowUp' })
		expect(input.attributes('aria-activedescendant')).toBe(
			options[2].attributes('id'),
		)
		await input.trigger('keydown', { key: 'Enter' })
		expect(wrapper.emitted('link')).toEqual([
			[{ schema: TICKET, object: { id: 'c' } }],
		])
		expect(wrapper.emitted('search')).toBeUndefined()
	})

	it('connects a clicked match', async () => {
		const wrapper = mountRow()
		await wrapper.findAll('[role="option"]')[1].trigger('click')
		expect(wrapper.emitted('link')).toEqual([
			[{ schema: CASE, object: { id: 'b' } }],
		])
	})

	it('closes the matches on Esc and keeps the words', async () => {
		const wrapper = mountRow()
		await wrapper.find('input').trigger('keydown', { key: 'Escape' })
		expect(wrapper.find('[role="listbox"]').exists()).toBe(false)
		expect(wrapper.find('input').element.value).toBe('wdto')
		expect(wrapper.emitted('update:term')).toBeUndefined()
	})

	it('says so when a finished search found nothing', () => {
		const wrapper = mountRow({ groups: [] })
		expect(wrapper.find('[role="status"]').text()).toBe(
			'Nothing matches “wdto”.',
		)
	})

	it('says what it is doing instead of searching while busy', () => {
		const wrapper = mountRow({ busy: 'Connecting to Wdto nota…' })
		expect(wrapper.find('.or-connect-row__busy').text()).toBe(
			'Connecting to Wdto nota…',
		)
		expect(wrapper.find('[role="listbox"]').exists()).toBe(false)
	})

	it('ignores the arrows when there are no matches and other keys always', async () => {
		const wrapper = mountRow({ groups: [] })
		const down = new KeyboardEvent('keydown', {
			key: 'ArrowDown',
			cancelable: true,
		})
		wrapper.vm.onKeydown(down)
		wrapper.vm.onKeydown(new KeyboardEvent('keydown', { key: 'constructor' }))
		wrapper.vm.onKeydown(new KeyboardEvent('keydown', { key: 'a' }))
		expect(down.defaultPrevented).toBe(false)
		expect(wrapper.vm.activeIndex).toBe(-1)
		expect(wrapper.emitted('search')).toBeUndefined()
	})

	it('searches on Enter while the matches are closed, even with an active match', async () => {
		const wrapper = mountRow()
		const input = wrapper.find('input')
		await input.trigger('keydown', { key: 'ArrowDown' })
		await input.trigger('keydown', { key: 'Escape' })
		await input.trigger('keydown', { key: 'Enter' })
		expect(wrapper.emitted('link')).toBeUndefined()
		expect(wrapper.emitted('search')).toEqual([['wdto']])
	})

	it('lets Esc through when the matches are already closed', () => {
		const wrapper = mountRow({ term: '' })
		const escape = new KeyboardEvent('keydown', { key: 'Escape' })
		const stop = jest.spyOn(escape, 'stopPropagation')
		wrapper.vm.onKeydown(escape)
		expect(stop).not.toHaveBeenCalled()
	})
})
